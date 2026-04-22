<?php

declare(strict_types=1);

/**
 * Aana Network — Moderation worker.
 *
 * Runs on Arun's local machine (not on Hostinger). Polls MongoDB Atlas for
 * pending messages, evaluates them against the active moderation rules via
 * local Ollama, updates status, and broadcasts the verdict over Pusher.
 *
 * Usage:
 *   php workers/moderate-worker.php
 *
 * Stop with Ctrl+C. Designed to be a long-running loop; run under
 * supervisord/pm2/nssm/screen/tmux for resilience.
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/ollama.php';
require_once __DIR__ . '/../lib/pusher.php';
require_once __DIR__ . '/../lib/cache.php';

use MongoDB\BSON\UTCDateTime;
use MongoDB\BSON\ObjectId;

const POLL_INTERVAL_SEC   = 10;
const BATCH_SIZE          = 10;
const MAX_ATTEMPTS        = 3;
const STUCK_CLEANUP_SEC   = 60;
const STUCK_CUTOFF_SEC    = 600;   // 10 min

function log_line(string $msg): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $msg . PHP_EOL;
}

function build_system_prompt(array $rules): string
{
    $lines = [
        'You are a content moderator for a global entrepreneur networking community.',
        'Evaluate the user message against the rules below.',
        'If the message violates ANY rule, reject and cite the rule number.',
        'Otherwise, approve.',
        '',
        'Rules:',
    ];
    foreach ($rules as $r) {
        $lines[] = sprintf('%d. %s — %s', (int)$r['number'], $r['name'], $r['description']);
    }
    $lines = array_merge($lines, [
        '',
        'Respond with strict JSON only. Schema:',
        '{ "verdict": "approve" | "reject", "reason": string, "rule_broken": int_or_0 }',
        '- reason: short explanation (max 160 chars)',
        '- rule_broken: the violated rule number on reject; 0 on approve',
    ]);
    return implode("\n", $lines);
}

function fetch_active_rules(): array
{
    $cursor = Db::collection('moderation_rules')->find(
        ['active' => true],
        ['sort' => ['number' => 1]]
    );
    return iterator_to_array($cursor);
}

function record_audit(array $msg, string $verdict, string $reason, int $ruleBroken, int $latencyMs, string $model): void
{
    Db::collection('moderation_audit')->insertOne([
        'message_id'   => $msg['message_id'] ?? null,
        'user_id'      => $msg['user_id']    ?? null,
        'verdict'      => $verdict,
        'reason'       => $reason,
        'rule_broken'  => $ruleBroken,
        'model'        => $model,
        'latency_ms'   => $latencyMs,
        'prompt_chars' => strlen((string)($msg['text'] ?? '')),
        'created_at'   => new UTCDateTime(),
    ]);
}

function handle_approve(array $pending): void
{
    $messageId = $pending['message_id'];
    Db::collection('messages')->updateOne(
        ['_id' => $messageId],
        ['$set' => [
            'status'     => 'approved',
            'updated_at' => new UTCDateTime(),
        ]]
    );

    // Approved post changes the visible feed slice — drop the cached copy so
    // the next reader builds it fresh. Cheap (single APCu/file delete).
    Cache::delete('feed:group:approved:v1');

    // Fetch the enriched doc we need to broadcast.
    $msg = Db::collection('messages')->findOne(['_id' => $messageId]);
    if ($msg) {
        Realtime::trigger('public-group', 'message:approved', [
            'id'        => (string)$msg['_id'],
            'user_id'   => (string)$msg['user_id'],
            'user_name' => $msg['user_name'] ?? 'Member',
            'user_role' => $msg['user_role'] ?? '',
            'tag'       => $msg['tag']       ?? '',
            'text'      => $msg['text']      ?? '',
            'created_at'=> ($msg['created_at'] instanceof UTCDateTime)
                            ? $msg['created_at']->toDateTime()->format(DATE_ATOM)
                            : null,
        ]);
    }

    Db::collection('pending_reviews')->deleteOne(['_id' => $pending['_id']]);
}

function handle_reject(array $pending, string $reason, int $ruleBroken): void
{
    $messageId = $pending['message_id'];
    Db::collection('messages')->updateOne(
        ['_id' => $messageId],
        ['$set' => [
            'status'           => 'rejected',
            'rejection_reason' => $reason,
            'rule_broken'      => $ruleBroken,
            'updated_at'       => new UTCDateTime(),
        ]]
    );

    Realtime::trigger('private-user-' . (string)$pending['user_id'], 'message:rejected', [
        'id'          => (string)$messageId,
        'reason'      => $reason,
        'rule_broken' => $ruleBroken,
    ]);

    Db::collection('pending_reviews')->deleteOne(['_id' => $pending['_id']]);
}

function process_batch(): int
{
    $rules = fetch_active_rules();
    if (!$rules) {
        log_line('No active moderation rules — skipping batch.');
        return 0;
    }

    $systemPrompt = build_system_prompt($rules);
    $model = (string)Config::get('OLLAMA_MODEL', 'llama3.1:8b');

    $cursor = Db::collection('pending_reviews')->find(
        ['attempts' => ['$lt' => MAX_ATTEMPTS]],
        ['sort' => ['created_at' => 1], 'limit' => BATCH_SIZE]
    );

    $processed = 0;
    foreach ($cursor as $pending) {
        $text = trim((string)($pending['text'] ?? ''));
        if ($text === '') {
            Db::collection('pending_reviews')->deleteOne(['_id' => $pending['_id']]);
            continue;
        }

        $start = microtime(true);
        $response = Ollama::chatJson($systemPrompt, $text);
        $latencyMs = (int) ((microtime(true) - $start) * 1000);

        if (!is_array($response) || !isset($response['verdict'])) {
            $attempts = (int)($pending['attempts'] ?? 0) + 1;
            Db::collection('pending_reviews')->updateOne(
                ['_id' => $pending['_id']],
                ['$set' => ['attempts' => $attempts, 'last_error' => 'ollama_failed', 'last_error_at' => new UTCDateTime()]]
            );
            log_line("LLM failed for message {$pending['message_id']}, attempt {$attempts}");
            record_audit($pending, 'error', 'ollama failed', 0, $latencyMs, $model);

            if ($attempts >= MAX_ATTEMPTS) {
                // Give up — flag for admin review. `approved_with_hold` is visible
                // in the feed slice, so invalidate the cache.
                Db::collection('messages')->updateOne(
                    ['_id' => $pending['message_id']],
                    ['$set' => [
                        'status'           => 'approved_with_hold',
                        'rejection_reason' => 'LLM unreachable — flagged for admin review',
                        'updated_at'       => new UTCDateTime(),
                    ]]
                );
                Cache::delete('feed:group:approved:v1');
                Db::collection('pending_reviews')->deleteOne(['_id' => $pending['_id']]);
            }
            $processed++;
            continue;
        }

        $verdict    = strtolower((string)($response['verdict'] ?? ''));
        $reason     = mb_substr((string)($response['reason'] ?? ''), 0, 240);
        $ruleBroken = (int)($response['rule_broken'] ?? 0);

        if ($verdict === 'approve') {
            handle_approve($pending);
            record_audit($pending, 'approve', $reason, 0, $latencyMs, $model);
            log_line("APPROVED {$pending['message_id']} ({$latencyMs}ms)");
        } elseif ($verdict === 'reject') {
            handle_reject($pending, $reason ?: 'Content violates community rules', $ruleBroken);
            record_audit($pending, 'reject', $reason, $ruleBroken, $latencyMs, $model);
            log_line("REJECTED {$pending['message_id']} (rule {$ruleBroken}, {$latencyMs}ms): {$reason}");
        } else {
            // Unknown verdict — treat as a transient LLM failure and retry.
            $attempts = (int)($pending['attempts'] ?? 0) + 1;
            Db::collection('pending_reviews')->updateOne(
                ['_id' => $pending['_id']],
                ['$set' => ['attempts' => $attempts, 'last_error' => 'unknown_verdict:' . $verdict, 'last_error_at' => new UTCDateTime()]]
            );
            log_line("Unknown verdict '{$verdict}' for {$pending['message_id']}, attempt {$attempts}");
            record_audit($pending, 'error', 'unknown_verdict:' . $verdict, 0, $latencyMs, $model);
        }

        $processed++;
    }

    return $processed;
}

/**
 * If the worker has been down, messages can sit as `pending` forever. Promote
 * anything older than STUCK_CUTOFF_SEC to approved_with_hold so an admin sees
 * it. This used to run on every feed read; moved here so the read path stays
 * clean.
 */
