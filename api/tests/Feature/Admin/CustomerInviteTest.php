<?php

namespace Tests\Feature\Admin;

use App\Models\CustomerInvite;
use App\Models\Plan;
use App\Models\PlanRequest;
use App\Models\User;
use App\Notifications\CustomerInvitation;
use App\Notifications\InvoiceIssued;
use App\Support\Settings;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** An admin invites a new customer on a plan: account, workspace, container, taka invoice and one email with the PDF. */
class CustomerInviteTest extends TestCase
{
    private const PASSWORD = 'a-Long-enough-pass-1';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Notification::fake();
        config(['payments.gateways.bkash' => ['sandbox' => true, 'app_key' => 'k', 'app_secret' => 's', 'username' => 'u', 'password' => 'p']]);
        Settings::put('payments.bkash.enabled', true);
    }

    private function invite(array $overrides = [])
    {
        return $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/customer-invites', [
            'name' => 'Nadia Karim', 'email' => 'Nadia@Shop.test', 'company' => 'Nadia Shop',
            'plan' => 'pro', 'interval' => 'month', 'due_days' => 7, ...$overrides,
        ]);
    }

    /** The set-up link's token, read from the email that was sent. */
    private function tokenFor(User $user): string
    {
        $token = null;
        Notification::assertSentTo($user, CustomerInvitation::class, function (CustomerInvitation $n) use (&$token) {
            $token = $n->token;

            return true;
        });

        return $token;
    }

    public function test_inviting_creates_the_account_on_the_plan_and_emails_one_link_with_the_pdf_invoice(): void
    {
        $this->invite()->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.plan.code', 'pro')
            ->assertJsonPath('data.invoice.status', 'open')
            ->assertJsonPath('data.invoice.currency', 'BDT');

        $user = User::where('email', 'nadia@shop.test')->firstOrFail();
        $invite = CustomerInvite::firstOrFail();
        $this->assertSame('Nadia Shop', $invite->workspace->name);
        $this->assertTrue($invite->workspace->members()->whereKey($user->id)->exists());
        $this->assertSame($invite->workspace_id, $invite->container->workspace_id);
        $this->assertSame($invite->container_id, $invite->invoice->container_id);
        $this->assertSame(Plan::where('code', 'pro')->first()->bdtPrice('month'), (int) $invite->invoice->amount_minor);
        $this->assertNull($user->email_verified_at);

        Notification::assertNotSentTo($user, InvoiceIssued::class);
        Notification::assertSentTo($user, CustomerInvitation::class, function (CustomerInvitation $n) use ($user, $invite) {
            $mail = $n->toMail($user);
            $this->assertSame(rtrim(config('platform.frontend_url'), '/').'/welcome/'.$n->token, $mail->actionUrl);
            $this->assertCount(1, $mail->rawAttachments);
            $this->assertSame("{$invite->invoice->number}.pdf", $mail->rawAttachments[0]['name']);
            $this->assertStringStartsWith('%PDF', $mail->rawAttachments[0]['data']);

            return true;
        });
    }

    public function test_a_hidden_plan_is_offered_to_the_new_workspace_and_the_request_is_marked_won(): void
    {
        $plan = Plan::create([
            'code' => 'acme_custom', 'name' => 'Acme custom', 'request_limit' => 30_000_000, 'domain_limit' => 25,
            'log_retention_days' => 30, 'replicas' => 3, 'features' => ['logs'], 'public' => false, 'sort' => 99, 'price_bdt_month' => 1_800_000,
        ]);
        $request = PlanRequest::create(['name' => 'Nadia Karim', 'email' => 'nadia@shop.test', 'message' => '30M requests', 'status' => 'new']);

        $this->invite(['plan' => 'acme_custom', 'plan_request_id' => $request->id])->assertCreated();

        $invite = CustomerInvite::firstOrFail();
        $this->assertTrue($plan->workspaces()->whereKey($invite->workspace_id)->exists());
        $request->refresh();
        $this->assertSame('won', $request->status);
        $this->assertSame($invite->user_id, $request->user_id);
        $this->assertSame($plan->id, $request->plan_id);
    }

    public function test_an_email_that_already_has_an_account_is_refused(): void
    {
        User::factory()->create(['email' => 'nadia@shop.test']);

        $this->invite()->assertUnprocessable()->assertJsonValidationErrors([
            'email' => 'This email already has a Trackr account. Open that customer and use New invoice or Offer a plan instead.',
        ]);
        $this->assertSame(0, CustomerInvite::count());
    }

    public function test_the_free_plan_cannot_be_invoiced_and_nothing_is_created(): void
    {
        $this->invite(['plan' => 'free'])->assertUnprocessable()->assertJsonValidationErrors(['plan' => 'Choose a paid plan that is not retired.']);
        $this->assertNull(User::where('email', 'nadia@shop.test')->first());
    }

    public function test_without_a_taka_gateway_nothing_is_created(): void
    {
        Settings::put('payments.bkash.enabled', false);

        $this->invite()->assertUnprocessable()->assertJsonValidationErrors('plan');
        $this->assertNull(User::where('email', 'nadia@shop.test')->first());
    }

    public function test_required_fields(): void
    {
        $this->actingAs($this->platformAdmin())->postJson('/api/v1/admin/customer-invites', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'plan', 'interval', 'due_days']);
    }

    public function test_only_platform_admins_can_invite(): void
    {
        $this->postJson('/api/v1/admin/customer-invites', [])->assertUnauthorized();
        [$customer] = $this->userWithWorkspace();
        $this->actingAs($customer)->postJson('/api/v1/admin/customer-invites', [])->assertForbidden();
    }

    public function test_the_customer_sets_a_password_once_and_can_then_sign_in(): void
    {
        $this->invite()->assertCreated();
        $user = User::where('email', 'nadia@shop.test')->firstOrFail();
        $token = $this->tokenFor($user);
        $invite = CustomerInvite::firstOrFail();

        $this->getJson("/api/v1/customer-invites/{$token}")->assertOk()
            ->assertJsonPath('data.email', 'nadia@shop.test')
            ->assertJsonPath('data.invoice.id', $invite->gateway_invoice_id);

        $this->postJson("/api/v1/customer-invites/{$token}/accept", ['password' => self::PASSWORD, 'password_confirmation' => 'different'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson("/api/v1/customer-invites/{$token}/accept", ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertOk()->assertJsonPath('data.invoice_id', $invite->gateway_invoice_id);

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertNotNull($invite->fresh()->accepted_at);
        $this->app['auth']->forgetGuards(); // the admin who invited is no longer the one signed in
        $this->postJson('/auth/login', ['email' => 'nadia@shop.test', 'password' => self::PASSWORD])->assertOk();

        // The link works once.
        $this->getJson("/api/v1/customer-invites/{$token}")->assertNotFound();
    }

    public function test_an_expired_link_is_refused(): void
    {
        $this->invite()->assertCreated();
        $token = $this->tokenFor(User::where('email', 'nadia@shop.test')->firstOrFail());
        CustomerInvite::query()->update(['expires_at' => now()->subMinute()]);

        $this->postJson("/api/v1/customer-invites/{$token}/accept", ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertNotFound();
    }

    public function test_resending_replaces_the_link_and_is_refused_once_accepted(): void
    {
        $this->invite()->assertCreated();
        $user = User::where('email', 'nadia@shop.test')->firstOrFail();
        $old = $this->tokenFor($user);
        $invite = CustomerInvite::firstOrFail();
        Notification::fake();

        $this->actingAs($this->platformAdmin('Second Admin'))->postJson("/api/v1/admin/customer-invites/{$invite->id}/resend")->assertOk();
        $new = $this->tokenFor($user);
        $this->assertNotSame($old, $new);
        $this->getJson("/api/v1/customer-invites/{$old}")->assertNotFound();

        $this->postJson("/api/v1/customer-invites/{$new}/accept", ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();
        $this->actingAs($this->platformAdmin('Third Admin'))->postJson("/api/v1/admin/customer-invites/{$invite->id}/resend")
            ->assertUnprocessable()->assertJsonValidationErrors(['invite' => 'This customer has already set up their account.']);
    }
}
