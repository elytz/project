<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';

use MongoDB\BSON\ObjectId;

Http::requirePost();
$me = Auth::requireUser(true);
$in = Http::input();

$ids = $in['ids'] ?? null;
$all = (bool)($in['all'] ?? false);

$filter = ['user_id' => $me['_id']];

if ($all) {
    // no-op — marks everything read
} elseif (is_array($ids) && $ids) {
    $oids = [];
    foreach ($ids as $id) {
        try { $oids[] = new ObjectId((string)$id); } catch (Throwable $e) {}
    }
    if (!$oids) Http::jsonError(400, 'No valid ids.');
    $filter['_id'] = ['$in' => $oids];
} else {
    Http::jsonError(400, 'Provide ids or set all=true.');
}

$result = Db::collection('user_matches')->updateMany(
    $filter,
    ['$set' => ['viewed' => true]]
);

Http::jsonSuccess(['modified' => $result->getModifiedCount()]);
