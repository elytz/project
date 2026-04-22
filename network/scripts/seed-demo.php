<?php

declare(strict_types=1);

/**
 * Dev helper — seeds ~5 demo members and ~15 group messages spanning all
 * five tags so the feed is not empty while you test locally. Idempotent:
 * re-running updates the messages' timestamps but skips duplicate users.
 *
 * Usage:
 *   php scripts/seed-demo.php
 */

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/auth.php';

use MongoDB\BSON\UTCDateTime;
use MongoDB\BSON\ObjectId;

$now = new UTCDateTime();
$usersColl = Db::collection('users');

$demoUsers = [
    [
        'email' => 'admin@demo.aana',
        'name'  => 'Arun Kubendran',
        'role'  => 'Founder',
        'country' => 'India', 'city' => 'Chennai',
        'what_you_do'   => 'Solution Architect, 20+ years. CTO-for-hire for startups.',
        'what_i_solve'  => 'Scale backends, multi-tenant SaaS, AI/LLM integration, cost-optimised infra.',
        'what_i_expect' => 'Interesting technical problems, early-stage founders who want a real CTO.',
        'interests'     => ['saas', 'ai', 'fintech', 'blockchain'],
        'linkedin'      => 'https://linkedin.com/in/arunkumar-kubendran',
        'is_admin'      => true,
    ],
    [
        'email' => 'priya@demo.aana',
        'name'  => 'Priya Sharma',
        'role'  => 'Founder',
        'country' => 'India', 'city' => 'Bengaluru',
        'what_you_do'   => 'Building a B2B SaaS for retail inventory. 3 months post-MVP.',
        'what_i_solve'  => 'Retail + supply chain product problems, B2B SaaS GTM in India.',
        'what_i_expect' => 'Early customers (retailers, wholesalers), design co-founder, seed-stage intros.',
        'interests'     => ['b2b', 'saas', 'retail', 'supply-chain'],
    ],
    [
        'email' => 'raj@demo.aana',
        'name'  => 'Raj Patel',
        'role'  => 'Service Provider',
        'country' => 'India', 'city' => 'Mumbai',
        'what_you_do'   => 'Full-stack dev. Flutter + Node + Postgres. Taking contracts.',
        'what_i_solve'  => 'Ship mobile MVPs in 4-6 weeks. Flutter, cross-platform, push, payments.',
        'what_i_expect' => 'Short-term contracts, a technical co-founder opportunity if the idea clicks.',
        'interests'     => ['flutter', 'mobile', 'contract', 'mvp'],
    ],
    [
        'email' => 'sneha@demo.aana',
        'name'  => 'Sneha Iyer',
        'role'  => 'Service Provider',
        'country' => 'India', 'city' => 'Pune',
        'what_you_do'   => 'Product designer, freelance. 7 years in B2B SaaS.',
        'what_i_solve'  => 'Turn messy UX into a clear flow. Landing pages, onboarding, pricing pages.',
        'what_i_expect' => 'Retainer clients — 1-2 per quarter. Also happy to mentor early designers.',
        'interests'     => ['design', 'ux', 'saas', 'landing-page'],
    ],
    [
        'email' => 'mark@demo.aana',
        'name'  => 'Mark Chen',
        'role'  => 'Investor',
        'country' => 'Singapore', 'city' => 'Singapore',
        'what_you_do'   => 'Angel investor. Pre-seed + seed B2B SaaS, cross-border India ↔ SEA.',
        'what_i_solve'  => 'First cheques, intros to SEA customers, hiring playbook for early teams.',
        'what_i_expect' => 'Deal flow — pre-seed B2B founders building for global from India.',
        'interests'     => ['angel', 'pre-seed', 'b2b', 'sea'],
    ],
];

$userMap = []; // email => user doc

$upserted = 0;
$created  = 0;
foreach ($demoUsers as $u) {
    $existing = $usersColl->findOne(['email' => $u['email']]);
    if ($existing) {
        $userMap[$u['email']] = $existing;
        $upserted++;
        continue;
    }
    $doc = [
        'email'          => $u['email'],
        'password_hash'  => Auth::hashPassword('demo-pass-123'),
        'name'           => $u['name'],
        'role'           => $u['role'],
        'location'       => ['country' => $u['country'], 'city' => $u['city']],
        'what_you_do'    => $u['what_you_do'],
        'what_i_solve'   => $u['what_i_solve'],
        'what_i_expect'  => $u['what_i_expect'],
        'bio'            => null,
        'linkedin'       => $u['linkedin'] ?? null,
        'interests'      => $u['interests'],
        'is_verified'    => true,
        'is_admin'       => $u['is_admin'] ?? false,
        'is_banned'      => false,
        'token_version'  => 1,
        'created_at'     => $now,
        'last_active_at' => $now,
    ];
    $res = $usersColl->insertOne($doc);
    $doc['_id'] = $res->getInsertedId();
    $userMap[$u['email']] = $doc;
    $created++;
}

