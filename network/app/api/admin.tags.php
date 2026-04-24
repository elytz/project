<?php

declare(strict_types=1);

require_once __DIR__ . '/../../lib/config.php';
require_once __DIR__ . '/../../lib/db.php';
require_once __DIR__ . '/../../lib/auth.php';
require_once __DIR__ . '/../../lib/http.php';
require_once __DIR__ . '/../../lib/tag_matcher.php';

use MongoDB\BSON\UTCDateTime;
use MongoDB\BSON\ObjectId;

$admin  = Auth::requireAdmin(true);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $rows = [];
    foreach (Db::collection('tag_vocab')->find([], ['sort' => ['category' => 1, 'slug' => 1]]) as $r) {
        $rows[] = [
            'id'       => (string)$r['_id'],
            'slug'     => (string)($r['slug'] ?? ''),
            'label'    => (string)($r['label'] ?? ''),
            'category' => (string)($r['category'] ?? ''),
            'active'   => (bool)($r['active'] ?? false),
        ];
    }

    // Pending LLM-generated suggestions, most-requested first. Only those
    // suggested at least twice so we hide one-off noise.
    $suggestions = [];
    foreach (Db::collection('tag_suggestions')->find(
        ['status' => 'pending', 'count' => ['$gte' => 2]],
        ['sort' => ['count' => -1, 'last_seen' => -1], 'limit' => 50]
    ) as $r) {
        $suggestions[] = [
            'id'         => (string)$r['_id'],
            'slug'       => (string)($r['slug'] ?? ''),
            'count'      => (int)($r['count'] ?? 0),
            'first_seen' => isset($r['first_seen']) && $r['first_seen'] instanceof UTCDateTime
                ? $r['first_seen']->toDateTime()->format(DATE_ATOM) : null,
        ];
    }

    Http::jsonSuccess(['tags' => $rows, 'suggestions' => $suggestions]);
}

Http::requirePost();
$in     = Http::input();
$action = (string)($in['action'] ?? '');

if ($action === 'create') {
    $slug     = strtolower(preg_replace('/[^a-z0-9-]+/', '-', trim((string)($in['slug'] ?? ''))));
    $slug     = trim((string)$slug, '-');
    $label    = Http::sanitize((string)($in['label']    ?? ''), 60);
    $category = Http::sanitize((string)($in['category'] ?? 'other'), 30);
    if ($slug === '' || $label === '') Http::jsonError(400, 'slug and label are required.');
    if (!preg_match('/^[a-z0-9-]+$/', $slug)) Http::jsonError(400, 'slug must be lowercase letters, digits, hyphens.');
    try {
        Db::collection('tag_vocab')->insertOne([
            'slug'       => $slug,
            'label'      => $label,
            'category'   => $category,
            'active'     => true,
            'created_at' => new UTCDateTime(),
        ]);
    } catch (Throwable $e) {
        Http::jsonError(409, 'A tag with that slug already exists.');
    }
    TagMatcher::bustVocabCache();
    Http::jsonSuccess();
}

if ($action === 'toggle') {
    $id     = (string)($in['id'] ?? '');
    $active = (bool)($in['active'] ?? false);
    if ($id === '') Http::jsonError(400, 'id required.');
    try { $oid = new ObjectId($id); }
    catch (Throwable $e) { Http::jsonError(400, 'invalid id.'); }
    Db::collection('tag_vocab')->updateOne(['_id' => $oid], ['$set' => ['active' => $active]]);
    TagMatcher::bustVocabCache();
    Http::jsonSuccess();
}

if ($action === 'delete') {
    $id = (string)($in['id'] ?? '');
    if ($id === '') Http::jsonError(400, 'id required.');
    try { $oid = new ObjectId($id); }
    catch (Throwable $e) { Http::jsonError(400, 'invalid id.'); }
    Db::collection('tag_vocab')->deleteOne(['_id' => $oid]);
    TagMatcher::bustVocabCache();
    Http::jsonSuccess();
}

// Suggestions workflow -----------------------------------------------------
if ($action === 'promote_suggestion') {
    $id       = (string)($in['id']       ?? '');
    $label    = Http::sanitize((string)($in['label']    ?? ''), 60);
    $category = Http::sanitize((string)($in['category'] ?? 'other'), 30);
    if ($id === '' || $label === '') Http::jsonError(400, 'id and label required.');
    try { $oid = new ObjectId($id); }
    catch (Throwable $e) { Http::jsonError(400, 'invalid id.'); }

    $sugg = Db::collection('tag_suggestions')->findOne(['_id' => $oid]);
    if (!$sugg) Http::jsonError(404, 'Suggestion not found.');
    $slug = (string)($sugg['slug'] ?? '');
    if ($slug === '') Http::jsonError(400, 'Suggestion has no slug.');

    $existing = Db::collection('tag_vocab')->findOne(['slug' => $slug]);
    if ($existing) {
        // Already in vocab — clear the suggestion and tell the admin.
        Db::collection('tag_suggestions')->deleteOne(['_id' => $oid]);
        $already = (bool)($existing['active'] ?? false);
        Http::jsonSuccess([
            'already_existed' => true,
            'was_active'      => $already,
            'message'         => $already
                ? 'That slug is already in the vocabulary (active). Suggestion cleared.'
                : 'That slug is in the vocabulary but inactive. Activate it from the list below. Suggestion cleared.',
        ]);
    }

    Db::collection('tag_vocab')->insertOne([
        'slug'       => $slug,
        'label'      => $label,
        'category'   => $category,
        'active'     => true,
        'created_at' => new UTCDateTime(),
    ]);
    Db::collection('tag_suggestions')->deleteOne(['_id' => $oid]);
    TagMatcher::bustVocabCache();
    Http::jsonSuccess(['added' => $slug]);
}

if ($action === 'reject_suggestion') {
    $id = (string)($in['id'] ?? '');
    if ($id === '') Http::jsonError(400, 'id required.');
    try { $oid = new ObjectId($id); }
    catch (Throwable $e) { Http::jsonError(400, 'invalid id.'); }
    // Keep the row but mark rejected — stops future LLM re-suggestions for
    // the same slug (see TagMatcher::recordSuggestions).
    Db::collection('tag_suggestions')->updateOne(
        ['_id' => $oid],
        ['$set' => ['status' => 'rejected', 'rejected_at' => new UTCDateTime()]]
    );
    Http::jsonSuccess();
}

Http::jsonError(400, 'Unknown action.');
