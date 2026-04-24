<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/ollama.php';

use MongoDB\BSON\UTCDateTime;
use MongoDB\BSON\ObjectId;

/**
 * Tag-based lead matcher. Owns:
 *   - extracting canonical tags from a post text via Ollama
 *   - mapping a user's free-text interests to canonical tags via Ollama
 *   - scoring a single (message, user) pair
 *
 * The vocabulary lives in Mongo (`tag_vocab`), seeded by
 * scripts/seed-tag-vocab.php and editable from the admin panel.
 *
 * Matching itself is done in workers/moderate-worker.php using a Mongo
 * intersection query (no LLM in the matching path).
 */
final class TagMatcher
{
    private const MIN_SCORE          = 50;
    private const PUSH_SCORE_THRESH  = 80;
    private const MAX_TAG_AFFINITY   = 50;
    private const MAX_TAGS_PER_MSG   = 5;

    /** Per-process cache so one worker batch reads the vocab once. */
    private static ?array $vocabCache = null;

    public static function minScore(): int          { return self::MIN_SCORE; }
    public static function pushScoreThreshold(): int { return self::PUSH_SCORE_THRESH; }
    public static function maxTagAffinity(): int    { return self::MAX_TAG_AFFINITY; }

    /** @return string[] active tag slugs */
    public static function activeVocab(): array
    {
        if (self::$vocabCache !== null) return self::$vocabCache;
        $slugs = [];
        foreach (Db::collection('tag_vocab')->find(['active' => true], ['projection' => ['slug' => 1]]) as $row) {
            $slugs[] = (string)$row['slug'];
        }
        sort($slugs);
        self::$vocabCache = $slugs;
        return $slugs;
    }

    /** Force a re-read on next call (admin edited the vocab). */
    public static function bustVocabCache(): void
    {
        self::$vocabCache = null;
    }

    /**
     * Pick 0–5 vocabulary tags that describe a post AND record any suggested
     * new tags the LLM thinks should exist. Suggestions go into
     * `tag_suggestions` for admin review — they are NEVER auto-activated.
     *
     * @return string[] list of slugs (subset of active vocab)
     */
    public static function extract(string $tag, string $text): array
    {
        $vocab = self::activeVocab();
        if (!$vocab) return [];

        $system = "You tag community posts with topic labels for an entrepreneur networking app. "
                . "(1) Pick 1–" . self::MAX_TAGS_PER_MSG . " labels from the provided list that best describe the post. "
                . "Use ONLY labels from the list for the \"tags\" field — if nothing fits, return []. "
                . "(2) ALSO suggest up to 3 new tag slugs that you think should be added to the list "
                . "because the post needs them and no existing tag fits. New slugs must be lowercase, hyphenated, 2–30 chars. "
                . "Don't suggest tags that already exist or are near-duplicates of existing ones. "
                . "Return strict JSON: { \"tags\": [\"slug1\"], \"suggested\": [\"new-slug\"] }.";

        $userPayload =
            "Available labels (use only these slugs):\n"
          . implode(', ', $vocab) . "\n\n"
          . "Post:\n[" . $tag . "] " . mb_substr($text, 0, 1500);

        $resp  = Ollama::chatJson($system, $userPayload, 30);
        $tags  = self::sanitizeTagList($resp['tags'] ?? null, $vocab);

        // Record suggestions (never adds to active vocab).
        $suggested = $resp['suggested'] ?? null;
        if (is_array($suggested)) self::recordSuggestions($suggested, $vocab);

        return $tags;
    }

