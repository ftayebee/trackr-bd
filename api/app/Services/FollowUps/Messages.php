<?php

namespace App\Services\FollowUps;

/** Every follow-up message and how it travels. Its words are in lang/{en,bn}/followups.php under the same key. */
final class Messages
{
    /** @var array<string, list<'email'|'sms'>> */
    public const CHANNELS = [
        'unverified_1' => ['email'],
        'unverified_3' => ['email', 'sms'],
        'unverified_7' => ['email'],
        'no_container_1' => ['email'],
        'no_container_4' => ['email'],
        'awaiting_config_1' => ['email'],
        'awaiting_config_3' => ['email'],
        'away_3' => ['email'],
        'domain_disconnected' => ['email', 'sms'],
        'data_stopped' => ['email', 'sms'],
        'payment_due' => ['sms'],
        'limit_reached' => ['sms'],
    ];

    /** Service alerts: their email goes out even to someone who unsubscribed, so it offers no unsubscribe link. */
    public const URGENT = ['domain_disconnected'];

    /** @return list<string> the messages that have an email */
    public static function emailKeys(): array
    {
        return array_keys(array_filter(self::CHANNELS, fn (array $channels) => in_array('email', $channels, true)));
    }
}
