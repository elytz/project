<?php

declare(strict_types=1);

require_once __DIR__ . '/config.php';

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
require_once $autoload;

/**
 * Thin wrapper around the Pusher PHP server SDK.
 * Private-channel auth is handled by app/api/pusher.auth.php.
 */
final class Realtime
{
    private static ?Pusher\Pusher $client = null;

    public static function client(): Pusher\Pusher
    {
        if (self::$client === null) {
            self::$client = new Pusher\Pusher(
                Config::require('PUSHER_KEY'),
                Config::require('PUSHER_SECRET'),
                Config::require('PUSHER_APP_ID'),
                ['cluster' => Config::get('PUSHER_CLUSTER', 'ap2'), 'useTLS' => true]
            );
        }
        return self::$client;
    }

    public static function trigger(string $channel, string $event, array $data): void
    {
        try {
            self::client()->trigger($channel, $event, $data);
        } catch (Throwable $e) {
            error_log('Pusher trigger error: ' . $e->getMessage());
        }
    }

    public static function authorizePrivateChannel(string $socketId, string $channel): string
    {
        return self::client()->authorizeChannel($channel, $socketId);
    }
}
