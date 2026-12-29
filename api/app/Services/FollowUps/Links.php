<?php

namespace App\Services\FollowUps;

/** Where follow-up messages send people. */
final class Links
{
    /** A dashboard page: app('/billing') is https://trackr.bd/app/billing. */
    public static function app(string $path = ''): string
    {
        return rtrim((string) config('platform.frontend_url'), '/').'/app'.$path;
    }

    /** The dashboard as written in an SMS, without the scheme: trackr.bd/app. */
    public static function site(): string
    {
        return parse_url((string) config('platform.frontend_url'), PHP_URL_HOST).'/app';
    }
}