// Wipe and re-insert the demo messages so timestamps stay fresh.
$messagesColl = Db::collection('messages');
$messagesColl->deleteMany([
    'user_id'  => ['$in' => array_values(array_map(fn($u) => $u['_id'], $userMap))],
    'channel'  => 'group',
    'demo'     => true,
]);

// Pattern: minutesAgo, email, tag, text
$demoPosts = [
    [2880,  'mark@demo.aana',  '[ASK]',  "How are you evaluating early-stage deal flow these days? Looking at 30+ pre-seed SaaS founders a month — is anyone using a public metric scorecard?"],
    [2600,  'priya@demo.aana', '[INTRO]', "Hi everyone, I'm Priya from Bangalore. 3 months post-MVP on a B2B SaaS for retail inventory. Happy to trade notes on B2B GTM in India. Looking for design co-founder and early customers."],
    [2400,  'admin@demo.aana',  '[OFFER]', "Offering free 30-min CTO calls this week — 3 slots. If you're stuck on architecture / multi-tenant / picking the stack for your MVP, book one."],
    [2100,  'raj@demo.aana',   '[NEED]',  "Looking for a short-term Flutter contract — 4-6 weeks. Budget flexible. I'm taking work through March; anyone shipping a mobile MVP?"],
    [1800,  'sneha@demo.aana', '[INTRO]', "Hi, I'm Sneha — product designer in Pune. 7 years doing B2B SaaS landing pages, onboarding, pricing pages. Taking 1-2 retainers per quarter."],
    [1500,  'priya@demo.aana', '[NEED]',  "Need a part-time content marketer for 3 months — someone who's shipped for a B2B SaaS in retail / supply chain. DM me."],
    [1300,  'raj@demo.aana',   '[WIN]',   "Closed my first 6-figure client today 🎉 Huge thanks to everyone here who reviewed my Flutter demo last week. You know who you are."],
    [1100,  'mark@demo.aana',  '[OFFER]', "Happy to do 30-min calls with pre-seed B2B SaaS founders this month — especially if you're India-based building for SEA. Drop me a DM."],
    [900,   'sneha@demo.aana', '[ASK]',   "How are you pricing design retainers in 2026? Hourly feels broken for me. Flat monthly vs per-project vs equity+cash splits — what's working?"],
    [720,   'admin@demo.aana',  '[ASK]',   "Anyone running Ollama locally for production-ish moderation? Llama3.1:8b is fine for us but curious if gemma2:9b gives better refusal precision."],
    [540,   'priya@demo.aana', '[WIN]',   "We just shipped v1.1 🚀 Multi-warehouse + low-stock alerts. 3 retailers already piloting it. Thank you everyone who tested the beta."],
    [400,   'sneha@demo.aana', '[OFFER]', "This week only — free 20-min landing-page teardown for any early-stage founder. I'll pick 3 DMs. Be specific: link + one thing you want me to critique."],
    [280,   'raj@demo.aana',   '[ASK]',   "What's your approach for offline-first mobile apps? Sync via Firestore vs custom Postgres-backed layer. Building for spotty-connectivity regions."],
    [150,   'mark@demo.aana',  '[WIN]',   "First Indian portfolio company we backed hit profitability this month — 11 months in. Super proud of the founders."],
    [60,    'admin@demo.aana',  '[NEED]',  "Looking for a senior Postgres DBA for a 2-week consult — helping a portfolio company optimise a 500GB DB. Paid gig. Referrals welcome."],
];

$inserted = 0;
foreach ($demoPosts as [$minsAgo, $email, $tag, $text]) {
    $author = $userMap[$email] ?? null;
    if (!$author) continue;
    $ts = new UTCDateTime((time() - $minsAgo * 60) * 1000);
    $messagesColl->insertOne([
        'user_id'    => $author['_id'],
        'user_name'  => (string)$author['name'],
        'user_role'  => (string)$author['role'],
        'channel'    => 'group',
        'parent_id'  => null,
        'tag'        => $tag,
        'text'       => $text,
        'status'     => 'approved',     // skip moderation for demo content
        'reactions'  => new stdClass(),
        'reply_count'=> 0,
        'demo'       => true,
        'created_at' => $ts,
        'updated_at' => $ts,
    ]);
    $inserted++;
}

