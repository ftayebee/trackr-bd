# Customer invoices: design

## Why
Customers pay in taka through EPS, which creates `GatewayInvoice` rows (production has 3 paid). Customers can't open or download those invoices. The only download link is for Paddle transactions, and Paddle is off (0 transactions). The "invoice issued" and "payment received" emails show a summary but carry no invoice.

## Goals
1. **View:** each invoice row on the customer Billing page (`AppGatewayInvoices`) gets **View**. It opens a Trackr-styled invoice page in the app (`/app/billing/invoices/{id}`) showing:
   - Trackr logo.
   - Seller details: company name, address and email from platform settings, where set.
   - Billed to: workspace name and billing email.
   - Invoice number (TRK-000123) and issue date.
   - The line: plan, period and container.
   - Amount and currency.
   - Status: **Paid** (date, method such as "EPS", reference) or **Due** (due date, with the existing Pay button).
2. **Download PDF:** the invoice page has **Download PDF**, which gives the same invoice as a PDF named `TRK-000123.pdf`. Who can access it is the same as for the Billing page: the owner and billing members.
3. **Email:** `InvoiceIssued` and `PaymentReceived` attach that PDF. Their wording and the Trackr email style stay as they are.
4. **Admin:** the admin's gateway invoice lists (the customer's Invoices tab, and Billing → Invoices) can open and download any invoice's PDF.
5. Void invoices are never shown to customers. The list already works this way.

## Non-goals
- Paddle invoices: they keep Paddle's own PDF link.
- Bangla script in PDFs.
- Editing issued invoices.
- Manual plan assignment (dropped by the user on 2026-12-18).

## Anti-goals
- An invoice that differs between the web page, the PDF and the email.
- A customer seeing another workspace's invoice.

## Approaches
- **PDF: chosen.** A server-side PHP PDF library (dompdf, via barryvdh/laravel-dompdf). There's nothing new to run on the VPS, and table layouts render fine.
- Rejected: headless Chrome or Gotenberg. The rendering would be exact, but it's a large new service to run.
- Rejected: a print-only HTML page. It can't be attached to emails.

## Left to the builder (my calls)
- The web invoice page and the PDF render from one Blade view, so they can't differ. The web page shows that HTML.
- The PDF is generated when it's sent or downloaded, not stored.
