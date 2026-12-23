<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\BillingPeriods;
use App\Support\Settings;

/** Public platform facts the web app needs before sign-in: banner, sign-up, company, marketing tags. */
class PlatformController extends Controller
{
    public function __invoke()
    {
        return response()->json([
            'maintenance' => [
                'enabled' => Settings::get('maintenance.enabled'),
                'message' => Settings::get('maintenance.message'),
            ],
            'signup_open' => Settings::get('signup.open'),
            'company' => [
                'name' => Settings::get('company.legal_name') ?: config('app.name'),
                'support_email' => Settings::get('company.support_email'),
                'whatsapp' => Settings::get('company.whatsapp') ?: null,
            ],
            // trackr.bd's own tags for the web app to load; null = not set.
            'tracking' => [
                'gtm_id' => Settings::get('tracking.gtm_id') ?: null,
                'gtm_server_url' => rtrim(Settings::get('tracking.gtm_server_url'), '/') ?: null,
                'meta_pixel_id' => Settings::get('tracking.meta_pixel_id') ?: null,
                'google_ads_id' => Settings::get('tracking.google_ads_id') ?: null,
            ],
            'bdt_per_usd' => Settings::get('billing.bdt_per_usd'),
            'billing' => ['usd' => BillingPeriods::usdEnabled(), 'periods' => BillingPeriods::forPublic()],
        ]);
    }
}