function cleanup_stuck_messages(): int
{
    $cutoff = new UTCDateTime((time() - STUCK_CUTOFF_SEC) * 1000);
    try {
        $result = Db::collection('messages')->updateMany(
            [
                'channel'    => 'group',
                'status'     => 'pending',
                'created_at' => ['$lt' => $cutoff],
            ],
            [
                '$set' => [
                    'status'           => 'approved_with_hold',
                    'rejection_reason' => 'Auto-released — moderation worker was offline',
                    'updated_at'       => new UTCDateTime(),
                ],
            ]
        );
        $modified = $result->getModifiedCount();
        if ($modified > 0) {
            Db::collection('pending_reviews')->deleteMany(['created_at' => ['$lt' => $cutoff]]);
            Cache::delete('feed:group:approved:v1');
        }
        return $modified;
    } catch (Throwable $e) {
        log_line('Stuck-cleanup failed: ' . $e->getMessage());
        return 0;
    }
}

log_line('Moderation worker starting. Poll interval: ' . POLL_INTERVAL_SEC . 's.');
log_line('Model: ' . (string)Config::get('OLLAMA_MODEL', 'llama3.1:8b'));
log_line('Cache backend: ' . Cache::backend());
log_line('Press Ctrl+C to stop.');

$lastStuckSweep = 0;
while (true) {
    try {
        $n = process_batch();
        if ($n > 0) log_line("Batch done: {$n} message(s) processed.");
    } catch (Throwable $e) {
        log_line('ERROR in batch: ' . $e->getMessage());
    }

    if (time() - $lastStuckSweep >= STUCK_CLEANUP_SEC) {
        $stuck = cleanup_stuck_messages();
        if ($stuck > 0) log_line("Stuck cleanup: {$stuck} message(s) auto-released.");
        $lastStuckSweep = time();
    }

    sleep(POLL_INTERVAL_SEC);
}
