# Admin customer actions — design

## Why
Admins manage a customer from the Customers page, but the account actions (password reset, disable sign-in, 2FA reset) live only on the separate Users page. Resend verification, mark verified, and deleting a customer so their email can register again are missing. On 2026-12-17 an account had to be removed from the database by hand.

## Goals
- Customer detail page, Overview tab: an **Account** card for the owner.
  - Shows name, email, Verified/Not verified, the plan picked at sign-up but not yet paid (intended_plan), and last sign-in.
  - Edits name and email (existing `PATCH /admin/users/{id}`; an email change follows EmailChange).
  - Actions: Resend verification email (unverified only), Mark email as verified, Send password reset email, Disable/Enable sign-in (with a reason), Reset 2FA.
- **Delete customer** confirmation has a ticked-by-default box: "Also remove the owner's login so this email can register again". It is shown only when the owner has no other workspace, isn't an admin, and isn't the acting admin.
- Customers list: an "Unverified" tag beside the owner's email. A ⋯ menu per row with Resend verification, Send password reset, Open, and Delete (Delete opens the detail page's delete dialog).
- Every action lands in the customer's Activity tab (AdminAudit, via=admin).
- Email actions are throttled to 6 per minute.

## Non-goals
- Signing in as the customer (impersonation).

## Approaches for "remove the owner's login"
1. Hard-delete the user. This needs the workspace force-deleted first (`workspaces.owner_id` is a non-null FK), and that cascades away its invoices, subscriptions and audit log. Rejected: it loses billing records.
2. **Anonymise the user (chosen).**
   - Email becomes `deleted-{id}@deleted.invalid`, name becomes "Deleted user".
   - Password becomes random; 2FA, tokens, sessions and pending password resets are cleared.
   - disabled_at is set, with the reason "Account removed by an admin". intended_plan is cleared.
   - The workspace stays soft-deleted, as today, so its billing history survives. The email is free to register again.
   - Removed accounts are hidden from the Users list.
3. Transfer ownership to a placeholder user. Rejected: it adds a fake user for no gain over 2.

## Rules
- Resend verification always sends, even while a plan sign-up's email is being held for payment (the admin asked for it). If the email is already verified, the request is refused (422).
- Mark verified sets email_verified_at and fires Laravel's `Verified` event. The normal welcome email goes out.
- Removing the login is refused (422) if the owner has another workspace, is an admin, or is the acting admin.
