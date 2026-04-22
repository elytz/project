<?php

declare(strict_types=1);

/**
 * Aana Network — Interest-matching worker.
 *
 * Runs on Arun's local machine. Every 5 minutes, picks up any newly-approved
 * group messages and scores them against each active member's declared interests
 * using local Ollama. Writes high-scoring matches to `user_matches`.
 *
 * To keep inference cost low, users are chunked (30 per batch) so one Ollama
 * call covers many (user, message) pairs. Users with no interests are skipped.
 * Worker progress is tracked via `worker_state.interest_cursor`.
 *
 * Usage:
 *   php workers/match-interests.php
 *
 * Stop with Ctrl+C. Run under supervisor/pm2 for resilience.
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/ollama.php';
require_once __DIR__ . '/../lib/push.php';

use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

const POLL_INTERVAL_SEC = 300;   // 5 minutes
const USER_CHUNK        = 30;
const ACTIVE_WINDOW_DAY = 14;    // only users active in the last N days
const MIN_SCORE         = 50;
const MAX_MATCHES_PER_MSG = 30;
const PUSH_SCORE_THRESHOLD = 80;

function log_line(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

function get_cursor(): array
{
    $state = Db::collection('worker_state')->findOne(['key' => 'interest_cursor']);
    return [
        'ts' => $state['ts'] ?? null,
        'id' => $state['id'] ?? null,
    ];
}

function set_cursor(UTCDateTime $ts, ObjectId $id): void
{
    Db::collection('worker_state')->updateOne(
        ['key' => 'interest_cursor'],
        ['$set' => [
            'key'        => 'interest_cursor',
            'ts'         => $ts,
            'id'         => $id,
            'updated_at' => new UTCDateTime(),
        ]],
        ['upsert' => true]
    );
}

function fetch_new_messages(array $cursor): array
{
    $filter = [
        'channel' => 'group',
        'status'  => ['$in' => ['approved', 'approved_with_hold']],
    ];
    if ($cursor['ts'] !== null && $cursor['id'] !== null) {
        // Composite cursor — avoids skipping messages that share a millisecond
        $filter['$or'] = [
            ['created_at' => ['$gt' => $cursor['ts']]],
            ['created_at' => $cursor['ts'], '_id' => ['$gt' => $cursor['id']]],
        ];
    } else {
        // Default on first run: last 1 hour
        $filter['created_at'] = ['$gte' => new UTCDateTime((time() - 3600) * 1000)];
    }
    $opts = [
        'sort'  => ['created_at' => 1, '_id' => 1],
        'limit' => 200,
    ];
    return iterator_to_array(Db::collection('messages')->find($filter, $opts));
}

function fetch_active_users_with_interests(): array
{
    $since = new UTCDateTime((time() - ACTIVE_WINDOW_DAY * 86400) * 1000);
    $cursor = Db::collection('users')->find(
        [
            'is_verified'   => true,
            'is_banned'     => ['$ne' => true],
            'interests'     => ['$exists' => true, '$not' => ['$size' => 0]],
            'last_active_at'=> ['$gte' => $since],
        ],
        ['projection' => ['name' => 1, 'interests' => 1]]
    );
    return iterator_to_array($cursor);
}

function load_blocks(): array
{
    // Map: "blocker_id:blocked_id" => true, both directions.
    $cursor = Db::collection('user_blocks')->find([]);
    $map = [];
    foreach ($cursor as $b) {
        $map[(string)$b['blocker_id'] . ':' . (string)$b['blocked_id']] = true;
        $map[(string)$b['blocked_id'] . ':' . (string)$b['blocker_id']] = true;
    }
    return $map;
}

function score_message_against_users(array $message, array $userChunk): array
{
    $system = "You match community posts to members based on their declared interests. "
            . "Return strict JSON only. Never hallucinate user IDs — use only those provided.";

    $userLines = [];
    foreach ($userChunk as $i => $u) {
        $interests = is_array($u['interests'] ?? null) ? implode(', ', $u['interests']) : '';
        $userLines[] = sprintf('%d. user_id=%s interests=%s', $i + 1, (string)$u['_id'], $interests);
    }

    $userPayload =
        "Post:\n"
      . "[" . ($message['tag'] ?? '') . "] " . ($message['text'] ?? '') . "\n\n"
      . "Members (" . count($userChunk) . "):\n"
      . implode("\n", $userLines) . "\n\n"
      . "Return JSON: { \"matches\": [ { \"user_id\": \"…\", \"score\": 0-100, \"reason\": \"…\" } ] }.\n"
      . "Only include members with score >= " . MIN_SCORE . ". Max " . MAX_MATCHES_PER_MSG . " matches total. "
      . "Score reflects how relevant this post is to that member's interests (higher = more relevant). "
      . "Reason is max 100 chars.";

    $resp = Ollama::chatJson($system, $userPayload, 45);
    if (!is_array($resp)) return [];
    $matches = $resp['matches'] ?? [];
    return is_array($matches) ? $matches : [];
}

function write_matches(ObjectId $messageId, array $matches, string $senderIdStr, array $blocks, array $message, array $allowedUserIds): int
{
    $coll = Db::collection('user_matches');
    $now = new UTCDateTime();
    $inserted = 0;

    foreach ($matches as $m) {
        $uidStr = (string)($m['user_id'] ?? '');
        $score  = (int)($m['score'] ?? 0);
        $reason = mb_substr((string)($m['reason'] ?? ''), 0, 200);
        if ($uidStr === '' || $score < MIN_SCORE) continue;
        if ($uidStr === $senderIdStr) continue;
        // Hallucination guard: only accept user_ids the LLM was actually shown
        if (!in_array($uidStr, $allowedUserIds, true)) continue;
        if (isset($blocks[$uidStr . ':' . $senderIdStr]) || isset($blocks[$senderIdStr . ':' . $uidStr])) continue;

        try { $userId = new ObjectId($uidStr); }
        catch (Throwable $e) { continue; }

        try {
            $coll->insertOne([
                'user_id'    => $userId,
                'message_id' => $messageId,
                'score'      => $score,
                'reason'     => $reason,
                'matched_at' => $now,
                'viewed'     => false,
            ]);
            $inserted++;

            // Push for high-score matches only
            if ($score >= PUSH_SCORE_THRESHOLD) {
                try {
                    $target = Db::collection('users')->findOne(
                        ['_id' => $userId],
                        ['projection' => ['notify' => 1]]
                    );
                    $wantsPush = ($target['notify']['push_enabled'] ?? true) && ($target['notify']['leads'] ?? true);
                    if ($wantsPush) {
                        Push::sendToUser($userId, [
                            'title' => "New lead match on Aana Network",
                            'body'  => ($message['tag'] ?? '') . ' ' . mb_substr((string)($message['text'] ?? ''), 0, 120),
                            'url'   => '/app/leads.php',
                            'tag'   => 'lead-' . (string)$messageId,
                            'renotify' => false,
                        ]);
                    }
                } catch (Throwable $e) {
                    error_log('[match-interests] push failed: ' . $e->getMessage());
                }
            }
        } catch (Throwable $e) {
            // Likely a dup key — skip
        }
    }
    return $inserted;
}

function process_batch(): int
{
    $cursor = get_cursor();
    $messages = fetch_new_messages($cursor);
    if (!$messages) return 0;

    $advanceCursor = function () use (&$messages) {
        $newest = end($messages);
        if ($newest && isset($newest['created_at'], $newest['_id'])) {
            set_cursor($newest['created_at'], $newest['_id']);
        }
    };

    $users = fetch_active_users_with_interests();
    if (!$users) {
        $advanceCursor();
        return 0;
    }

    $blocks = load_blocks();

    $totalMatches = 0;
    $chunks = array_chunk($users, USER_CHUNK);

    foreach ($messages as $msg) {
        if (!isset($msg['_id'])) continue;
        $senderIdStr = (string)($msg['user_id'] ?? '');
        // Exclude the sender from candidate chunks to save tokens
        $filteredChunks = [];
        foreach ($chunks as $chunk) {
            $kept = array_values(array_filter($chunk, fn($u) => (string)$u['_id'] !== $senderIdStr));
            if ($kept) $filteredChunks[] = $kept;
        }

        $start = microtime(true);
        $found = 0;
        foreach ($filteredChunks as $chunk) {
            $allowedIds = array_map(fn($u) => (string)$u['_id'], $chunk);
            $matches = score_message_against_users($msg, $chunk);
            $found += write_matches($msg['_id'], $matches, $senderIdStr, $blocks, $msg, $allowedIds);
        }
        $ms = (int) ((microtime(true) - $start) * 1000);
        log_line("Message {$msg['_id']}: {$found} match(es) across " . count($filteredChunks) . " chunks ({$ms}ms)");
        $totalMatches += $found;
    }

    $advanceCursor();
    return $totalMatches;
}

log_line('Interest-match worker starting. Poll interval: ' . POLL_INTERVAL_SEC . 's.');
log_line('Model: ' . (string)Config::get('OLLAMA_MODEL', 'llama3.1:8b'));

while (true) {
    try {
        $n = process_batch();
        log_line("Batch done. New matches: {$n}.");
    } catch (Throwable $e) {
        log_line('ERROR in match batch: ' . $e->getMessage());
    }
    sleep(POLL_INTERVAL_SEC);
}
