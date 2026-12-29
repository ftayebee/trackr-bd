<?php

namespace App\Support;

use App\Services\Payments\GatewayCredentials;
use Illuminate\Validation\Rule;

/**
 * Every platform setting an admin can change, with its type, default and rules.
 * Keys are "group.name"; the group is the section of the admin settings page.
 */
class SettingsRegistry
{
    /** @return array<string, array{type: 'string'|'bool'|'int'|'list', default: mixed, secret?: bool, internal?: bool, managed?: bool, lowercase?: bool, uppercase?: bool, message?: string, rules: array}> */
    public static function definitions(): array
    {
        $string = fn (array $extra = []) => ['type' => 'string', 'default' => '', 'rules' => ['nullable', 'string', 'max:255', ...$extra]];
        // The day of a follow-up reminder, later than the reminder before it and earlier than the one after.
        $day = fn (int $default, ?string $after = null, ?string $before = null) => ['type' => 'int', 'default' => $default,
            'rules' => ['integer', 'between:1,60', ...($after ? ["gt:followups.day_{$after}"] : []), ...($before ? ["lt:followups.day_{$before}"] : [])],
            'message' => 'Enter a day from 1 to 60. A later reminder needs a later day than the one before it.'];

        return [
            'company.legal_name' => $string(),
            'company.address' => ['type' => 'string', 'default' => '', 'rules' => ['nullable', 'string', 'max:1000']],
            'company.tax_id' => $string(),
            'company.support_email' => $string(['email']),
            'company.logo_url' => $string(['url']),
            'company.whatsapp' => $string(['regex:/^\+?[0-9 ]{8,20}$/']),

            'signup.open' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            // Off until Trackr's email is proven to reach inboxes; new sign-ups start verified while it is off.
            'signup.require_verification' => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
            // How long the link in the confirmation email works. People often find that email a day late.
            'signup.verify_link_hours' => ['type' => 'int', 'default' => 72, 'rules' => ['integer', 'between:1,168'],
                'message' => 'Enter a number of hours from 1 to 168 (7 days).'],
            'signup.allowed_domains' => ['type' => 'list', 'default' => [], 'lowercase' => true, 'rules' => ['array', 'max:100']],

            'defaults.region' => ['type' => 'string', 'default' => 'global', 'rules' => ['required', 'string', Rule::exists('regions', 'code')->where('active', true)], 'message' => 'Choose an active region.'],
            'defaults.plan' => ['type' => 'string', 'default' => 'free', 'rules' => ['required', 'string', Rule::exists('plans', 'code')->whereNull('retired_at')]],

            'limits.warn_percent' => ['type' => 'int', 'default' => 80, 'rules' => ['integer', 'between:1,100']],
            'limits.warn2_percent' => ['type' => 'int', 'default' => 100, 'rules' => ['integer', 'between:1,200']],
            'limits.block_percent' => ['type' => 'int', 'default' => 110, 'rules' => ['integer', 'between:100,500']],
            'limits.grace_days' => ['type' => 'int', 'default' => 3, 'rules' => ['integer', 'between:0,30']],

            'maintenance.enabled' => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
            'maintenance.message' => ['type' => 'string', 'default' => '', 'rules' => ['nullable', 'string', 'max:500']],

            // trackr.bd's own marketing tags, loaded on every page but /admin. Empty = that tag is not loaded.
            'tracking.gtm_id' => $string(['regex:/^GTM-[A-Z0-9]{4,10}$/i']) + ['uppercase' => true, 'message' => 'Enter a web container ID like GTM-ABC1234.'],
            // Optional: load gtm.js from a server container on our own domain (e.g. https://data.trackr.bd) instead of Google's.
            'tracking.gtm_server_url' => $string(['url:https', 'not_regex:/[?#]/']) + ['message' => 'Enter an https:// address with no query string, e.g. https://data.trackr.bd.'],
            'tracking.meta_pixel_id' => $string(['regex:/^[0-9]{8,20}$/']) + ['message' => 'A Meta Pixel ID is only digits, e.g. 123456789012345.'],
            'tracking.google_ads_id' => $string(['regex:/^AW-[0-9]{6,15}$/i']) + ['uppercase' => true, 'message' => 'Enter a Google Ads tag ID like AW-123456789.'],

            // Follow-up emails and SMS (followups:run, hourly). Off until switched on; test mode sends every message
            // to the test address and number instead of the customer.
            'followups.enabled' => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
            'followups.test_mode' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            'followups.test_email' => $string(['email']),
            'followups.test_phone' => $string(['regex:'.PhoneNumber::PATTERN]) + ['message' => 'Enter a Bangladeshi mobile number as +8801XXXXXXXXX.'],
            // Resend sends the follow-up emails and reports bounces to /resend/webhook; without its key they go
            // through the normal mailer. SMSFlow BD sends phone codes and follow-up SMS.
            'followups.resend_api_key' => [...$string(), 'secret' => true],
            'followups.resend_webhook_secret' => [...$string(), 'secret' => true],
            'followups.sms_api_key' => [...$string(), 'secret' => true],
            // The most phone-confirmation codes sent in a day, to everyone together. Past it, no code is sent.
            'followups.sms_daily_codes' => ['type' => 'int', 'default' => 300, 'rules' => ['integer', 'between:1,100000']],
            // When each reminder goes out (App\Services\FollowUps\Timing): the day counted from sign-up, from the
            // container's creation or from the last visit. A reminder keeps its name when its day is changed.
            'followups.day_unverified_1' => $day(1, before: 'unverified_3'),
            'followups.day_unverified_3' => $day(3, after: 'unverified_1', before: 'unverified_7'),
            'followups.day_unverified_7' => $day(7, after: 'unverified_3'),
            'followups.day_no_container_1' => $day(1, before: 'no_container_4'),
            'followups.day_no_container_4' => $day(4, after: 'no_container_1'),
            'followups.day_awaiting_config_1' => $day(1, before: 'awaiting_config_3'),
            'followups.day_awaiting_config_3' => $day(3, after: 'awaiting_config_1'),
            'followups.day_away_3' => $day(3),
            'followups.data_stopped_hours' => ['type' => 'int', 'default' => 48, 'rules' => ['integer', 'between:24,168'],
                'message' => 'Enter a number of hours from 24 to 168.'],
            // SMS that can wait are sent between these hours in Bangladesh; urgent alerts go at any hour.
            'followups.sms_from_hour' => ['type' => 'int', 'default' => 9, 'rules' => ['integer', 'between:0,23', 'lt:followups.sms_until_hour'],
                'message' => 'Enter an hour from 0 to 23, earlier than the end hour.'],
            'followups.sms_until_hour' => ['type' => 'int', 'default' => 21, 'rules' => ['integer', 'between:1,24', 'gt:followups.sms_from_hour'],
                'message' => 'Enter an hour from 1 to 24, later than the start hour.'],

            'mail.host' => $string(),
            'mail.port' => ['type' => 'int', 'default' => 587, 'rules' => ['integer', 'between:1,65535']],
            'mail.username' => $string(),
            'mail.password' => [...$string(), 'secret' => true],
            'mail.encryption' => ['type' => 'string', 'default' => 'tls', 'rules' => ['nullable', Rule::in(['tls', 'ssl', ''])]],
            'mail.from_address' => $string(['email']),
            'mail.from_name' => $string(),

            // Payment gateway switches: changed only from the Payment gateways page, which checks the keys first.
            'payments.paddle.enabled' => ['type' => 'bool', 'default' => true, 'managed' => true, 'rules' => ['boolean']],
            'payments.stripe.enabled' => ['type' => 'bool', 'default' => false, 'managed' => true, 'rules' => ['boolean']],
            'payments.bkash.enabled' => ['type' => 'bool', 'default' => false, 'managed' => true, 'rules' => ['boolean']],
            'payments.sslcommerz.enabled' => ['type' => 'bool', 'default' => false, 'managed' => true, 'rules' => ['boolean']],
            'payments.eps.enabled' => ['type' => 'bool', 'default' => false, 'managed' => true, 'rules' => ['boolean']],
            // Each gateway's keys and sandbox flag, typed on the Payment gateways page (secrets encrypted).
            ...GatewayCredentials::settingDefinitions(),

            // Written by the platform itself, shown read-only.
            // Display only: taka shown beside USD when a plan has no admin-set BDT price.
            'billing.bdt_per_usd' => ['type' => 'float', 'default' => 122, 'rules' => ['numeric', 'between:1,1000']],
            // Keep billing.bdt_per_usd at the day's market rate (billing:bdt-rate, every 6 hours); off = typed by hand.
            'billing.bdt_rate_auto' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
            'billing.bdt_rate_updated_at' => ['type' => 'string', 'default' => '', 'internal' => true, 'rules' => []],
            'billing.bdt_rate_source' => ['type' => 'string', 'default' => '', 'internal' => true, 'rules' => []],
            // Whether USD (Paddle, Stripe) is offered, and the taka periods (3, 6, 12 months) with their discounts.
            ...BillingPeriods::settingDefinitions(),
            'billing.last_sync_at' => ['type' => 'string', 'default' => '', 'internal' => true, 'rules' => []],
        ];
    }

    public static function definition(string $key): array
    {
        return self::definitions()[$key] ?? throw new \InvalidArgumentException("Unknown setting: {$key}");
    }
}