    /**
     * Save up to 3 LLM-suggested new slugs to the suggestions queue. Frequency
     * is incremented on repeats so popular suggestions float to the top.
     * Rejected slugs (admin clicked Reject) never get re-suggested.
     */
    private static function recordSuggestions(array $list, array $vocab): void
    {
        $vocabSet = array_flip($vocab);
        $coll = Db::collection('tag_suggestions');
        $count = 0;

        foreach ($list as $raw) {
            if ($count >= 3) break;
            if (!is_string($raw)) continue;
            $slug = self::normalizeSlug($raw);
            if ($slug === '') continue;
            if (isset($vocabSet[$slug])) continue;       // already in vocab
            if (self::isBannedSlugShape($slug)) continue;

            // Skip if previously rejected by an admin — doesn't count against
            // the per-post cap, so other valid suggestions can still land.
            $existing = $coll->findOne(['slug' => $slug]);
            if ($existing && ($existing['status'] ?? '') === 'rejected') {
                continue;
            }

            $coll->updateOne(
                ['slug' => $slug],
                [
                    '$inc'         => ['count' => 1],
                    '$set'         => ['last_seen' => new UTCDateTime(), 'status' => 'pending'],
                    '$setOnInsert' => ['slug' => $slug, 'first_seen' => new UTCDateTime()],
                ],
                ['upsert' => true]
            );
            $count++;
        }
    }

    /** Lowercase, hyphenate, strip junk; enforce slug shape rules. */
    public static function normalizeSlug(string $raw): string
    {
        $s = strtolower(trim($raw));
        $s = preg_replace('/[^a-z0-9-]+/', '-', (string)$s);
        $s = trim((string)$s, '-');
        $s = preg_replace('/-+/', '-', (string)$s);
        if (!preg_match('/^[a-z][a-z0-9-]{1,29}$/', (string)$s)) return '';
        return (string)$s;
    }

    /** Drop slugs that look like names, brands, PII, or generic junk. */
    private static function isBannedSlugShape(string $slug): bool
    {
        // Generic prefixes that produce useless tags
        if (preg_match('/^(arun|admin|user|test|tag|category)/', $slug)) return true;
        // Pure numeric or near-numeric
        if (preg_match('/^\d/', $slug)) return true;
        return false;
    }

    /**
     * Fast literal match — split free text on commas, normalize each chunk,
     * keep tokens that map directly onto an active vocab slug. No LLM call.
     *
     * Used in the request path (signup, profile update) so users get instant
     * matches. For free text that matches nothing here, the worker can later
     * upgrade with the LLM-based canonicalizer (TODO if needed).
     *
     * Examples:
     *   "ai, fintech, web3"             -> ['ai', 'fintech', 'web3']
     *   "AI / ML, FinTech, mobile app"  -> ['ai', 'fintech', 'mobile-app']
     *   "I love saas and fintech"       -> ['saas', 'fintech']  (substring scan)
     *
     * @return string[]
     */
    public static function canonicalizeInterestsFast(string $freeText): array
    {
        $clean = trim($freeText);
        if ($clean === '') return [];
        $vocab = self::activeVocab();
        if (!$vocab) return [];

        $haystack = ' ' . self::normalize($clean) . ' ';
        $out = [];
        foreach ($vocab as $slug) {
            $needle = ' ' . self::normalize($slug) . ' ';
            if (strpos($haystack, $needle) !== false) {
                $out[] = $slug;
            }
        }
        return $out;
    }

    /**
     * Lowercase + replace any non-alphanumeric run with a single space.
     * "AI / ML"  -> "ai ml"     "mobile-app" -> "mobile app"
     * After this, both vocab slugs and user input land in the same space, so
     * substring search picks up multi-word tokens like "mobile app".
     */
    private static function normalize(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
        return trim((string)$s);
    }

    /**
     * Map a user's free-text interests to canonical vocabulary tags via LLM.
     * Higher recall than canonicalizeInterestsFast() because it understands
     * synonyms, but slow. Use offline / out-of-band only.
     *
     * @return string[]
     */
    public static function canonicalizeInterests(string $freeText): array
    {
        $clean = trim($freeText);
        if ($clean === '') return [];

        $vocab = self::activeVocab();
        if (!$vocab) return [];

        $system = "Map the user's stated interests to the closest matching labels from the list. "
                . "Use ONLY labels from the list. Drop interests that don't fit anything. "
                . "Return strict JSON: { \"canonical\": [\"slug1\", \"slug2\"] }.";

        $userPayload =
            "Available labels (use only these slugs):\n"
          . implode(', ', $vocab) . "\n\n"
          . "User interests: " . mb_substr($clean, 0, 600);

        $resp = Ollama::chatJson($system, $userPayload, 30);
        return self::sanitizeTagList($resp['canonical'] ?? null, $vocab);
    }

