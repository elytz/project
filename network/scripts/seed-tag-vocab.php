<?php

declare(strict_types=1);

require_once __DIR__ . '/../lib/config.php';
require_once __DIR__ . '/../lib/db.php';

use MongoDB\BSON\UTCDateTime;

/**
 * Seed (or top up) the tag_vocab collection with the canonical tag set used by
 * the lead-matching system. Idempotent: run as often as you want — existing
 * rows are left alone, new tags from this list are inserted as active.
 *
 * Admins can deactivate tags from the Admin → Tags screen; deactivation is
 * preserved across re-seeds (this script never re-activates a tag).
 */

$baseline = [
    // Tech stack
    ['ai',           'AI / ML',            'tech'],
    ['ai-agents',    'AI agents',          'tech'],
    ['llm',          'LLM',                'tech'],
    ['rag',          'RAG',                'tech'],
    ['smart-contracts','Smart contracts',  'tech'],
    ['web3',         'Web3',               'tech'],
    ['solana',       'Solana',             'tech'],
    ['evm',          'EVM',                'tech'],
    ['solidity',     'Solidity',           'tech'],
    ['rust',         'Rust',               'tech'],
    ['python',       'Python',             'tech'],
    ['javascript',   'JavaScript',         'tech'],
    ['react',        'React',              'tech'],
    ['nextjs',       'Next.js',            'tech'],
    ['flutter',      'Flutter',            'tech'],
    ['mobile-app',   'Mobile App',         'tech'],
    ['nodejs',       'Node.js',            'tech'],
    ['php',          'PHP',                'tech'],
    ['go',           'Go',                 'tech'],
    ['devops',       'DevOps',             'tech'],

    // Domain
    ['startups',     'Startups',           'domain'],
    ['fintech',      'Fintech',            'domain'],
    ['healthtech',   'Healthtech',         'domain'],
    ['edtech',       'Edtech',             'domain'],
    ['proptech',     'Proptech',           'domain'],
    ['e-commerce',   'E-commerce',         'domain'],
    ['saas',         'SaaS',               'domain'],
    ['b2b',          'B2B',                'domain'],
    ['b2c',          'B2C',                'domain'],
    ['marketplace',  'Marketplace',        'domain'],
    ['social',       'Social',             'domain'],
    ['creator-economy','Creator Economy',  'domain'],
    ['gaming',       'Gaming',             'domain'],
    ['defi',         'DeFi',               'domain'],
    ['nft',          'NFT',                'domain'],

    // Function
    ['system-design','System design',      'function'],
    ['frontend',     'Frontend',           'function'],
    ['backend',      'Backend',            'function'],
    ['fullstack',    'Full-stack',         'function'],
    ['design',       'Design',             'function'],
    ['marketing',    'Marketing',          'function'],
    ['sales',        'Sales',              'function'],
    ['growth',       'Growth',             'function'],
    ['content',      'Content',            'function'],
    ['product',      'Product',            'function'],
    ['data',         'Data',               'function'],
    ['security',     'Security',           'function'],
    ['qa',           'QA',                 'function'],
    ['ops',          'Ops',                'function'],

    // Stage / intent
    ['founders',             'Founders',            'intent'],
    ['idea-stage',           'Idea Stage',          'intent'],
    ['pre-seed',             'Pre-seed',            'intent'],
    ['seed',                 'Seed',                'intent'],
    ['series-a',             'Series A',            'intent'],
    ['bootstrapped',         'Bootstrapped',        'intent'],
    ['cofounder-search',     'Co-founder search',   'intent'],
    ['hiring',               'Hiring',              'intent'],
    ['looking-for-work',     'Looking for work',    'intent'],
    ['looking-for-clients',  'Looking for clients', 'intent'],
    ['mentor',               'Mentor',              'intent'],
    ['mentee',               'Mentee',              'intent'],
    ['fundraising',          'Fundraising',         'intent'],
    ['partnership',          'Partnership',         'intent'],

    // Geo
    ['india',     'India',     'geo'],
    ['chennai',   'Chennai',   'geo'],
    ['bangalore', 'Bangalore', 'geo'],
    ['singapore', 'Singapore', 'geo'],
    ['usa',       'USA',       'geo'],
    ['eu',        'EU',        'geo'],
    ['remote',    'Remote',    'geo'],
];

$coll = Db::collection('tag_vocab');
$now  = new UTCDateTime();
$inserted = 0;
$skipped  = 0;

foreach ($baseline as [$slug, $label, $category]) {
    $existing = $coll->findOne(['slug' => $slug]);
    if ($existing) {
        $skipped++;
        continue;
    }
    $coll->insertOne([
        'slug'       => $slug,
        'label'      => $label,
        'category'   => $category,
        'active'     => true,
        'created_at' => $now,
    ]);
    $inserted++;
}

echo "tag_vocab seed: inserted {$inserted}, already existed {$skipped}, total now " . $coll->countDocuments([]) . PHP_EOL;
