<?php

namespace App\Services\FollowUps;

use App\Support\Settings;

/**
 * When each follow-up goes out, as set in Admin → Settings → Follow-ups. A reminder keeps its name whatever day
 * it is moved to: "unverified_3" is the second reminder to confirm an email, on day 3 unless changed.
 */
final class Timing
{
    /** The day, counted from the rule's starting moment, on which a reminder goes out. */
    public static function day(string $key): int
    {
        return (int) Settings::get("followups.day_{$key}");
    }

    /**
     * The days of a series of reminders.
     *
     * @return array<string, int> message key => day
     */
    public static function days(string ...$keys): array
    {
        return array_combine($keys, array_map(self::day(...), $keys));
    }

    /** How long a container that was receiving requests must be silent before its owner is told. */
    public static function dataStoppedHours(): int
    {
        return (int) Settings::get('followups.data_stopped_hours');
    }

    /**
     * The hours of the day, in Bangladesh, between which an SMS that can wait is sent.
     *
     * @return array{int, int} from this hour, until this hour
     */
    public static function smsHours(): array
    {
        return [(int) Settings::get('followups.sms_from_hour'), (int) Settings::get('followups.sms_until_hour')];
    }

    /**
     * The times a message's own texts can name, so the words stay true when a timing is changed.
     *
     * @return array<string, int> placeholder => value
     */
    public static function placeholders(string $key): array
    {
        return match ($key) {
            'awaiting_config_3' => ['days' => self::day($key)],
            'data_stopped' => ['hours' => self::dataStoppedHours()],
            default => [],
        };
    }
}
