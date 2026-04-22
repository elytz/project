<?php

declare(strict_types=1);

/**
 * Aana Network — Message archive worker.
 *
 * Moves group messages older than RETENTION_DAYS from `messages` into
 * `messages_archive`. This keeps the live collection small and the
 * community feed snappy. The archive has a 1-year TTL index so it never
 * grows unbounded.
 *
 * Also trims auxiliary collections that are no longer useful past the
 * retention window: stale `user_matches`, closed `pending_reviews`.
 *
 * Designed to be idempotent and safe to run multiple times per day.
 *
 * Usage:
 *   php workers/archive-messages.php
 *
 * Recommended schedule: once daily at ~03:00 local (cron or systemd timer).
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';

use MongoDB\BSON\UTCDateTime;

const RETENTION_DAYS = 90;
const BATCH_SIZE     = 200;

function log_line(string $m): void
{
    echo '[' . date('Y-m-d H:i:s') . '] ' . $m . PHP_EOL;
}

function archive_one_batch(UTCDateTime $cutoff): int
{
    $messages = Db::collection('messages');
    $archive  = Db::collection('messages_archive');

    $docs = $messages->find(
        [
            'channel'    => 'group',
            'created_at' => ['$lt' => $cutoff],
            'status'     => ['$in' => ['approved', 'approved_with_hold', 'rejected', 'hidden', 'deleted']],
        ],
        ['sort' => ['created_at' => 1], 'limit' => BATCH_SIZE]
    );
    $docs = iterator_to_array($docs);
    if (!$docs) return 0;

    $now = new UTCDateTime();
    $toInsert = [];
    $ids = [];
    foreach ($docs as $d) {
        $d['archived_at']    = $now;
        $d['_source_id']     = $d['_id'];
        unset($d['_id']); // let Mongo assign a new _id in the archive
        $toInsert[] = $d;
        $ids[] = $d['_source_id'];
    }

    $archive->insertMany($toInsert, ['ordered' => false]);
    $del = $messages->deleteMany(['_id' => ['$in' => $ids]]);
    return $del->getDeletedCount();
}

function purge_stale_aux(UTCDateTime $cutoff): void
{
    // Interest matches referring to archived messages are no longer useful.
    // Drop matches older than the retention window.
    $n = Db::collection('user_matches')->deleteMany(['matched_at' => ['$lt' => $cutoff]])->getDeletedCount();
    if ($n) log_line("Pruned {$n} stale user_matches.");

    // Pending_reviews should never exceed 10 min in practice (see message.list
    // worker-offline fallback). Force-delete anything older, just in case.
    $n = Db::collection('pending_reviews')->deleteMany(['created_at' => ['$lt' => $cutoff]])->getDeletedCount();
    if ($n) log_line("Pruned {$n} abandoned pending_reviews.");
}

$cutoffTs = time() - RETENTION_DAYS * 86400;
$cutoff = new UTCDateTime($cutoffTs * 1000);
log_line('Archive run starting. Cutoff: ' . date('c', $cutoffTs));

$moved = 0;
try {
    while (true) {
        $n = archive_one_batch($cutoff);
        $moved += $n;
        if ($n < BATCH_SIZE) break;
    }
    purge_stale_aux($cutoff);
} catch (Throwable $e) {
    log_line('ERROR: ' . $e->getMessage());
    exit(1);
}

log_line("Archive run complete. Messages archived: {$moved}.");
