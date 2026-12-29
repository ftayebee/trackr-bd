<?php

namespace App\Services\FollowUps;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The words of every follow-up email and SMS. The defaults live in lang/{locale}/followups.php; a text changed
 * in the admin panel is stored in followup_texts and used instead. Paragraphs of an email body ("lines") are
 * kept as one string with a blank line between them.
 */
final class Texts
{
    /** @var list<string> the languages a follow-up is written in */
    public const LOCALES = ['bn', 'en'];

    /** The pseudo-message holding what every email shares: greeting, sign-off and the unsubscribe line. */
    public const SHARED = 'shared';

    private const BANGLA_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    private const SHARED_PARTS = ['greeting', 'greeting_plain', 'salutation', 'unsubscribe'];

    private const EMAIL_PARTS = ['subject', 'lines', 'action', 'reason'];

    /** @var array<string, int> the most characters a part may have */
    public const MAX_LENGTH = [
        'subject' => 150, 'lines' => 5000, 'action' => 40, 'reason' => 300, 'sms' => 480,
        'greeting' => 80, 'greeting_plain' => 80, 'salutation' => 80, 'unsubscribe' => 300,
    ];

    public const MAX_PARAGRAPHS = 8;

    private const CACHE_KEY = 'followup-texts';

    /** @var array<string, string> texts being previewed, used before the stored ones while withDraft() runs */
    private static array $draft = [];

    public static function has(string $key): bool
    {
        return $key === self::SHARED || isset(Messages::CHANNELS[$key]);
    }

    /** @return list<string> the parts a message has, in the order they are shown */
    public static function parts(string $key): array
    {
        if ($key === self::SHARED) {
            return self::SHARED_PARTS;
        }
        $channels = Messages::CHANNELS[$key];

        return [...(in_array('email', $channels, true) ? self::EMAIL_PARTS : []), ...(in_array('sms', $channels, true) ? ['sms'] : [])];
    }

    /** @return list<string> the placeholders (without the colon) a part may use */
    public static function placeholders(string $key, string $part): array
    {
        if ($key === self::SHARED) {
            return ['greeting' => ['name'], 'unsubscribe' => ['url']][$part] ?? [];
        }

        return match ($part) {
            'subject', 'lines' => Messages::PLACEHOLDERS[$key],
            'sms' => [...Messages::PLACEHOLDERS[$key], 'site', 'url'],
            default => [],
        };
    }

    /** The text as shipped, placeholders not filled in. */
    public static function default(string $key, string $part, string $locale): string
    {
        $text = trans($key === self::SHARED ? "followups.{$part}" : "followups.{$key}.{$part}", [], $locale);

        return is_array($text) ? implode("\n\n", $text) : (string) $text;
    }

    /** The text in use: the one saved in the admin panel, or the default. Placeholders not filled in. */
    public static function raw(string $key, string $part, string $locale): string
    {
        $id = self::id($key, $locale, $part);

        return self::$draft[$id] ?? self::stored()[$id] ?? self::default($key, $part, $locale);
    }

    /** @param  array<string, string>  $replace  placeholder => value */
    public static function line(string $key, string $part, string $locale, array $replace = []): string
    {
        return self::fill(self::raw($key, $part, $locale), $replace + self::times($key, $locale));
    }

    /**
     * The paragraphs of an email body.
     *
     * @param  array<string, string>  $replace  placeholder => value
     * @return list<string>
     */
    public static function lines(string $key, string $locale, array $replace = []): array
    {
        $replace += self::times($key, $locale);

        return array_map(fn (string $line) => self::fill($line, $replace), self::paragraphs(self::raw($key, 'lines', $locale)));
    }

    /**
     * What is wrong with texts someone typed. An empty text is fine: it means "use the default".
     *
     * @param  array<string, mixed>  $parts
     * @return array<string, string> part => message
     */
    public static function errors(string $key, array $parts): array
    {
        $errors = [];
        foreach ($parts as $part => $value) {
            if (! in_array($part, self::parts($key), true)) {
                $errors[$part] = 'This message has no such text.';

                continue;
            }
            if (! is_string($value) && $value !== null) {
                $errors[$part] = 'The text must be a string.';

                continue;
            }
            $text = self::normalize($part, (string) $value);
            $allowed = self::placeholders($key, $part);
            preg_match_all('/(?<![A-Za-z0-9]):([A-Za-z_]+)/', $text, $found);
            $unknown = array_values(array_unique(array_diff($found[1], $allowed)));

            $errors[$part] = match (true) {
                mb_strlen($text) > self::MAX_LENGTH[$part] => 'The text may not be longer than '.self::MAX_LENGTH[$part].' characters.',
                $part === 'lines' && count(self::paragraphs($text)) > self::MAX_PARAGRAPHS => 'An email may not have more than '.self::MAX_PARAGRAPHS.' paragraphs.',
                $unknown !== [] => "Unknown placeholder :{$unknown[0]}. ".($allowed ? 'This text can use: '.implode(', ', array_map(fn (string $name) => ":{$name}", $allowed)).'.' : 'This text has no placeholders.'),
                $part === 'unsubscribe' && $text !== '' && ! str_contains($text, ':url') => 'The unsubscribe line must contain :url, the link people unsubscribe with.',
                default => null,
            };
        }

        return array_filter($errors);
    }

