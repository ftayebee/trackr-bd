<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Plans listed six features that nothing in the product does: custom loader, geo headers, cookie keeper,
 * bot detection, Slack alerts and webhook alerts. The pricing page showed them as included. This takes them
 * off every plan; they come back in App\Support\PlanFeatures when they are built. Seeds never overwrite
 * plans (admins own them), so this one-time change is a migration. The keys are written out here, not read
 * from PlanFeatures, so later edits there can't change history.
 */
return new class extends Migration
{
    private const UNBUILT = ['custom_loader', 'geo_headers', 'cookie_keeper', 'bot_detection', 'alerts_slack', 'alerts_webhook'];

    public function up(): void
    {
        foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
            $listed = json_decode((string) $plan->features, true);
            if (! is_array($listed)) {
                continue;
            }
            $built = array_values(array_diff($listed, self::UNBUILT));
            if ($built !== $listed) {
                DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($built), 'updated_at' => now()]);
            }
        }
    }

    /** Nothing to undo: which plan listed which feature is not kept. Add one back in Admin → Plans once it exists. */
    public function down(): void {}
};