// ---------------------------------------------------------------------------
// Extended demo — DMs + user_matches, centred on the admin user so they see
// a populated Chats inbox and My Leads feed as soon as they log in.
// ---------------------------------------------------------------------------

$admin = $userMap['admin@demo.aana'] ?? null;
if ($admin) {
    $dmsColl  = Db::collection('dms');
    $dmMsgColl= Db::collection('dm_messages');
    $umColl   = Db::collection('user_matches');

    // Wipe only demo-flagged rows so fresh runs are deterministic and don't
    // pollute a human-tested convo/match.
    $dmMsgColl->deleteMany(['demo' => true]);
    $dmsColl  ->deleteMany(['demo' => true]);
    $umColl   ->deleteMany(['user_id' => $admin['_id'], 'demo' => true]);

    // --- DMs ----------------------------------------------------------------
    // Each entry: [other_email, lastUnreadForAdmin(bool), messages...]
    // Each message: [minutesAgo, senderEmail, text]
    $dmThreads = [
        [
            'other' => 'priya@demo.aana',
            'adminUnread' => true,
            'messages' => [
                [1200, 'priya@demo.aana',  "Hi Arun! Saw your CTO-call offer in the feed. I'm 3 months post-MVP on a B2B SaaS for retail inventory. Could we grab 30 mins this week?"],
                [1180, 'admin@demo.aana',  "Hey Priya, happy to. What day works for you? I have Thu afternoon or Fri morning IST."],
                [1150, 'priya@demo.aana',  "Fri morning sounds great. 10am? I'll send the Google Meet invite."],
                [90,   'priya@demo.aana',  "Also — do you have a rough architecture diagram template I can follow before our call? Want to come prepared."],
            ],
        ],
        [
            'other' => 'raj@demo.aana',
            'adminUnread' => true,
            'messages' => [
                [600,  'raj@demo.aana',    "Arun — mind taking a quick look at my Flutter offline-sync design? Thinking Drift + custom conflict resolution. 30 mins of your time tops."],
                [595,  'admin@demo.aana',  "Sure, send over the Figma or the notes. I'll comment inline tonight."],
                [40,   'raj@demo.aana',    "Dropped it in your inbox 🙏 no rush — whenever this week works."],
            ],
        ],
        [
            'other' => 'sneha@demo.aana',
            'adminUnread' => false,
            'messages' => [
                [3000, 'sneha@demo.aana',  "Hi Arun — are your free CTO slots still open this week? I want to discuss a Postgres schema issue on a client project."],
                [2980, 'admin@demo.aana',  "One slot left on Wed 4pm IST if that works. DM me your timezone."],
                [2960, 'sneha@demo.aana',  "Perfect, Wed 4pm works. Thanks! I'll send context the day before."],
            ],
        ],
    ];

    $dmInserted = 0; $dmThreadsInserted = 0;
    foreach ($dmThreads as $thread) {
        $other = $userMap[$thread['other']] ?? null;
        if (!$other) continue;

        // participants must be a sorted array — match the app's dm.send.php pattern
        $participants = [$admin['_id'], $other['_id']];
        usort($participants, fn($a, $b) => strcmp((string)$a, (string)$b));

        // Last message meta
        $lastMsg = end($thread['messages']);
        $lastTs  = new UTCDateTime((time() - $lastMsg[0] * 60) * 1000);

        // unread count for admin = messages from OTHER since admin last read.
        // For simplicity: if adminUnread flag set, unread = 1 (= last message).
        $unreadForAdmin = $thread['adminUnread'] ? 1 : 0;
        $unreadForOther = 0; // other side has "read" everything

        // Upsert the dms doc
        $convoDoc = [
            'participants'    => $participants,
            'last_message_at' => $lastTs,
            'last_message'    => mb_substr($lastMsg[2], 0, 120),
            'unread'          => [
                (string)$admin['_id']  => $unreadForAdmin,
                (string)$other['_id']  => $unreadForOther,
            ],
            'created_at'      => new UTCDateTime((time() - $thread['messages'][0][0] * 60) * 1000),
            'demo'            => true,
        ];
        $convoIns = $dmsColl->insertOne($convoDoc);
        $convoId  = $convoIns->getInsertedId();
        $dmThreadsInserted++;

        // Insert each message
        foreach ($thread['messages'] as [$minsAgo, $senderEmail, $text]) {
            $sender = $userMap[$senderEmail] ?? null;
            if (!$sender) continue;
            $recipient = (string)$sender['_id'] === (string)$admin['_id'] ? $other : $admin;
            $ts = new UTCDateTime((time() - $minsAgo * 60) * 1000);

            // read_by starts with [sender]; everyone else (i.e. admin) has "read"
            // all but the very last message if this thread is set adminUnread.
            $readBy = [$sender['_id']];
            $isLast = ($minsAgo === $lastMsg[0]);
            if (!($isLast && $thread['adminUnread'] && (string)$sender['_id'] !== (string)$admin['_id'])) {
                // Not unread → include recipient in read_by
                $readBy[] = $recipient['_id'];
            }

            $dmMsgColl->insertOne([
                'conversation_id' => $convoId,
                'sender_id'       => $sender['_id'],
                'recipient_id'    => $recipient['_id'],
                'text'            => $text,
                'read_by'         => $readBy,
                'demo'            => true,
                'created_at'      => $ts,
            ]);
            $dmInserted++;
        }
    }

    // --- Interest matches for admin -----------------------------------------
    // Pick messages that overlap admin's interests (saas, ai, fintech, blockchain)
    // and insert user_matches rows so "My Leads" has content.
    $matchableTexts = [
        ['priya@demo.aana', '[INTRO]', 85, 'matches your interests: B2B SaaS + India GTM',       false],
        ['priya@demo.aana', '[NEED]',  78, 'B2B SaaS retail/supply-chain — content marketing',  true],
        ['mark@demo.aana',  '[OFFER]', 92, 'pre-seed B2B SaaS angel calls — high value match',  false],
        ['admin@demo.aana', '[ASK]',   72, 'Ollama moderation — matches your AI interest',      true],
        ['priya@demo.aana', '[WIN]',   80, 'B2B SaaS milestone — retail inventory platform',    false],
        ['mark@demo.aana',  '[WIN]',   76, 'Angel portfolio hit — India SaaS profitability',    true],
        ['sneha@demo.aana', '[OFFER]', 74, 'Landing-page teardown — useful for SaaS founders',  false],
    ];

    // Resolve each to a concrete message in `messages` (latest matching doc).
    $messagesColl = Db::collection('messages');
    $matchCount = 0;
    foreach ($matchableTexts as [$email, $tag, $score, $reason, $viewed]) {
        $author = $userMap[$email] ?? null;
        if (!$author) continue;
        if ((string)$author['_id'] === (string)$admin['_id']) continue; // don't match admin to own posts
        $msg = $messagesColl->findOne(
            [
                'user_id' => $author['_id'],
                'tag'     => $tag,
                'demo'    => true,
                'status'  => ['$in' => ['approved', 'approved_with_hold']],
            ],
            ['sort' => ['created_at' => -1]]
        );
        if (!$msg) continue;

        // Back-date matched_at to 1-3 hours after the post to feel realistic
        $postTs = $msg['created_at'] instanceof UTCDateTime ? $msg['created_at']->toDateTime()->getTimestamp() : time();
        $matchedTs = new UTCDateTime(($postTs + random_int(3600, 10800)) * 1000);

        try {
            $umColl->insertOne([
                'user_id'    => $admin['_id'],
                'message_id' => $msg['_id'],
                'score'      => $score,
                'reason'     => $reason,
                'matched_at' => $matchedTs,
                'viewed'     => $viewed,
                'demo'       => true,
            ]);
            $matchCount++;
        } catch (Throwable $e) {
            // Unique index on (user_id, message_id) — skip silently if dup
        }
    }

    echo "  dm threads: {$dmThreadsInserted}, dm messages: {$dmInserted}, leads: {$matchCount}" . PHP_EOL;
}

$adminEmail = 'admin@demo.aana';

echo str_repeat('-', 60) . PHP_EOL;
echo "Demo seed complete." . PHP_EOL;
echo "  users created: {$created}, already existed: {$upserted}" . PHP_EOL;
echo "  messages inserted: {$inserted}" . PHP_EOL;
echo str_repeat('-', 60) . PHP_EOL;
echo "Login credentials (password for every demo account: demo-pass-123):" . PHP_EOL;
foreach ($demoUsers as $u) {
    $role = !empty($u['is_admin']) ? ' (ADMIN)' : '';
    printf("  %-24s  %s%s" . PHP_EOL, $u['email'], $u['name'], $role);
}
echo str_repeat('-', 60) . PHP_EOL;
echo "Open http://network.localhost.com:81/app/login.php and sign in as " . PHP_EOL;
echo "  {$adminEmail} / demo-pass-123" . PHP_EOL;
echo "to use admin dashboard + moderation rules." . PHP_EOL;
