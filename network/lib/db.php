<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    throw new RuntimeException('Run `composer install` in projects/network/ first.');
}
require_once $autoload;

/**
 * Shared MongoDB client + database accessor. Singleton per-request.
 */
final class Db
{
    private static ?MongoDB\Client $client = null;
    private static ?MongoDB\Database $db = null;

    public static function client(): MongoDB\Client
    {
        if (self::$client === null) {
            self::$client = new MongoDB\Client(
                Config::require('MONGODB_URI'),
                [],
                ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']]
            );
        }
        return self::$client;
    }

    public static function db(): MongoDB\Database
    {
        if (self::$db === null) {
            self::$db = self::client()->selectDatabase(Config::require('MONGODB_DB'));
        }
        return self::$db;
    }

    public static function collection(string $name): MongoDB\Collection
    {
        return self::db()->selectCollection($name);
    }

    /**
     * Ensure indexes we rely on. Safe to call on app bootstrap occasionally,
     * not on every request. Idempotent (createIndex is a no-op if the index
     * already exists with the same definition).
     */
    public static function ensureIndexes(): void
    {
        self::collection('users')->createIndexes([
            ['key' => ['email' => 1], 'unique' => true],
            ['key' => ['created_at' => -1]],
        ]);
        self::collection('messages')->createIndexes([
            ['key' => ['channel' => 1, 'created_at' => -1]],
            ['key' => ['user_id' => 1, 'created_at' => -1]],
            ['key' => ['status' => 1]],
            // tag-based lead matcher: find approved posts by tag
            ['key' => ['tags' => 1, 'created_at' => -1]],
        ]);
        self::collection('users')->createIndex(['interests_canonical' => 1]);
        self::collection('tag_vocab')->createIndexes([
            ['key' => ['slug' => 1], 'unique' => true],
            ['key' => ['active' => 1, 'slug' => 1]],
        ]);
        self::collection('tag_suggestions')->createIndexes([
            ['key' => ['slug' => 1], 'unique' => true],
            ['key' => ['status' => 1, 'count' => -1]],
        ]);
        self::collection('pending_reviews')->createIndexes([
            ['key' => ['created_at' => 1]],
            ['key' => ['message_id' => 1], 'unique' => true],
        ]);
        self::collection('dms')->createIndexes([
            ['key' => ['participants' => 1, 'last_message_at' => -1]],
        ]);
        self::collection('dm_messages')->createIndexes([
            ['key' => ['conversation_id' => 1, 'created_at' => -1]],
            ['key' => ['sender_id' => 1, 'created_at' => -1]],
        ]);
        self::collection('user_blocks')->createIndexes([
            ['key' => ['blocker_id' => 1, 'blocked_id' => 1], 'unique' => true],
            ['key' => ['blocked_id' => 1]],
        ]);
        self::collection('user_matches')->createIndexes([
            ['key' => ['user_id' => 1, 'matched_at' => -1]],
            ['key' => ['user_id' => 1, 'viewed' => 1, 'matched_at' => -1]],
            ['key' => ['user_id' => 1, 'message_id' => 1], 'unique' => true],
        ]);
        self::collection('worker_state')->createIndex(['key' => 1], ['unique' => true]);
        self::collection('moderation_rules')->createIndex(['number' => 1], ['unique' => true]);
        // moderation_audit: keep 90 days of decisions for review, then auto-expire
        self::collection('moderation_audit')->createIndex(
            ['created_at' => 1],
            ['expireAfterSeconds' => 90 * 86400]
        );
        // login_attempts: keep 24h for rate-limit checks, then auto-expire
        self::collection('login_attempts')->createIndexes([
            ['key' => ['ip' => 1, 'created_at' => -1]],
            ['key' => ['created_at' => 1], 'expireAfterSeconds' => 86400],
        ]);
        // audit_logs: keep 1 year then expire
        self::collection('audit_logs')->createIndex(
            ['created_at' => 1],
            ['expireAfterSeconds' => 365 * 86400]
        );
        // donations: dedup by (method, tx_ref) when tx_ref is a non-empty string.
        // `partialFilterExpression` does the job — `sparse` is redundant and Mongo
        // refuses both at once.
        self::collection('donations')->createIndexes([
            ['key' => ['created_at' => -1]],
            ['key' => ['verified' => 1, 'created_at' => -1]],
            ['key' => ['method' => 1, 'tx_ref' => 1], 'unique' => true,
             'partialFilterExpression' => ['tx_ref' => ['$type' => 'string', '$gt' => '']]],
        ]);
        // signup_attempts (analogous to login_attempts)
        self::collection('signup_attempts')->createIndexes([
            ['key' => ['ip' => 1, 'created_at' => -1]],
            ['key' => ['created_at' => 1], 'expireAfterSeconds' => 86400],
        ]);
        // messages_archive: append-only cold storage, auto-expire after 1 year
        // so it never grows unbounded. Admins can search while the window is open.
        self::collection('messages_archive')->createIndexes([
            ['key' => ['archived_at' => -1]],
            ['key' => ['user_id' => 1, 'archived_at' => -1]],
            ['key' => ['archived_at' => 1], 'expireAfterSeconds' => 365 * 86400],
        ]);
        // feedback: bug/feature reports from members
        self::collection('feedback')->createIndexes([
            ['key' => ['status' => 1, 'created_at' => -1]],
            ['key' => ['type' => 1, 'created_at' => -1]],
            ['key' => ['user_id' => 1, 'created_at' => -1]],
        ]);
        // settings: admin-editable key/value store
        self::collection('settings')->createIndex(['key' => 1], ['unique' => true]);
        self::collection('email_tokens')->createIndexes([
            ['key' => ['token' => 1], 'unique' => true],
            ['key' => ['expires_at' => 1], 'expireAfterSeconds' => 0],
        ]);
        self::collection('push_subs')->createIndexes([
            ['key' => ['user_id' => 1]],
            ['key' => ['endpoint' => 1], 'unique' => true],
        ]);
        self::collection('reports')->createIndexes([
            ['key' => ['status' => 1, 'created_at' => -1]],
            ['key' => ['target_type' => 1, 'target_id' => 1, 'status' => 1]],
            ['key' => ['reporter_id' => 1, 'target_type' => 1, 'target_id' => 1], 'unique' => true],
        ]);
    }
}
