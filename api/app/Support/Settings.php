<?php

namespace App\Support;

use App\Models\User;
use App\Services\Payments\GatewayCredentials;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Platform settings stored as key/value rows. Values are JSON; secret values are encrypted at rest
 * and stay encrypted in the cache, decrypted only when read.
 */
class Settings
{
    private const CACHE_KEY = 'settings:all';

    /** The store as read once by applyRuntimeConfig(), only while it runs. */
    private static ?array $snapshot = null;

    public static function get(string $key): mixed
    {
        $def = SettingsRegistry::definition($key);
        $stored = self::stored();
        if (! array_key_exists($key, $stored)) {
            return $def['default'];
        }

        $raw = ! empty($def['secret']) ? Crypt::decryptString($stored[$key]) : $stored[$key];

        return self::cast($def, json_decode($raw, true));
    }

    /**
     * Validate and save values given as flat "group.name" keys. For a secret, '' or null keeps the current
     * value (a form leaves it blank) and ['clear' => true] removes it. Audits the keys that changed, never values.
     *
     * @param  array<string, mixed>  $values
     * @return list<string> the keys that changed
     */
    public static function set(array $values, ?User $by = null): array
    {
        $defs = SettingsRegistry::definitions();
        $values = array_filter($values, fn ($v, $k) => isset($defs[$k]) && empty($defs[$k]['internal'])
            && ! (! empty($defs[$k]['secret']) && ($v === '' || $v === null)), ARRAY_FILTER_USE_BOTH);
        $clear = [];
        foreach ($values as $key => $value) {
            if (is_array($value) && $defs[$key]['type'] !== 'list') {
                if (! empty($value['clear'])) {
                    $clear[] = $key;
                }
                unset($values[$key]);
            }
        }

        $rules = [];
        $messages = [];
        foreach (array_keys($values) as $key) {
            $rules[$key] = $defs[$key]['rules'];
            if (isset($defs[$key]['message'])) {
                $messages[$key] = $defs[$key]['message'];
            }
            if ($defs[$key]['type'] === 'list') {
                $rules[$key.'.*'] = ['string', 'max:255'];
            }
        }
        // A rule may compare one number with another (a later reminder needs a later day): the saved number
        // stands in for one that was not sent.
        $data = $values;
        foreach ($defs as $key => $def) {
            if ($def['type'] !== 'int') {
                continue;
            }
            $number = array_key_exists($key, $data) ? $data[$key] : self::get($key);
            $data[$key] = is_string($number) && ctype_digit($number) ? (int) $number : $number;
        }
        Validator::make(Arr::undot($data), $rules, $messages)->validate();

        $changed = [];
        foreach ($clear as $key) {
            if (array_key_exists($key, self::stored())) {
                DB::table('settings')->where('key', $key)->delete();
                $changed[] = $key;
            }
        }
        foreach ($values as $key => $value) {
            $def = $defs[$key];
            $value = self::cast($def, $value);
            if ($value === self::get($key) && array_key_exists($key, self::stored())) {
                continue;
            }
            self::write($key, $value, $by);
            $changed[] = $key;
        }

        Cache::forget(self::CACHE_KEY);
        if ($changed && $by) {
            AdminAudit::record('settings.updated', null, null, ['keys' => $changed]);
        }
        if (array_filter($changed, fn ($k) => str_starts_with($k, 'mail.') || str_starts_with($k, 'payments.') || str_starts_with($k, 'followups.'))) {
            self::applyRuntimeConfig();
        }

        return $changed;
    }

    /** Whether a value has been saved (as opposed to the default standing in). */
    public static function has(string $key): bool
    {
        SettingsRegistry::definition($key);

        return array_key_exists($key, self::stored());
    }

    /**
     * Put settings that live in the admin panel into effect: SMTP, the follow-up mailer, and payment gateway keys. Runs at app start, after
     * saving, and before each queued job (a long-running worker picks up changes made since it started).
     */
    public static function applyRuntimeConfig(): void
    {
        // Runs on every request and every queued job: read the store once, not once per setting.
        self::$snapshot = self::stored();
        try {
            self::applyMailConfig();
            app(GatewayCredentials::class)->apply();
        } finally {
            self::$snapshot = null;
        }
    }

    /** Write a value the platform owns (internal keys included), without validation or audit. */
    public static function put(string $key, mixed $value): void
    {
        self::write($key, self::cast(SettingsRegistry::definition($key), $value), null);
        Cache::forget(self::CACHE_KEY);
    }

    /** All settings grouped by section, secrets masked, internal keys included read-only. */
    public static function forAdmin(): array
    {
        $out = [];
        foreach (SettingsRegistry::definitions() as $key => $def) {
            if (! empty($def['managed'])) {
                continue;
            }
            $value = self::get($key);
            if (! empty($def['secret'])) {
                $value = ['set' => $value !== '', 'hint' => $value !== '' ? substr((string) $value, -4) : ''];
            }
            Arr::set($out, $key, $value);
        }

        return $out;
    }

    /**
     * Point Laravel's mailer at the SMTP server configured in settings, if there is one,
     * and make the company support address the Reply-To of every email.
     */
    public static function applyMailConfig(): void
    {
        $support = self::get('company.support_email');
        config(['mail.reply_to' => $support ? ['address' => $support, 'name' => self::get('company.legal_name') ?: config('app.name')] : null]);

        $host = self::get('mail.host');
        if ($host !== '') {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $host,
                'mail.mailers.smtp.port' => self::get('mail.port'),
                'mail.mailers.smtp.username' => self::get('mail.username') ?: null,
                'mail.mailers.smtp.password' => self::get('mail.password') ?: null,
                'mail.mailers.smtp.scheme' => self::get('mail.encryption') === 'ssl' ? 'smtps' : 'smtp',
            ]);
            if ($from = self::get('mail.from_address')) {
                config(['mail.from.address' => $from, 'mail.from.name' => self::get('mail.from_name') ?: config('app.name')]);
            }
        }
        // Follow-up emails go through Resend's SMTP service when its API key is saved, so its webhook can
        // report bounces and complaints. Without a key the mailer has no host and they use the default mailer.
        $resend = self::get('followups.resend_api_key');
        config(['mail.mailers.followups.host' => $resend !== '' ? 'smtp.resend.com' : null, 'mail.mailers.followups.password' => $resend ?: null]);

        app()->forgetInstance('mail.manager');
        app()->forgetInstance('mailer');
    }

    private static function write(string $key, mixed $value, ?User $by): void
    {
        $json = json_encode($value);
        DB::table('settings')->updateOrInsert(['key' => $key], [
            'value' => ! empty(SettingsRegistry::definition($key)['secret']) ? Crypt::encryptString($json) : $json,
            'updated_by' => $by?->id,
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, string> raw stored values (secrets still encrypted) */
    private static function stored(): array
    {
        if (self::$snapshot !== null) {
            return self::$snapshot;
        }

        return Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('settings')->pluck('value', 'key')->all());
    }

    private static function cast(array $def, mixed $value): mixed
    {
        return match ($def['type']) {
            'bool' => (bool) $value,
            'int' => (int) $value,
            'float' => (float) $value == (int) $value ? (int) $value : (float) $value,
            'list' => array_values(array_unique(array_filter(array_map(
                fn ($v) => ! empty($def['lowercase']) ? strtolower(trim((string) $v)) : trim((string) $v),
                (array) $value,
            ), fn ($v) => $v !== ''))),
            default => ! empty($def['uppercase']) ? strtoupper(trim((string) ($value ?? ''))) : (string) ($value ?? ''),
        };
    }
}
