<?php

namespace Tests\Feature\FollowUps;

use App\Services\FollowUps\Messages;
use App\Support\MailPreviews;
use Tests\TestCase;

class FollowUpTextsTest extends TestCase
{
    private const SHARED = ['greeting', 'greeting_plain', 'salutation', 'unsubscribe'];

    /** Everything a rule may pass to a text. */
    private const PARAMS = [
        'container' => 'Shop', 'host' => 'sst.shop.com', 'workspace' => 'Shop', 'site' => 'trackr.bd/app', 'url' => 'https://trackr.bd/app',
        // Filled by Timing from the admin settings, not by a rule.
        'days' => 3, 'hours' => 48,
    ];

    public function test_the_list_names_every_message_the_rules_send(): void
    {
        $this->assertSame([
            'unverified_1' => ['email'], 'unverified_3' => ['email', 'sms'], 'unverified_7' => ['email'],
            'no_container_1' => ['email'], 'no_container_4' => ['email'],
            'awaiting_config_1' => ['email'], 'awaiting_config_3' => ['email'],
            'away_3' => ['email'],
            'domain_disconnected' => ['email', 'sms'], 'data_stopped' => ['email', 'sms'],
            'payment_due' => ['sms'], 'limit_reached' => ['sms'],
        ], Messages::CHANNELS);
    }

    public function test_every_message_has_complete_text_in_both_languages(): void
    {
        foreach (['en', 'bn'] as $locale) {
            $this->assertEqualsCanonicalizing(
                [...self::SHARED, ...array_keys(Messages::CHANNELS)], array_keys(trans('followups', [], $locale)),
                "lang/{$locale}/followups.php and Messages::CHANNELS list different messages.",
            );
            foreach (self::SHARED as $key) {
                $this->assertFilled("followups.{$key}", $locale);
            }
            foreach (Messages::CHANNELS as $key => $channels) {
                $parts = [...(in_array('email', $channels, true) ? ['subject', 'lines', 'action', 'reason'] : []), ...(in_array('sms', $channels, true) ? ['sms'] : [])];
                $this->assertEqualsCanonicalizing($parts, array_keys(trans("followups.{$key}", [], $locale)), "{$locale} {$key} has the wrong parts.");
                foreach ($parts as $part) {
                    $this->assertFilled("followups.{$key}.{$part}", $locale);
                }
            }
        }
    }

    /** The text exists, is not empty, and no placeholder is left once the rules' values are filled in. */
    private function assertFilled(string $key, string $locale): void
    {
        $text = trans($key, self::PARAMS + ['name' => 'Rahim'], $locale);
        $this->assertNotSame($key, $text, "{$locale} {$key} is missing.");
        foreach ((array) $text as $line) {
            $this->assertIsString($line);
            $this->assertNotSame('', trim($line), "{$locale} {$key} is empty.");
            $this->assertDoesNotMatchRegularExpression('/:[a-z_]+/i', $line, "{$locale} {$key} has a placeholder no rule fills.");
        }
    }

    public function test_an_sms_fits_in_three_parts(): void
    {
        // A Bangla SMS holds 70 characters, or 67 per part when it is split.
        foreach (['en', 'bn'] as $locale) {
            foreach (Messages::CHANNELS as $key => $channels) {
                if (in_array('sms', $channels, true)) {
                    $text = trans("followups.{$key}.sms", ['container' => 'My online shop', 'host' => 'data.my-online-shop.com', 'workspace' => 'My online shop', 'site' => 'trackr.bd/app'], $locale);
                    $this->assertLessThanOrEqual(3 * 67, mb_strlen($text), "{$locale} {$key} SMS is too long: {$text}");
                }
            }
        }
    }

    public function test_every_follow_up_has_a_preview(): void
    {
        $names = MailPreviews::names();
        foreach (Messages::emailKeys() as $key) {
            foreach (['en', 'bn'] as $locale) {
                $this->assertContains("followup-{$key}-{$locale}", $names);
                $html = MailPreviews::render("followup-{$key}-{$locale}");
                $this->assertStringContainsString(e(trans("followups.{$key}.action", [], $locale)), $html);
                $this->assertSame(! in_array($key, Messages::URGENT, true), str_contains($html, '/unsubscribe?t='), "{$key} unsubscribe link");
                $this->assertDoesNotMatchRegularExpression('/followups\.[a-z_0-9]+\./', $html);
            }
        }
        $this->assertNotContains('followup-payment_due-en', $names);
    }
}