    /**
     * Score how relevant a tagged message is for a candidate user.
     *
     *   base   = (intersection / msg_tag_count) * 60          (0..60)
     *   boost  = sum of tag_affinity[t] for t in intersection (capped at 30)
     *   recent = +10 if user active in the last 24h
     *
     * @param array  $msg     Message doc, expects 'tags' (array of slugs)
     * @param array  $user    User doc, expects 'interests_canonical' (array)
     *                        and optionally 'tag_affinity' (assoc) +
     *                        'last_active_at' (UTCDateTime).
     * @return array{score:int, matched:string[], reason:string}
     */
    public static function scoreMatch(array $msg, array $user): array
    {
        $msgTags  = self::onlyStrings($msg['tags'] ?? []);
        $userTags = self::onlyStrings($user['interests_canonical'] ?? []);
        $msgCount = count($msgTags);
        if ($msgCount === 0 || !$userTags) {
            return ['score' => 0, 'matched' => [], 'reason' => ''];
        }

        $intersection = array_values(array_intersect($msgTags, $userTags));
        if (!$intersection) {
            return ['score' => 0, 'matched' => [], 'reason' => ''];
        }

        $base = (int) round((count($intersection) / $msgCount) * 60);

        $affinity = is_array($user['tag_affinity'] ?? null) ? $user['tag_affinity'] : [];
        $boost = 0;
        foreach ($intersection as $t) $boost += (int)($affinity[$t] ?? 0);
        if ($boost > 30) $boost = 30;

        $recent = 0;
        $lastActive = $user['last_active_at'] ?? null;
        if ($lastActive instanceof UTCDateTime) {
            $diff = time() - $lastActive->toDateTime()->getTimestamp();
            if ($diff <= 86400) $recent = 10;
        }

        $score = min(100, $base + $boost + $recent);
        $reason = 'matches your interest: ' . implode(' + ', $intersection);

        return ['score' => $score, 'matched' => $intersection, 'reason' => $reason];
    }

    /**
     * Increment the user's tag affinity by 1 for each tag on a post they
     * just reacted to. Capped per tag so a single topic can't dominate.
     *
     * Uses an aggregation-pipeline update so the increment + cap happens
     * atomically — avoids the read-after-write race where two concurrent
     * reactions can push a value past the cap before either of them clamps.
     * Formula per tag: $min(MAX, ($ifNull(field, 0) + 1))
     */
    public static function bumpAffinity(ObjectId $userId, array $msgTags): void
    {
        $msgTags = self::onlyStrings($msgTags);
        if (!$msgTags) return;

        $cap  = self::MAX_TAG_AFFINITY;
        $set  = [];
        foreach ($msgTags as $t) {
            $field = 'tag_affinity.' . $t;
            $set[$field] = [
                '$min' => [
                    $cap,
                    ['$add' => [['$ifNull' => ['$' . $field, 0]], 1]],
                ],
            ];
        }

        Db::collection('users')->updateOne(
            ['_id' => $userId],
            [['$set' => $set]]   // aggregation-pipeline update
        );
    }

    /** @param mixed $list @return string[] */
    private static function sanitizeTagList($list, array $vocab): array
    {
        if (!is_array($list)) return [];
        $vocabSet = array_flip($vocab);
        $out = [];
        foreach ($list as $v) {
            if (!is_string($v)) continue;
            $slug = strtolower(trim($v));
            if ($slug === '' || !isset($vocabSet[$slug])) continue;
            if (in_array($slug, $out, true)) continue;
            $out[] = $slug;
            if (count($out) >= self::MAX_TAGS_PER_MSG) break;
        }
        return $out;
    }

    /** @param mixed $arr @return string[] */
    private static function onlyStrings($arr): array
    {
        if (!is_array($arr)) return [];
        $out = [];
        foreach ($arr as $v) {
            if (is_string($v) && $v !== '') $out[] = $v;
        }
        return $out;
    }
}
