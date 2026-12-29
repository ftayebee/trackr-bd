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

    /** @var array<string, list<string>> the values a message's rule supplies, usable as :name in its subject, body and SMS */
    public const PLACEHOLDERS = [
        'unverified_1' => [], 'unverified_3' => [], 'unverified_7' => [],
        'no_container_1' => [], 'no_container_4' => [],
        'awaiting_config_1' => ['container'], 'awaiting_config_3' => ['container'],
        'away_3' => [],
        'domain_disconnected' => ['host', 'container'],
        'data_stopped' => ['container'],
        'payment_due' => ['workspace'],
        'limit_reached' => ['workspace'],
    ];

    /** @var array<string, string> what the admin panel calls each message */
    public const LABELS = [
        'shared' => 'Greeting, sign-off and unsubscribe line',
        'unverified_1' => 'Email not confirmed: day 1',
        'unverified_3' => 'Email not confirmed: day 3',
        'unverified_7' => 'Email not confirmed: day 7',
        'no_container_1' => 'No container yet: day 1',
        'no_container_4' => 'No container yet: day 4',
        'awaiting_config_1' => 'Container waiting for its config: day 1',
        'awaiting_config_3' => 'Container waiting for its config: day 3',
        'away_3' => 'Away for 3 days with setup unfinished',
        'domain_disconnected' => 'Domain disconnected',
        'data_stopped' => 'No data for 48 hours',
        'payment_due' => 'Payment overdue',
        'limit_reached' => 'Monthly limit reached',
    ];

    /** Service alerts: their email goes out even to someone who unsubscribed, so it offers no unsubscribe link. */
    public const URGENT = ['domain_disconnected'];

    /** @return list<string> the messages that have an email */
    public static function emailKeys(): array
    {
        return array_keys(array_filter(self::CHANNELS, fn (array $channels) => in_array('email', $channels, true)));
    }
}
