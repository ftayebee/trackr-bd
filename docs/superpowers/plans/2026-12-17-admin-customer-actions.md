# Admin Customer Actions Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Admins manage a customer's owner account from the Customers pages: they can resend verification, mark verified, send a password reset, disable or enable sign-in, reset 2FA, edit the owner, and delete the customer together with the owner's login.

**Architecture:**
- Account actions stay on `UserAdminController`, with two new endpoints added.
- The customer delete gains a `remove_owner` flag that anonymises the owner through a new `App\Support\AccountRemoval`.
- `AdminCustomerResource`'s owner block carries the account state the UI needs.
- In Nuxt, the customer detail page gets an Account card, and the customer list gets an Unverified tag and a row menu.

**Tech Stack:** Laravel 12, PHPUnit, Nuxt 4, Vitest.

**Spec:** docs/superpowers/specs/2026-12-17-admin-customer-actions-design.md

## Global Constraints
- Email action routes use `throttle:6,1`.
- Every action records AdminAudit. The action names are `user.verification_sent`, `user.email_verified` and `user.removed`.
- The anonymised email is `deleted-{id}@deleted.invalid` and the anonymised name is "Deleted user".
- disabled_reason is "Account removed by an admin".
- Removed accounts are hidden from the `/admin/users` list.

## Review Focus
- A plan sign-up whose email is on hold: the admin's resend must still send. Tested in Task 1.
- An owner who is also an admin, owns another workspace, or is the acting admin: `remove_owner` must be refused with 422, and nothing deleted. Tested in Task 2.
- The removed email re-registering: the sign-up must succeed. Tested in Task 2.
- Resend for an already-verified email: 422, and nothing sent. Tested in Task 1.
- `remove_owner` omitted: behaviour unchanged, so the user is kept. Tested in Task 2.

---

### Task 1: Verification actions and owner state (API)

**Files:**
- Modify: `api/app/Http/Controllers/Admin/UserAdminController.php`, `api/routes/admin.php`, `api/app/Http/Resources/Admin/AdminCustomerResource.php`
- Test: `api/tests/Feature/Admin/CustomerAccountActionsTest.php`

**Interfaces:**
- Produces:
  - `POST /admin/users/{user}/verification-email` → `{message}`
  - `POST /admin/users/{user}/verify` → AdminUserResource
  - The customer `owner` block adds `email_verified: bool`, `intended_plan: ?array`, `last_login_at`, `disabled: bool`, `two_factor_enabled: bool` and `removable: bool`.
  - `removable` means: not an admin, owns or belongs to no other workspace, and isn't the requesting user.

- [ ] Tests:
  - `test_resend_verification_sends_even_while_held_for_payment`: the user has intended_plan and is unverified; POST; asserts `Notification::assertSentTo($u, VerifyEmailNotification::class)` and an audit `user.verification_sent`.
  - `test_resend_verification_refused_when_verified`: 422, nothing sent.
  - `test_mark_verified_sets_timestamp_and_fires_verified`: `Event::fake([Verified::class])`; asserts email_verified_at is not null, the event was dispatched, and audit `user.email_verified`.
  - `test_customer_owner_block_carries_account_state`: asserts `owner.email_verified` false and `owner.removable` true for a solo owner.
- [ ] Run and watch the tests fail. Implement: `resendVerification(User)` calls `$user->notify(new VerifyEmailNotification)` directly, because the model's `sendEmailVerificationNotification` holds the email for plan sign-ups. `verify(User)` calls `markEmailAsVerified()` then `event(new Verified($user))`. Add the routes; the resend route also gets the throttle, and so does the existing password-reset route.
- [ ] Run the test file and confirm it passes. Commit.

### Task 2: Delete customer with the owner's login removed (API)

**Files:**
- Create: `api/app/Support/AccountRemoval.php`
- Modify: `api/app/Http/Controllers/Admin/CustomerAdminController.php` (`destroy`), `api/app/Http/Controllers/Admin/UserAdminController.php` (`index` hides removed accounts)
- Test: `api/tests/Feature/Admin/CustomerAccountActionsTest.php`

**Interfaces:**
- Produces:
  - `AccountRemoval::removable(User $owner, Workspace $except, User $actor): bool`
  - `AccountRemoval::remove(User $user): void`
  - `DELETE /admin/customers/{ws}` accepts `remove_owner: bool`.

- [ ] Tests:
  - `test_delete_with_remove_owner_frees_the_email`: after the delete, the user's email is `deleted-{id}@deleted.invalid` and disabled_at is set. Then `POST /register` with the old email returns 2xx (or Fortify's redirect).
  - `test_remove_owner_refused_when_owner_has_another_workspace`: 422, and the workspace still exists.
  - `test_remove_owner_refused_for_admin_owner`: 422.
  - `test_delete_without_remove_owner_keeps_the_login`: the email is unchanged.
  - `test_removed_accounts_hidden_from_users_list`.
- [ ] Run and watch the tests fail. Implement: in `destroy`, validate `remove_owner`. Check `removable` before deleting anything, and return 422 with the message "This owner can't be removed: they have another workspace or are an admin." Run the existing delete, then `AccountRemoval::remove($owner)` and audit `user.removed`. `remove` sets the anonymised email and name, a random password, no 2FA, disabled_at now with the fixed reason, and intended_plan null. It also deletes tokens, sessions and password_reset_tokens rows.
- [ ] Run the test file plus `CustomersAdminTest` and `UsersAdminTest`; all pass. Commit.

### Task 3: Admin UI

**Files:**
- Modify: `web/app/utils/admin-types.ts` (AdminCustomer.owner fields), `web/app/pages/admin/customers/[id].vue`, `web/app/pages/admin/customers/index.vue`
- Create: `web/app/components/admin/AdminAccountCard.vue` (props `customer: AdminCustomer`; emits `changed`)

- [ ] Account card on the Overview tab:
  - Shows the badges (Verified / Not verified, Sign-in disabled, Plan picked: X, unpaid) and last sign-in.
  - Edit form for name and email, saved with `PATCH /admin/users/{id}`.
  - Buttons: Resend verification (only while unverified), Mark verified (with a confirm), Send password reset, Disable sign-in (opens AdminReasonModal with a reason) / Enable sign-in, Reset 2FA (only when it's on, with a confirm).
  - After every action, emit `changed` so the page reloads.
- [ ] Delete modal: add a checkbox in the modal's slot, ticked by default and shown only when `owner.removable`. The DELETE request sends `{ remove_owner }`.
- [ ] List page:
  - "Unverified" tag beside the owner email when `owner.email_verified === false`.
  - A last `actions` column with a ⋯ menu: Resend verification (when unverified), Send password reset, Open, Delete. Delete navigates to `/admin/customers/{id}?delete=1`, and the detail page opens the delete modal when `?delete=1` is present.
  - The row menu uses `@click.stop` so the row link doesn't fire.
- [ ] Verify each `.vue` file compiles: `curl -s -o /dev/null -w "%{http_code}" http://localhost:3710/_nuxt/pages/admin/customers/index.vue` → 200, and the same for `[id].vue`. Run `npx vitest run`: all pass. Commit.

### Task 4: Browser check, then deploy
- [ ] On local, as admin, check every button against an unverified test customer: the toasts appear, the log mailer shows the emails, the Activity tab shows the entries, and delete with the box ticked lets the email register again.
- [ ] Full API suite green. Fast-forward main, push main and deploy-vps, rebuild the api and web images, and check `/api/v1/platform` returns 200.
