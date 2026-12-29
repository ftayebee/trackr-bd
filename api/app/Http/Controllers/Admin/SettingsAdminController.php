<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TestEmail;
use App\Support\AdminAudit;
use App\Support\Settings;
use App\Support\SettingsRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class SettingsAdminController extends Controller
{
    /** Extra read-only sections (billing adds "paddle"); each returns an array. */
    public static array $sections = [];

    public function index()
    {
        return $this->response();
    }

    /** Reconcile subscriptions and recent transactions from Paddle now (billing:sync). */
    public function paddleSync()
    {
        $code = Artisan::call('billing:sync');
        $output = trim(Artisan::output());
        AdminAudit::record('billing.synced', null, null, ['ok' => $code === 0]);
        if ($code !== 0) {
            return response()->json(['message' => $output ?: 'Sync failed.'], 422);
        }

        return response()->json(['message' => $output] + json_decode($this->response()->getContent(), true));
    }

    public function update(Request $request)
    {
        $input = $request->all();
        $values = [];
        foreach (SettingsRegistry::definitions() as $key => $def) {
            if (! empty($def['managed']) && Arr::has($input, $key)) {
                throw ValidationException::withMessages([$key => 'Change this on the Payment gateways page.']);
            }
            if (Arr::has($input, $key)) {
                $values[$key] = Arr::get($input, $key);
            }
        }
        Settings::set($values, $request->user());

        return $this->response();
    }

    public function testEmail(Request $request)
    {
        $data = $request->validate(['to' => ['required', 'email']]);

        try {
            Mail::to($data['to'])->send(new TestEmail);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['to' => 'Sending failed: '.str($e->getMessage())->limit(200)]);
        }

        return response()->json(['message' => "Test email sent to {$data['to']}."]);
    }

    private function response()
    {
        $data = Settings::forAdmin();
        // Read-only: the address to give Resend when adding the webhook whose secret is saved here.
        $data['followups']['webhook_url'] = route('resend.webhook');
        foreach (self::$sections as $name => $section) {
            $data[$name] = $section();
        }

        return response()->json(['data' => $data]);
    }
}