    /**
     * Save texts that passed errors(). An empty text, or one equal to the default, removes the saved one.
     *
     * @param  array<string, string|null>  $parts
     * @return list<string> the parts whose saved text changed
     */
    public static function save(string $key, string $locale, array $parts, ?User $by = null): array
    {
        $changed = [];
        foreach ($parts as $part => $value) {
            $text = self::normalize($part, (string) $value);
            $id = self::id($key, $locale, $part);
            $row = DB::table('followup_texts')->where(['key' => $key, 'locale' => $locale, 'part' => $part]);

            if ($text === '' || $text === self::default($key, $part, $locale)) {
                if ($row->delete()) {
                    $changed[] = $part;
                }
            } elseif ((self::stored()[$id] ?? null) !== $text) {
                DB::table('followup_texts')->updateOrInsert(
                    ['key' => $key, 'locale' => $locale, 'part' => $part],
                    ['value' => $text, 'updated_by' => $by?->id, 'updated_at' => now(), 'created_at' => now()],
                );
                $changed[] = $part;
            }
        }
        Cache::forget(self::CACHE_KEY);

        return $changed;
    }

    /** Back to the defaults for one message in one language. Returns whether anything was saved before. */
    public static function reset(string $key, string $locale): bool
    {
        $deleted = DB::table('followup_texts')->where(['key' => $key, 'locale' => $locale])->delete();
        Cache::forget(self::CACHE_KEY);

        return $deleted > 0;
    }

    /**
     * Run $callback as if these texts were saved, without saving them (a preview).
     *
     * @param  array<string, string|null>  $parts
     */
    public static function withDraft(string $key, string $locale, array $parts, Closure $callback): mixed
    {
        foreach ($parts as $part => $value) {
            $text = self::normalize($part, (string) $value);
            self::$draft[self::id($key, $locale, $part)] = $text !== '' ? $text : self::default($key, $part, $locale);
        }

        try {
            return $callback();
        } finally {
            self::$draft = [];
        }
    }

    /**
     * One message as the admin panel shows it.
     *
     * @return array{key: string, label: string, channels: list<string>, urgent: bool, placeholders: array<string, list<string>>, limits: array<string, int>, texts: array<string, array<string, array{value: string, default: string, custom: bool}>>}
     */
    public static function describe(string $key): array
    {
        $parts = self::parts($key);
        $texts = [];
        foreach (self::LOCALES as $locale) {
            foreach ($parts as $part) {
                $default = self::default($key, $part, $locale);
                $value = self::stored()[self::id($key, $locale, $part)] ?? $default;
                $texts[$locale][$part] = ['value' => $value, 'default' => $default, 'custom' => $value !== $default];
            }
        }

        return [
            'key' => $key,
            'label' => Messages::LABELS[$key],
            'channels' => $key === self::SHARED ? ['email'] : Messages::CHANNELS[$key],
            'urgent' => in_array($key, Messages::URGENT, true),
            'placeholders' => array_combine($parts, array_map(fn (string $part) => self::placeholders($key, $part), $parts)),
            'limits' => array_intersect_key(self::MAX_LENGTH, array_flip($parts)),
            'texts' => $texts,
        ];
    }

    /** @return list<array<string, mixed>> every message, the shared texts first */
    public static function forAdmin(): array
    {
        return array_map(self::describe(...), [self::SHARED, ...array_keys(Messages::CHANNELS)]);
    }

    /** @return list<string> */
    private static function paragraphs(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/u', $text)), fn (string $line) => $line !== ''));
    }

    /** One line for everything but an email body, whose paragraphs are separated by one blank line. */
    private static function normalize(string $part, string $text): string
    {
        return $part === 'lines'
            ? implode("\n\n", self::paragraphs($text))
            : trim((string) preg_replace('/\s*\R\s*/u', ' ', $text));
    }

    /** @param  array<string, string>  $replace */
    private static function fill(string $text, array $replace): string
    {
        $pairs = [];
        foreach ($replace as $name => $value) {
            $pairs[":{$name}"] = (string) $value;
        }

        // One pass, longest name first: a value that itself looks like a placeholder is left alone.
        return $pairs ? strtr($text, $pairs) : $text;
    }

    /**
     * The days or hours a message's texts can name (:days, :hours), in the digits of its language.
     *
     * @return array<string, string> placeholder => value
     */
    private static function times(string $key, string $locale): array
    {
        $times = $key === self::SHARED ? [] : Timing::placeholders($key);

        return array_map(fn (int $number) => $locale === 'bn' ? strtr((string) $number, self::BANGLA_DIGITS) : (string) $number, $times);
    }

    private static function id(string $key, string $locale, string $part): string
    {
        return "{$locale}|{$key}|{$part}";
    }

    /** @return array<string, string> the saved texts by id */
    private static function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('followup_texts')->get(['key', 'locale', 'part', 'value'])
            ->mapWithKeys(fn (object $row) => [self::id($row->key, $row->locale, $row->part) => $row->value])->all());
    }
}
