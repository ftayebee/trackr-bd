# Customer Invoices Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Customers view and download a Trackr-styled invoice for every taka/Stripe (gateway) invoice. The invoice emails attach the same PDF, and admins can open any invoice.

**Architecture:**
- One Blade view, `invoices.document`, renders an invoice. `App\Support\InvoiceDocument` turns it into HTML (for the in-app page, shown in an iframe) or a PDF (dompdf), so the page, the PDF and the email attachment can't differ.
- Customer endpoints use the `manageBilling` policy; admin endpoints sit behind the admin middleware.

**Tech Stack:** Laravel 12, barryvdh/laravel-dompdf, PHPUnit, Nuxt 4.

**Spec:** docs/superpowers/specs/2026-12-18-customer-invoices-design.md

## Global Constraints
- PDF filename: `{number}.pdf`, e.g. `TRK-000123.pdf`.
- Amounts use `Money::format`, which gives "BDT 999.00", so the PDF font never needs the ৳ glyph.
- The logo is embedded from a file in the API (base64), never fetched over the network. dompdf keeps `isRemoteEnabled` off.
- Customers never get void invoices (404); admins can open them.
- Seller details come from Settings: `company.legal_name` (fallback "Trackr"), `company.address`, `company.support_email`, `company.tax_id`.

## Review Focus
- A member without billing rights, or a user from another workspace, opening `/gateway-invoices/{id}/pdf` must get 403. Tested in Task 1.
- A void invoice must be 404 for customers. Tested in Task 1.
- An invoice with no container (container deleted) or no period_end must still render. Tested in Task 1.
- An open invoice must show "Due" and its due date; a paid one must show "Paid", the date, the method and the reference. Tested in Task 1.
- An email to a billing contact with an invoice must still send if the PDF fails? No: the PDF is part of the email, so a failure is retried like any other send failure (RetriesMail). No extra handling.

---

### Task 1: Invoice document and customer endpoints (API)

**Files:**
- Create: `api/app/Support/InvoiceDocument.php`, `api/resources/views/invoices/document.blade.php`, `api/resources/invoices/logo.png` (copy of `web/public/email/logo.png`)
- Modify: `api/composer.json` (barryvdh/laravel-dompdf), `api/app/Http/Controllers/Api/InvoiceController.php`, `api/routes/api.php`
- Test: `api/tests/Feature/Payments/InvoiceDocumentTest.php`

**Interfaces:**
- Produces:
  - `InvoiceDocument::html(GatewayInvoice $i): string`
  - `InvoiceDocument::pdf(GatewayInvoice $i): string` (bytes)
  - `InvoiceDocument::filename(GatewayInvoice $i): string`
  - `GET /api/v1/gateway-invoices/{invoice}/html` returns text/html.
  - `GET /api/v1/gateway-invoices/{invoice}/pdf` returns application/pdf, served as an attachment.
  - Both routes have `whereNumber` and `throttle:30,1`.

- [ ] Tests:
  - `test_owner_downloads_the_pdf`: 200, `Content-Type` application/pdf, the body starts with `%PDF`, and `Content-Disposition` contains `TRK-`.
  - `test_html_shows_the_invoice`: a paid EPS invoice. The HTML contains the number, `BDT`, the workspace name, the billing email, "Paid", "EPS" and the reference.
  - `test_open_invoice_shows_due_date`: contains "Due" and the due date in `toFormattedDateString()` format.
  - `test_other_workspace_gets_403` and `test_member_without_billing_gets_403`.
  - `test_void_invoice_is_404_for_customers`.
  - `test_renders_without_container_or_period_end`.
- [ ] Run them and watch them fail. Install dompdf, then implement. The view is table-based with inline CSS, the Trackr teal accent and the embedded logo. Run the tests: they pass. Pint passes. Commit.

### Task 2: Emails attach the PDF

**Files:**
- Modify: `api/app/Notifications/InvoiceIssued.php`, `api/app/Notifications/PaymentReceived.php`
- Test: `api/tests/Feature/Payments/InvoiceDocumentTest.php`

- [ ] Tests: `test_invoice_issued_email_attaches_pdf` and `test_payment_received_email_attaches_pdf`. Call `->toMail($user)`, then assert `rawAttachments` has one entry named `{number}.pdf` with mime application/pdf and data starting with `%PDF`.
- [ ] Watch them fail. In both `toMail`, add `->attachData(InvoiceDocument::pdf($invoice), InvoiceDocument::filename($invoice), ['mime' => 'application/pdf'])`. They pass. Commit.

### Task 3: Admin endpoints

**Files:**
- Modify: `api/app/Http/Controllers/Admin/GatewayBillingAdminController.php`, `api/routes/admin.php`
- Test: `api/tests/Feature/Payments/InvoiceDocumentTest.php`

**Interfaces:**
- `GET /api/v1/admin/gateway-invoices/{invoice}/html` and `/pdf` (void allowed).
- `GET /api/v1/admin/gateway-invoices?workspace={uuid}` filters by workspace.

- [ ] Tests:
  - `test_admin_downloads_any_invoice_pdf_including_void`
  - `test_admin_invoice_list_filters_by_workspace`
- [ ] Watch them fail, implement, watch them pass. Run the full API suite: green. Commit.

### Task 4: Web

**Files:**
- Create: `web/app/pages/app/billing/invoices/[id].vue`, `web/app/components/admin/AdminGatewayInvoiceList.vue`
- Modify:
  - `web/app/components/app/AppGatewayInvoices.vue`: a **View** link per row.
  - `web/app/pages/admin/payment-gateways.vue`: a **PDF** link per invoice row.
  - `web/app/pages/admin/customers/[id].vue`: the Invoices tab also lists gateway invoices, through the new component.

- [ ] Invoice page:
  - Back link "← Billing".
  - An `<iframe :srcdoc>` filled from the html endpoint, at full width, with its height fitted to the content.
  - **Download PDF** as a plain `<a href="/api/v1/gateway-invoices/{id}/pdf">`.
  - When status is open, a **Pay invoice** link to `/app/billing?invoice={id}`; the existing flow opens the pay dialog.
  - 403 or 404 shows "This invoice isn't available."
- [ ] Admin: the PDF links open `/api/v1/admin/gateway-invoices/{id}/pdf` in a new tab.
- [ ] `npx vitest run`: all pass. Commit.

### Task 5: Browser check, then deploy after the user's OK
- [ ] Local:
  - Seed a paid and an open invoice for a test workspace.
  - Customer: view the invoice page, download the PDF, open it and check it looks right.
  - Admin: the customer's Invoices tab and Billing → Invoices.
  - Mail preview of both emails shows the attachment.
- [ ] Full suites green. Fast-forward main, push main and deploy-vps, rebuild the api and web images. Check the live site and that an existing EPS invoice's PDF downloads for its owner.
