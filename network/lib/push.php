<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
require_once $autoload;

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;
use MongoDB\BSON\ObjectId;

/**
 * Web Push helpers. Thin wrapper over minishlink/web-push.
 *
 * Expired / invalid subscriptions are removed from the DB on send failure so
 * the push_subs collection stays clean.
 */
final class Push
{
    private static ?WebPush $client = null;

    private static function client(): WebPush
    {
        if (self::$client === null) {
            self::$client = new WebPush([
                'VAPID' => [
                    'subject'    => Config::require('VAPID_SUBJECT'),
                    'publicKey'  => Config::require('VAPID_PUBLIC_KEY'),
                    'privateKey' => Config::require('VAPID_PRIVATE_KEY'),
                ],
            ], [
                'TTL' => 3600,
            ]);
        }
        return self::$client;
    }

    /**
     * Send a push to all active subscriptions of one user.
     *
     * $payload should be a small array the service worker knows how to render,
     * e.g. { title, body, url, tag }.
     */
    public static function sendToUser(ObjectId $userId, array $payload): int
    {
        if (Config::get('VAPID_PUBLIC_KEY', '') === '' || Config::get('VAPID_PRIVATE_KEY', '') === '') {
            return 0; // not configured yet — no-op
        }

        $subs = Db::collection('push_subs')->find(['user_id' => $userId]);
        $sent = 0;
        $client = self::client();

        foreach ($subs as $doc) {
            try {
                $subscription = Subscription::create([
                    'endpoint'        => (string)$doc['endpoint'],
                    'publicKey'       => (string)($doc['keys']['p256dh'] ?? ''),
                    'authToken'       => (string)($doc['keys']['auth']   ?? ''),
                    'contentEncoding' => (string)($doc['contentEncoding'] ?? 'aesgcm'),
                ]);
                $client->queueNotification($subscription, json_encode($payload, JSON_UNESCAPED_UNICODE));
                $sent++;
            } catch (Throwable $e) {
                error_log('[Push] queue error: ' . $e->getMessage());
            }
        }

        if ($sent === 0) return 0;

        foreach ($client->flush() as $report) {
            if (!$report->isSuccess()) {
                $endpoint = $report->getRequest()->getUri()->__toString();
                if ($report->isSubscriptionExpired()) {
                    Db::collection('push_subs')->deleteMany(['endpoint' => $endpoint]);
                } else {
                    error_log('[Push] delivery failed for ' . $endpoint . ': ' . $report->getReason());
                }
            }
        }
        return $sent;
    }
}
