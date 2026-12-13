<?php

namespace App\Support;

/**
 * What every Trackr email shows around its content: the logo and the company footer.
 * Read from Admin → Settings → Company, with sensible fallbacks before those are filled in.
 */
class MailBranding
{
    /** A PNG, not SVG: email clients don't show SVG reliably. */
    public static function logoUrl(): string
    {
        return Settings::get('company.logo_url') ?: rtrim(config('platform.frontend_url'), '/').'/email/logo.png';
    }

    public static function homeUrl(): string
    {
        return rtrim(config('platform.frontend_url'), '/');
    }

    /** @return array{name: string, address: string, support: string} */
    public static function footer(): array
    {
        return [
            'name' => Settings::get('company.legal_name') ?: 'Trackr',
            'address' => Settings::get('company.address'),
            'support' => Settings::get('company.support_email'),
        ];
    }
}
