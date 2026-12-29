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

    /**
     * @var array<string, list<string>> the values usable as :name in a message's subject, body and SMS: its rule
     *                                  supplies them, except days and hours, which come from Timing
     */
    public const PLACEHOLDERS = [
        'unverified_1' => [], 'unverified_3' => [], 'unverified_7' => [],
        'no_container_1' => [], 'no_container_4' => [],
        'awaiting_config_1' => ['container'], 'awaiting_config_3' => ['container', 'days'],
        'away_3' => [],
        'domain_disconnected' => ['host', 'container'],
        'data_stopped' => ['container', 'hours'],
        'payment_due' => ['workspace'],
        'limit_reached' => ['workspace'],
    ];

    /** @var array<string, string> what the admin panel calls each message */
    public const LABELS = [
        'shared' => 'Greeting, sign-off and unsubscribe line',
        'unverified_1' => 'Email not confirmed: first reminder',
        'unverified_3' => 'Email not confirmed: second reminder, with SMS',
        'unverified_7' => 'Email not confirmed: third reminder',
        'no_container_1' => 'No container yet: first reminder',
        'no_container_4' => 'No container yet: second reminder',
        'awaiting_config_1' => 'Container waiting for its config: first reminder',
        'awaiting_config_3' => 'Container waiting for its config: second reminder',
        'away_3' => 'Stayed away with setup unfinished',
        'domain_disconnected' => 'Domain disconnected',
        'data_stopped' => 'Container stopped receiving data',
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
