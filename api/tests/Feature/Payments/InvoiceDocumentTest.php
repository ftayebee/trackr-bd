<?php

namespace Tests\Feature\Payments;

use App\Enums\WorkspaceRole;
use App\Models\Container;
use App\Models\GatewayInvoice;
use App\Models\GatewaySubscription;
use App\Models\Plan;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\InvoiceIssued;
use App\Notifications\PaymentReceived;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Tests\TestCase;

class InvoiceDocumentTest extends TestCase
{
    private User $owner;

    private Workspace $ws;

    private Container $container;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->ws] = $this->userWithWorkspace('Ada Lovelace');
        $this->ws->forceFill(['name' => 'Analytical Engines'])->save();
        $this->container = $this->makeContainer($this->ws, 'eu', 'pro');
    }

    private function invoice(array $attrs = []): GatewayInvoice
    {
        return GatewayInvoice::create([
            'workspace_id' => $this->ws->id, 'container_id' => $this->container->id,
            'plan_id' => Plan::where('code', 'pro')->value('id'), 'interval' => 'quarter', 'currency' => 'BDT', 'amount_minor' => 299700,
            'status' => 'paid', 'period_start' => now()->startOfDay(), 'period_end' => now()->startOfDay()->addMonths(3),
            'due_at' => now(), 'paid_at' => now(), 'paid_gateway' => 'eps', 'reference' => 'EPS-REF-7781',
            ...$attrs,
        ]);
    }

    private function subscription(string $status): GatewaySubscription
    {
        return GatewaySubscription::create([
            'container_id' => $this->container->id, 'workspace_id' => $this->ws->id, 'plan_id' => Plan::where('code', 'pro')->value('id'),
            'interval' => 'quarter', 'gateway' => 'eps', 'currency' => 'BDT', 'amount_minor' => 299700, 'status' => $status,
        ]);
    }

    public function test_owner_downloads_the_pdf(): void
    {
        $invoice = $this->invoice();

        $res = $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/pdf")->assertOk();

        $this->assertStringStartsWith('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringContainsString("{$invoice->number}.pdf", $res->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_html_shows_the_invoice(): void
    {
        $invoice = $this->invoice();

        $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertOk()
            ->assertSee($invoice->number)->assertSee('BDT 2,997.00')->assertSee('Analytical Engines')
            ->assertSee($this->owner->email)->assertSee('Paid')->assertSee('EPS')->assertSee('EPS-REF-7781')
            ->assertDontSee('class="badge due"', false);
    }

    public function test_manually_paid_invoice_names_no_method_and_shows_the_next_bill(): void
    {
        $invoice = $this->invoice(['paid_gateway' => null, 'reference' => null, 'gateway_subscription_id' => $this->subscription('active')->id]);

        $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertOk()
            ->assertSee('Paid')->assertDontSee('Method')
            ->assertSee('Next bill')->assertSee(now()->startOfDay()->addMonths(3)->toFormattedDateString());
    }

    public function test_paid_invoice_of_an_ended_subscription_shows_no_next_bill(): void
    {
        $invoice = $this->invoice(['gateway_subscription_id' => $this->subscription('canceled')->id]);

        $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertOk()->assertDontSee('Next bill');
    }

    public function test_open_invoice_shows_due_date(): void
    {
        $invoice = $this->invoice(['status' => 'open', 'paid_at' => null, 'paid_gateway' => null, 'reference' => null, 'due_at' => now()->addDays(7)]);

        $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertOk()
            ->assertSee('Due')->assertSee(now()->addDays(7)->toFormattedDateString())
            // The app's invoice page offers "Pay invoice" when it finds this marker.
            ->assertSee('class="badge due"', false)
            ->assertSee("/app/billing?invoice={$invoice->id}", false);
    }

    public function test_other_workspace_gets_403(): void
    {
        $invoice = $this->invoice();
        [$stranger] = $this->userWithWorkspace('Grace Hopper');

        $this->actingAs($stranger)->get("/api/v1/gateway-invoices/{$invoice->id}/pdf")->assertForbidden();
        $this->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertForbidden();
    }

    public function test_member_without_billing_gets_403(): void
    {
        $invoice = $this->invoice();
        [$dev] = $this->userWithWorkspace('Dev Person');
        $this->ws->members()->attach($dev->id, ['role' => WorkspaceRole::Developer->value]);

        $this->actingAs($dev)->get("/api/v1/gateway-invoices/{$invoice->id}/pdf")->assertForbidden();
    }

    public function test_void_invoice_is_404_for_customers(): void
    {
        $invoice = $this->invoice(['status' => 'void', 'paid_at' => null]);

        $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/pdf")->assertNotFound();
    }

    public function test_renders_without_container_or_period_end(): void
    {
        $invoice = $this->invoice(['container_id' => null, 'period_end' => null]);

        $this->actingAs($this->owner)->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertOk()->assertSee($invoice->number);
        $this->get("/api/v1/gateway-invoices/{$invoice->id}/pdf")->assertOk();
    }

    public function test_invoice_issued_email_attaches_pdf(): void
    {
        $invoice = $this->invoice(['status' => 'open', 'paid_at' => null, 'paid_gateway' => null, 'due_at' => now()->addDays(7)]);

        $this->assertPdfAttached((new InvoiceIssued($invoice))->toMail($this->owner), $invoice);
    }

    public function test_payment_received_email_attaches_pdf(): void
    {
        $invoice = $this->invoice();

        $this->assertPdfAttached((new PaymentReceived($invoice))->toMail($this->owner), $invoice);
    }

    public function test_admin_downloads_any_invoice_pdf_including_void(): void
    {
        $invoice = $this->invoice(['status' => 'void', 'paid_at' => null]);

        $this->actingAs($this->platformAdmin())->get("/api/v1/admin/gateway-invoices/{$invoice->id}/pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get("/api/v1/admin/gateway-invoices/{$invoice->id}/html")->assertOk()->assertSee($invoice->number);
        $this->actingAs($this->owner)->get("/api/v1/admin/gateway-invoices/{$invoice->id}/pdf")->assertForbidden();
    }

    public function test_admin_invoice_list_filters_by_workspace(): void
    {
        $mine = $this->invoice();
        [, $otherWs] = $this->userWithWorkspace('Grace Hopper');
        $this->invoice(['workspace_id' => $otherWs->id, 'container_id' => null]);

        $ids = collect($this->actingAs($this->platformAdmin())->getJson("/api/v1/admin/gateway-invoices?workspace={$this->ws->id}")->assertOk()->json('data'))->pluck('id');
        $this->assertEquals([$mine->id], $ids->all());
    }

    public function test_email_still_sends_without_the_pdf_when_it_fails(): void
    {
        Exceptions::fake();
        Pdf::shouldReceive('loadHTML')->andThrow(new RuntimeException('dompdf broke'));
        $invoice = $this->invoice();

        $mail = (new PaymentReceived($invoice))->toMail($this->owner);

        $this->assertSame([], $mail->rawAttachments);
        $this->assertStringContainsString($invoice->number, $mail->subject);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_opening_invoices_does_not_use_up_the_pay_limit(): void
    {
        $invoice = $this->invoice(['status' => 'open', 'paid_at' => null, 'paid_gateway' => null, 'reference' => null]);
        $this->actingAs($this->owner);
        foreach (range(1, 12) as $_) {
            $this->get("/api/v1/gateway-invoices/{$invoice->id}/html")->assertOk();
        }

        $this->assertNotSame(429, $this->postJson("/api/v1/gateway-invoices/{$invoice->id}/pay", ['gateway' => 'eps'])->status());
    }

    private function assertPdfAttached(MailMessage $mail, GatewayInvoice $invoice): void
    {
        $this->assertCount(1, $mail->rawAttachments);
        $a = $mail->rawAttachments[0];
        $this->assertSame("{$invoice->number}.pdf", $a['name']);
        $this->assertSame('application/pdf', $a['options']['mime']);
        $this->assertStringStartsWith('%PDF', $a['data']);
    }
}
