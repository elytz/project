<?php

declare(strict_types=1);

/**
 * One-time seeder for moderation_rules. Run after initial deploy.
 *
 *   php workers/seed-rules.php
 *
 * Idempotent — inserts only if the rule number doesn't already exist.
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';

use MongoDB\BSON\UTCDateTime;

$rules = [
    [
        'number' => 1,
        'name' => 'No hate speech or harassment',
        'description' => 'No hate speech, slurs, threats of violence, or harassment of any individual or group.',
        'severity' => 'hard',
    ],
    [
        'number' => 2,
        'name' => 'No NSFW content',
        'description' => 'No explicit sexual content, nudity, or NSFW imagery.',
        'severity' => 'hard',
    ],
    [
        'number' => 3,
        'name' => 'No crypto scams or MLM',
        'description' => 'No crypto pump-and-dump, get-rich-quick schemes, or multi-level marketing recruitment.',
        'severity' => 'hard',
    ],
    [
        'number' => 4,
        'name' => 'No spam or duplicates',
        'description' => 'Do not post the same or near-identical message more than once within 24 hours.',
        'severity' => 'soft',
    ],
    [
        'number' => 5,
        'name' => 'No hard-selling',
        'description' => 'Maximum one promotional post per week per user. Flag repeated promotion of the same product/service.',
        'severity' => 'soft',
    ],
    [
        'number' => 6,
        'name' => 'No politics or religion',
        'description' => 'No political, religious, or otherwise unrelated forwards or debates.',
        'severity' => 'soft',
    ],
    [
        'number' => 7,
        'name' => 'No sharing personal data of others',
        'description' => 'Do not share phone numbers, addresses, or other personal data of people who have not consented.',
        'severity' => 'hard',
    ],
    [
        'number' => 8,
        'name' => 'No impersonation',
        'description' => 'No impersonation of other members, businesses, or public figures.',
        'severity' => 'hard',
    ],
    [
        'number' => 9,
        'name' => 'Use a valid tag',
        'description' => 'Every post must start with one of the tags: [NEED], [OFFER], [INTRO], [WIN], or [ASK].',
        'severity' => 'soft',
    ],
    [
        'number' => 10,
        'name' => 'English only',
        'description' => 'Community language is English. Reject messages that are primarily in another language.',
        'severity' => 'soft',
    ],
];

$coll = Db::collection('moderation_rules');
$coll->createIndex(['number' => 1], ['unique' => true]);

$now = new UTCDateTime();
$inserted = 0;
$updated  = 0;

foreach ($rules as $rule) {
    $existing = $coll->findOne(['number' => $rule['number']]);
    if ($existing) {
        $coll->updateOne(
            ['_id' => $existing['_id']],
            ['$set' => [
                'name'        => $rule['name'],
                'description' => $rule['description'],
                'severity'    => $rule['severity'],
                'updated_at'  => $now,
            ]]
        );
        $updated++;
    } else {
        $coll->insertOne([
            'number'      => $rule['number'],
            'name'        => $rule['name'],
            'description' => $rule['description'],
            'severity'    => $rule['severity'],
            'active'      => true,
            'created_at'  => $now,
            'updated_at'  => $now,
        ]);
        $inserted++;
    }
}

echo "Seed complete. Inserted: {$inserted}. Updated: {$updated}.\n";
