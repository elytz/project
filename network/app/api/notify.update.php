<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\UTCDateTime;

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$prefs = [
    'push_enabled' => (bool)($in['push_enabled'] ?? true),
    'dm'           => (bool)($in['dm']           ?? true),
    'leads'        => (bool)($in['leads']        ?? true),
];

Db::collection('users')->updateOne(
    ['_id' => $me['_id']],
    ['$set' => ['notify' => $prefs, 'updated_at' => new UTCDateTime()]]
);

Http::jsonSuccess(['notify' => $prefs]);
