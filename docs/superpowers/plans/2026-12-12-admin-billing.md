# Admin panel, plans, Paddle billing, notifications and settings: implementation plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace Filament with a Nuxt admin area on the Laravel API, and add:
- plan and price management synced to Paddle;
- per-container Paddle subscriptions and invoicing;
- request metering with limits;
- platform notification channels and platform settings.

**Architecture:**
- **Admin API:** admin endpoints live under `/api/v1/admin/*`, behind an `admin` middleware (platform admin plus confirmed 2FA).
- **Billing:** Laravel Cashier (Paddle) 2.8 with a `BillingAccount` billable keyed by billing email. Each paid container is one Cashier subscription, of type `container:<uuid>`. A small `PaddleClient` covers what Cashier lacks.
- **Metering:** the gateway counts requests into Redis; the API rolls them up and evaluates limits.
- **Nuxt:** admin pages live in `web/app/pages/admin/**` with an `admin` layout.

**Tech Stack:** Laravel 13 / PHP 8.5, laravel/cashier-paddle ^2.8, MariaDB, Redis; Nuxt 4 + Tailwind v4; Go 1.27 gateway.

**Spec:** `docs/superpowers/specs/2026-12-12-admin-billing-design.md`

## Global Constraints

**Admin access and audit**
- Admin endpoints: `auth:sanctum` + `admin` middleware.
  - 403 `{"error":"not_admin"}` when not a platform admin.
  - 403 `{"error":"two_factor_required"}` when 2FA is not confirmed.
  - Throttle `120,1`.
- Every admin mutation calls `AuditLog::record(...)` with `properties.via = "admin"` (use `AdminAudit::record()` from Task 1).

**API conventions**
- Admin lists: 25 per page, using Laravel's default paginated resource JSON (`data`, `links`, `meta`). The `q` param searches; filters are named query params.
- Responses never contain secrets: Paddle keys, webhook secret, SMTP password, Slack URL, webhook signing secret. A secret field is returned as `{"set": bool, "hint": "…last 4"}`.
- No raw status editing in admin: only named actions change `containers.status`, `domains.status`, `workspaces.suspended_at` or subscriptions.

**Money**
- Prices are USD integer cents. The Paddle `unit_price.amount` is that integer as a string, with `currency_code` `"USD"`.
- Paddle API base: `https://sandbox-api.paddle.com` when `PADDLE_SANDBOX=true`, else `https://api.paddle.com`. Bearer `PADDLE_API_KEY`.
- Cashier env: `PADDLE_CLIENT_SIDE_TOKEN`, `PADDLE_API_KEY`, `PADDLE_WEBHOOK_SECRET`, `PADDLE_SANDBOX`. The Cashier webhook path is `/paddle/webhook`.
- Checkout and invoice `custom_data` always contains `workspace_id`, `container_id`, `plan_id` and `subscription_type` (`"container:<container uuid>"`). Cashier reads `subscription_type` as the subscription's `type`.

**Limits**
- `limit_state` values are exactly `ok`, `warn_80`, `warn_100`, `grace` and `blocked`.
- The gateway blocks only `blocked` (it already does, `handler.go:88`).
- Default thresholds: warn 80, warn 100, block 110, grace 3 days. Domain grace is 14 days, with a reminder 3 days before the end.

**Commands**
- PHP: `cd api && C:/xampp/php/php.exe artisan test` (single file: `--filter=ClassName`). Run Pint `--dirty` before each commit.
- Web: `cd web && npx vue-tsc --noEmit`.
- Go: `cd gateway && "C:/Program Files/Go/bin/go.exe" test ./...`.
- Commit messages end with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Webhook replay or out-of-order delivery** (same `event_id` twice; `subscription.updated` older than the last applied). The second is a no-op, and the container plan is never moved backwards. Pinned in Task 8 (`test_replayed_event_is_ignored`, `test_older_event_does_not_override_newer`).
2. **A subscription webhook for a container in another workspace, or a deleted container** (`custom_data` tampered with or stale). It is ignored and logged, never applied across workspaces. Pinned in Task 8 (`test_custom_data_for_foreign_container_is_ignored`).
3. **The last platform admin removes their own admin flag, or an admin disables themselves.** Refused with 422. Pinned in Task 2 (`test_cannot_remove_last_admin`, `test_admin_cannot_disable_self`).
4. **A plan's price is changed while customers are subscribed.** Existing subscriptions keep their `price_id`; new checkouts get the new one; the old Paddle price is archived. Pinned in Task 7 (`test_price_change_creates_new_price_and_archives_old`).
5. **Usage keeps arriving after a container is blocked, then the window resets or the customer upgrades.** The container is unblocked immediately on upgrade, and at the window reset. Pinned in Task 12 (`test_upgrade_unblocks_immediately`, `test_new_window_unblocks`).

---

### Task 1: Admin access foundation (API + Nuxt shell) and Filament removal commit

**Files:**
- Commit first: the already-made Filament removal (working tree changes in `api/` and `web/app/layouts/dashboard.vue`, `README.md`) as `Remove Filament admin`.
- Create:
  - `api/app/Http/Middleware/EnsurePlatformAdmin.php`
  - `api/app/Support/AdminAudit.php`
  - `api/database/migrations/2026_12_12_200000_add_admin_columns.php`
  - `api/routes/admin.php`
  - `api/tests/Feature/Admin/AdminAccessTest.php`
- Modify:
  - `api/bootstrap/app.php` (alias `admin`; load `routes/admin.php` under `api/v1/admin` with `auth:sanctum`, `admin`, `throttle:120,1`)
  - `api/app/Actions/Fortify/*` or a login listener (set `last_login_at`; refuse sign-in when `disabled_at` is set)
  - `api/app/Http/Resources/UserResource.php`
- Web:
  - Create `web/app/layouts/admin.vue`, `web/app/middleware/admin.ts` and `web/app/pages/admin/index.vue` (placeholder "Overview", filled in Task 14).
  - Create `web/app/components/admin/AdminTable.vue`, `AdminPageHeader.vue`, `AdminReasonModal.vue` and `web/app/composables/useAdminList.ts`.
  - Modify `web/app/layouts/dashboard.vue` (an "Admin" link to `/admin` for `auth.user.is_admin`).

**Interfaces:**
- Produces:
  - `AdminAudit::record(string $action, ?Model $subject, ?Workspace $workspace, array $props = []): AuditLog`, which adds `via=admin`.
  - `users.disabled_at` (timestamp, nullable), `users.disabled_reason` (string, nullable), `users.last_login_at` (timestamp, nullable).
  - `GET /api/v1/admin/ping` → `{"ok":true}`, used by the Nuxt admin middleware.
- Web:
  - `useAdminList<T>(path: string)` returns `{ rows, meta, query, loading, reload, setPage, setQuery }`. It syncs `page` and `q` plus filters with the route query.
  - `AdminTable` props: `columns: {key,label,class?}[]`, `rows`, `meta`, `loading`; emits `page`; provides slot `cell-<key>`.
  - `AdminReasonModal` props: `title`, `confirmLabel`, `requireReason: boolean`; emits `confirm(reason)`.

- [ ] **Step 1: Commit the Filament removal** on a new branch `admin-billing` (`git switch -c admin-billing`, then commit the existing working-tree changes).
- [ ] **Step 2: Write the failing tests** in `AdminAccessTest`:
  - `test_guest_gets_401`
  - `test_non_admin_gets_403_not_admin` (`assertJsonPath('error','not_admin')`)
  - `test_admin_without_2fa_gets_403_two_factor_required`
  - `test_admin_with_2fa_gets_ok`
  - `test_disabled_user_cannot_sign_in`: POST `/auth/login` returns 422 with the message `This account is disabled.`
  - `test_login_sets_last_login_at`
  - `test_admin_audit_marks_via_admin`
  - Helper in `tests/TestCase.php`: `platformAdmin(): User`, an admin with `two_factor_secret` and `two_factor_confirmed_at` set.
- [ ] **Step 3: Run** `--filter=AdminAccessTest`. Expected: FAIL (route/middleware missing).
- [ ] **Step 4: Implement** the middleware, migration, route file, Fortify `authenticateUsing` check for `disabled_at`, and a `Login` event listener for `last_login_at`.
- [ ] **Step 5: Run** the full PHP suite. Expected: PASS.
- [ ] **Step 6: Build the Nuxt shell.**
  - The admin layout has a sidebar with: Overview, Customers, Users, Containers, Domains, Subscriptions, Invoices, Plans, Notifications, Settings, Audit log.
  - The middleware calls `/api/v1/admin/ping`:
    - on 403 `two_factor_required`, go to `/app/settings?setup2fa=1`;
    - on other 403s, go to `/app`.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 7: Commit** `admin: access middleware, audit helper, Nuxt admin shell`.

### Task 2: Users admin

**Files:**
- Create:
  - `api/app/Http/Controllers/Admin/UserAdminController.php`
  - `api/app/Http/Resources/Admin/AdminUserResource.php`
  - `api/tests/Feature/Admin/UsersAdminTest.php`
  - `web/app/pages/admin/users/index.vue`, `web/app/pages/admin/users/[id].vue`
- Modify: `api/routes/admin.php`

**Interfaces:**
- Routes:
  - `GET users?q=&admin=1&disabled=1`
  - `GET users/{user}`
  - `PATCH users/{user}` (`name`, `email`)
  - `POST users/{user}/admin` (`{"is_admin": bool}`)
  - `POST users/{user}/reset-2fa`
  - `POST users/{user}/disable` (`{"reason": string}` required, max 255)
  - `POST users/{user}/enable`
  - `POST users/{user}/password-reset`
- Audit actions:
  - `user.updated`
  - `user.admin_granted`, `user.admin_revoked`
  - `user.2fa_reset`
  - `user.disabled`, `user.enabled`
  - `user.password_reset_sent`

- [ ] **Step 1: Write the failing tests**:
  - `test_list_searches_name_and_email`
  - `test_update_name_and_email_validates_unique_email`
  - `test_grant_and_revoke_admin_audited`
  - `test_cannot_remove_last_admin` (422, `errors.is_admin`)
  - `test_reset_2fa_clears_secret_and_recovery_codes`
  - `test_disable_revokes_tokens_and_sessions`: personal access tokens count is 0, and the `sessions` rows for the user are deleted.
  - `test_admin_cannot_disable_self` (422)
  - `test_enable_clears_disabled_at`
  - `test_password_reset_sends_notification` (`Notification::fake`, `ResetPassword`)
- [ ] **Step 2: Run** `--filter=UsersAdminTest`. Expected: FAIL.
- [ ] **Step 3: Implement** the controller and resource. The resource includes: workspaces (id, name, role), `is_admin`, `two_factor_enabled`, `disabled_at`, `disabled_reason`, `last_login_at`, `created_at`.
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pages.**
  - List: search box, filters (admins, disabled), columns name/email/workspaces/2FA/last sign-in.
  - Detail: edit form plus action buttons. Disable uses `AdminReasonModal` with `requireReason`.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `admin: users`.

### Task 3: Customers (workspaces) admin and suspension

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200100_add_suspension_columns.php`: `workspaces.suspended_at`, `workspaces.suspended_reason`, `containers.status_before_suspend` (string(24), nullable).
  - `api/app/Services/Admin/WorkspaceSuspension.php`
  - `api/app/Events/WorkspaceSuspended.php`, `api/app/Events/WorkspaceUnsuspended.php`
  - `api/app/Http/Middleware/EnsureWorkspaceNotSuspended.php`
  - `api/app/Http/Controllers/Admin/CustomerAdminController.php`
  - `api/app/Http/Resources/Admin/AdminCustomerResource.php`
  - `api/tests/Feature/Admin/CustomersAdminTest.php`
  - `web/app/pages/admin/customers/index.vue`, `web/app/pages/admin/customers/[id].vue`
- Modify:
  - `api/routes/api.php`: apply `EnsureWorkspaceNotSuspended` to container and domain mutations (POST, PATCH, PUT, DELETE on containers, domains, config and api-key) and to workspace member and invitation mutations. **Not** to billing routes (Task 9).
  - `api/app/Http/Resources/WorkspaceResource.php`: add `suspended`, `suspended_reason`.
  - `web/app/layouts/dashboard.vue`: show a suspension banner.

**Interfaces:**
- Produces:
  - `WorkspaceSuspension::suspend(Workspace $w, string $reason, User $by): void`
    - stores each container's current status in `status_before_suspend`;
    - sets each container to `disabled` with `status_reason` = reason;
    - sets `suspended_at` and `suspended_reason`;
    - dispatches `WorkspaceSuspended`.
  - `WorkspaceSuspension::unsuspend(Workspace $w, User $by): void`
    - restores each container's status from `status_before_suspend` (the observer redeploys);
    - clears the suspension columns;
    - dispatches `WorkspaceUnsuspended`.
- Routes:
  - `GET customers?q=&suspended=1`. `q` matches workspace name, owner email, container `public_id`, domain host.
  - `GET customers/{workspace}`: members, containers with plan, status and usage (`period_requests`, filled in Task 12; 0 until then), domains, `billing` (filled in Task 8; `null` until then).
  - `PATCH customers/{workspace}`: `name`, `owner_id` (must be a member; the old owner becomes `admin` and the new owner `owner`), `billing_country` (ISO-2).
  - `POST customers/{workspace}/suspend` (`reason` required)
  - `POST customers/{workspace}/unsuspend`
  - `DELETE customers/{workspace}`: 422 when there is an active Cashier subscription (wired in Task 8; until then always allowed); soft deletes.
  - `GET customers/{workspace}/activity` (paginated audit logs).
- Error: 403 `{"error":"workspace_suspended","message":"This workspace is suspended: <reason>"}`.

- [ ] **Step 1: Write the failing tests**:
  - `test_list_search_matches_owner_email_container_and_domain`
  - `test_change_owner_swaps_roles`
  - `test_change_owner_to_non_member_422`
  - `test_suspend_disables_containers_and_records_previous_status`: one running and one paused container. After suspending, both are `disabled`, and `status_before_suspend` is `running` and `paused`.
  - `test_unsuspend_restores_previous_status`
  - `test_suspended_workspace_member_mutations_get_403`
  - `test_suspended_workspace_reads_still_work`
  - `test_suspend_dispatches_event` (`Event::fake([WorkspaceSuspended::class])`)
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pages.**
  - List: name, owner, containers by status, flags.
  - Detail tabs: Overview, Members, Containers, Domains, Subscriptions (placeholder until Task 9), Invoices (placeholder until Task 10), Activity.
  - Suspend uses `AdminReasonModal`. Add the dashboard banner.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `admin: customers and suspension`.

### Task 4: Containers and domains admin, comps

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200200_add_comp_columns.php`: `containers.comped_plan_id` (nullable FK plans), `containers.comped_until` (timestamp, nullable).
  - `api/app/Http/Controllers/Admin/ContainerAdminController.php`, `api/app/Http/Controllers/Admin/DomainAdminController.php`
  - `api/app/Console/Commands/ExpireComps.php` (`billing:expire-comps`, hourly)
  - `api/tests/Feature/Admin/ContainersAdminTest.php`
  - `web/app/pages/admin/containers/index.vue`, `web/app/pages/admin/containers/[id].vue`, `web/app/pages/admin/domains/index.vue`
- Modify: `api/routes/console.php`

**Interfaces:**
- Container routes:
  - `GET containers?q=&status=&region=&plan=`
  - `GET containers/{container}`
  - `POST containers/{container}/pause`: only from `running` or `error`.
  - `POST containers/{container}/resume`: only from `paused` or `disabled`; returns to `provisioning` if config is set, else `awaiting_config`.
  - `POST containers/{container}/disable` (`reason` required; becomes the customer-visible `status_reason`)
  - `DELETE containers/{container}`
  - `POST containers/{container}/comp`: `{"plan": code, "until": date|null}`. Returns 422 when the container has an active subscription, with the message `Cancel its subscription first.`
  - `DELETE containers/{container}/comp`
- Domain routes:
  - `GET domains?q=&status=&failing=1` (failing = `dns_mismatch`, `proxied_detected`, `caa_blocked`, `acme_failed`, `expired_unverified`)
  - `POST domains/{domain}/check`: calls `DomainVerifier::restartChecks` then `verify`, like the customer "Check now".
- Wrong-state actions: 409 `{"error":"invalid_transition"}`.
- `billing:expire-comps`: for containers with `comped_until < now()`, set `plan_id` = Free, clear the comp, and audit `container.comp_expired`.
- Audit actions: `container.paused`, `container.resumed`, `container.disabled`, `container.deleted`, `container.comped`, `container.comp_removed`, `domain.checked`.

- [ ] **Step 1: Write the failing tests**:
  - `test_pause_from_running_stops_and_audits` (`Queue::fake`; `DeprovisionContainerJob` pushed)
  - `test_pause_from_awaiting_config_is_409`
  - `test_resume_from_disabled_with_config_goes_provisioning`
  - `test_disable_requires_reason_and_sets_status_reason`
  - `test_comp_sets_plan_and_until`
  - `test_comp_expiry_returns_to_free`
  - `test_domain_check_runs_verifier`
  - `test_filters_by_status_region_plan`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pages.**
  - Containers list and detail with action buttons. Show only the actions valid for the current status.
  - Domains list with "Check DNS now".
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `admin: containers, domains, comps`.

### Task 5: Platform settings

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200300_create_settings_table.php`: `key` string primary, `value` text, `updated_by` nullable FK users, `updated_at`.
  - `api/app/Support/Settings.php`, `api/app/Support/SettingsRegistry.php`
  - `api/app/Http/Controllers/Admin/SettingsAdminController.php`, `api/app/Http/Controllers/Api/PlatformController.php`
  - `api/tests/Feature/Admin/SettingsTest.php`
  - `web/app/pages/admin/settings.vue`
- Modify:
  - `api/app/Actions/Fortify/CreateNewUser.php`: sign-up guard.
  - `api/app/Http/Controllers/Api/ContainerController.php`: default plan and region come from settings.
  - `web/app/layouts/dashboard.vue`: maintenance banner from `/api/v1/platform`.
  - `web/app/pages/register.vue`: shows "Sign-up is closed" when closed.

**Interfaces:**
- `SettingsRegistry::definitions(): array<string, array{type: 'string'|'bool'|'int'|'list', default: mixed, secret?: bool, rules: array}>` with exactly these keys:
  - Company: `company.legal_name` (string, ''), `company.address` (string, ''), `company.tax_id` (string, ''), `company.support_email` (string, '', `email`), `company.logo_url` (string, '', `url`).
  - Sign-up: `signup.open` (bool, true), `signup.allowed_domains` (list, []).
  - Defaults: `defaults.region` (string, 'eu', exists in regions.code), `defaults.plan` (string, 'free', exists in plans.code, not retired).
  - Limits: `limits.warn_percent` (int, 80, 1–100), `limits.warn2_percent` (int, 100, 1–200), `limits.block_percent` (int, 110, 100–500), `limits.grace_days` (int, 3, 0–30).
  - Maintenance: `maintenance.enabled` (bool, false), `maintenance.message` (string, '').
  - Mail: `mail.host`, `mail.port` (int, 587), `mail.username`, `mail.password` (secret), `mail.encryption` ('tls'|'ssl'|''), `mail.from_address` (email), `mail.from_name`.
- `Settings::get(string $key): mixed`: typed, falling back to the default. Cached forever under `settings:all`; cleared on set.
- `Settings::set(array $values, User $by): void`: validates against the registry rules, encrypts secret values with `Crypt`, and audits `settings.updated` with the changed keys only (never values of secrets).
- Admin routes:
  - `GET settings`: grouped values; secrets as `{"set":bool,"hint":string}`.
  - `PATCH settings` (partial).
  - `POST settings/test-email` (`{"to": email}`).
- `GET /api/v1/platform` (public): `{"maintenance":{"enabled","message"},"signup_open":bool,"company":{"name","support_email"}}`.
- When `mail.host` is set, the `AppServiceProvider` boot overrides `config('mail.mailers.smtp')` and `mail.from` from settings.

- [ ] **Step 1: Write the failing tests**:
  - `test_defaults_returned_when_unset`
  - `test_set_validates_types_and_rules`
  - `test_secret_is_encrypted_at_rest_and_never_returned` (raw DB value ≠ plain; response has `set:true` and no password)
  - `test_signup_closed_blocks_registration` (POST `/auth/register` returns 422)
  - `test_allowed_domains_restrict_signup`
  - `test_new_container_uses_default_plan_and_region_settings`
  - `test_platform_endpoint_public_and_shows_maintenance`
  - `test_mail_settings_override_mailer_config`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pages.**
  - Settings page sections: Company, Sign-up, Defaults, Usage limits, Maintenance, Email delivery (with "Send test email"), and Paddle (a read-only placeholder; filled in Task 8).
  - Add the banners.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `admin: platform settings`.

### Task 6: Notification channels and platform events

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200400_create_notification_tables.php`:
    - `notification_channels`: id, type (`email`|`slack`|`webhook`), name, `config` (encrypted JSON text), enabled, timestamps.
    - `notification_routes`: channel_id, event; unique pair.
    - `notification_deliveries`: id, channel_id, event, `payload` json, status (`sent`|`failed`), `response_code` nullable, `error` nullable, attempts, timestamps.
  - `api/app/Support/PlatformEvents.php`, `api/app/Jobs/DeliverPlatformEvent.php`
  - `api/app/Services/Notify/ChannelSender.php` (interface), `EmailSender.php`, `SlackSender.php`, `WebhookSender.php`
  - `api/app/Console/Commands/PruneDeliveries.php` (`notifications:prune`, daily, deletes rows older than 30 days)
  - `api/app/Http/Controllers/Admin/NotificationAdminController.php`
  - `api/tests/Feature/Admin/NotificationChannelsTest.php`
  - `web/app/pages/admin/notifications.vue`

**Interfaces:**
- `PlatformEvents::EVENTS`, a const list exactly:
  - `customer.signed_up`
  - `subscription.created`, `subscription.canceled`, `subscription.past_due`
  - `transaction.completed`, `transaction.payment_failed`
  - `refund.created`
  - `container.error`
  - `domain.acme_failed`, `certificate.expired`
  - `usage.blocked`
  - `paddle.sync_failed`, `webhook.signature_failed`
- `PlatformEvents::fire(string $event, array $payload): void`: queues one `DeliverPlatformEvent` per enabled channel routed to the event, on queue `notify`. Unknown event: `InvalidArgumentException`.
- `DeliverPlatformEvent`: `tries = 4`, `backoff = [10, 60, 300]`. Writes or updates one `notification_deliveries` row per attempt chain.
- `WebhookSender` POSTs JSON `{"event","occurred_at","data"}` with:
  - `X-Trackr-Event`;
  - `X-Trackr-Timestamp` (unix);
  - `X-Trackr-Signature: sha256=` + `hash_hmac('sha256', "{timestamp}.{body}", secret)`.
  - Timeout 10 s. Non-2xx is a failure.
- `SlackSender` POSTs `{"text": "<event>: <one-line summary>"}` to the incoming-webhook URL.
- `EmailSender` mails `PlatformEventMail` to `config.recipients[]`.
- Admin routes:
  - `GET notifications`: channels with secrets masked, routes matrix, event catalogue.
  - `POST notifications/channels`: for `webhook`, the response returns the generated secret **once** as `signing_secret` (`Str::random(40)`).
  - `PATCH notifications/channels/{channel}`, `DELETE notifications/channels/{channel}`.
  - `PUT notifications/routes`: `{"routes": {"<event>": [channel ids]}}`.
  - `POST notifications/channels/{channel}/test`: synchronous send of a `test` sample, returns delivery.
  - `GET notifications/deliveries?channel=&status=`
  - `POST notifications/deliveries/{delivery}/resend`
- Wire `PlatformEvents::fire` into:
  - registration (`customer.signed_up`);
  - `ContainerStatus::Error` transitions (`container.error`, in `ContainerObserver`);
  - `acme_failed` (`domain.acme_failed`, in `WarmUpCertificateJob::fail` and `CheckCertificates` → `certificate.expired`).

- [ ] **Step 1: Write the failing tests**:
  - `test_fire_queues_only_routed_enabled_channels` (`Queue::fake`)
  - `test_unknown_event_throws`
  - `test_webhook_signature_header_matches_hmac` (`Http::fake`; recompute the HMAC from the sent body and timestamp)
  - `test_slack_url_and_webhook_secret_never_returned`
  - `test_webhook_secret_returned_once_on_create`
  - `test_failed_delivery_recorded_with_status_code`
  - `test_test_button_sends_sample`
  - `test_resend_requeues`
  - `test_signup_fires_customer_signed_up`
  - `test_prune_deletes_older_than_30_days`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** Add `notify` to the worker's queue list in the README.
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt page.**
  - Channel list with an add/edit modal per type; the webhook secret is shown once in a copy box.
  - Routes matrix with event rows and channel columns.
  - Deliveries table with a resend button.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `admin: notification channels and platform events`.

### Task 7: Plans and pricing, synced to Paddle

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200500_create_plan_prices.php`:
    - `plan_prices`: id, plan_id, interval (`month`|`year`), amount_cents, paddle_price_id nullable, active, timestamps.
    - `plans`: add `paddle_product_id` nullable, `paddle_sync_error` text nullable, `retired_at` nullable.
    - Copy `price_monthly_cents` and `price_annual_cents` into active `plan_prices` rows, then drop both columns.
  - `api/app/Models/PlanPrice.php`
  - `api/app/Services/Billing/PaddleClient.php`, `api/app/Services/Billing/PlanSync.php`
  - `api/app/Http/Controllers/Admin/PlanAdminController.php`
  - `api/app/Support/PlanFeatures.php`
  - `api/tests/Feature/Admin/PlansAdminTest.php`
  - `web/app/pages/admin/plans/index.vue`, `web/app/pages/admin/plans/[id].vue`
- Modify:
  - `api/database/seeders/CatalogSeeder.php`: writes `plan_prices`; features from `PlanFeatures`.
  - `api/app/Http/Controllers/Api/CatalogController.php`, `api/app/Http/Resources/PlanResource.php`: `prices: {month: {amount_cents, price_id}|null, year: …}`, active only.
  - `web/app/components/landing/Plans.vue` and any web code that reads `price_monthly_cents` or `price_annual_cents`.
  - `web/app/utils/types.ts`.

**Interfaces:**
- `PlanFeatures::ALL`: key → label. Exactly:
  - `custom_loader` 'Custom loader', `geo_headers` 'Geo headers', `logs` 'Request logs', `cookie_keeper` 'Cookie keeper', `bot_detection` 'Bot detection';
  - `alerts_email` 'Email alerts', `alerts_slack` 'Slack alerts', `alerts_webhook` 'Webhook alerts', `multi_domain` 'Multiple domains'.
  - Drop `grace_period` and `soft_block_over_limit` from seeds and existing rows.
- `PaddleClient` methods. Each returns the decoded `data` array and throws `PaddleException` (message from the Paddle error `detail`) on non-2xx:
  - `createProduct(string $name, string $taxCategory = 'saas'): array`
  - `updateProduct(string $id, array $attrs): array`
  - `createPrice(string $productId, int $amountCents, string $interval, string $description): array`, with `billing_cycle {interval, frequency: 1}`
  - `archivePrice(string $id): array` (PATCH `status: archived`)
  - Used in later tasks: `createTransaction(array $body): array`, `invoicePdfUrl(string $transactionId): string`, `createAdjustment(array $body): array`, `getSubscription(string $id): array`, `listSubscriptions(array $query): array`, `listTransactions(array $query): array`.
- `PlanSync::syncPlan(Plan $plan): void`:
  - Ensures the product exists or is renamed.
  - For each active `plan_prices` row with no `paddle_price_id` and `amount_cents > 0`, creates a Paddle price.
  - On a `PaddleException`, stores `paddle_sync_error` and fires `paddle.sync_failed`.
  - On success, clears the error.
- `PlanSync::changePrice(Plan $plan, string $interval, ?int $amountCents): PlanPrice`:
  - Deactivates the current row and archives its Paddle price.
  - Creates a new row and syncs it.
  - `null` removes the interval.
- Admin routes:
  - `GET plans`, `POST plans` (`code` unique `[a-z0-9_]{2,32}`), `GET plans/{plan}`, `PATCH plans/{plan}`.
    - `code` is immutable: sending a different value gives 422.
    - Limits, features (keys within `PlanFeatures::ALL`), name, public and sort are editable.
  - `PUT plans/{plan}/prices/{interval}`: `{"amount_cents": int|null}`.
  - `POST plans/{plan}/retire`, `POST plans/{plan}/unretire`.
  - `DELETE plans/{plan}`: 422 if any container uses it.
  - `POST plans/sync`: syncs all.
- Free plan rule: an `amount_cents` of 0 is stored without a Paddle price and is never offered at checkout.

- [ ] **Step 1: Write the failing tests** (Paddle faked with `Http::fake` against `sandbox-api.paddle.com/*`):
  - `test_create_plan_creates_paddle_product`
  - `test_price_change_creates_new_price_and_archives_old`: the old row is inactive and the PATCH archive was sent; an existing Cashier `subscription_items` row still references the old price id.
  - `test_code_is_immutable`
  - `test_cannot_delete_plan_in_use`
  - `test_retired_plan_hidden_from_catalog_and_default_setting`
  - `test_sync_error_is_stored_and_fires_event`
  - `test_free_plan_never_gets_paddle_price`
  - `test_catalog_exposes_active_prices`
  - `test_limit_change_republishes_routes_for_containers_on_plan` (`InMemoryRouteBus` sees the new `v`)
  - `test_migration_moved_seeded_prices` (Pro month 2000, year 20000)
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** Paddle config lives in `config/services.php` → `paddle.{sandbox, api_key}`, read from the Cashier env vars.
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pages.**
  - Plans list: name, code, price month/year, containers using it, sync status.
  - Plan editor: limits, features checklist, monthly and annual price inputs with the note "Changes apply to new subscriptions", retire, "Sync with Paddle".
  - Update `Plans.vue` and types.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `plans: admin pricing synced to Paddle`.

### Task 8: Billing core (Cashier Paddle, billing accounts, webhooks)

**Files:**
- Install: `php ../.tools/composer.phar require laravel/cashier-paddle:^2.8`. Publish its migrations (`vendor:publish --tag=cashier-migrations`) and keep its table names.
- Create:
  - `api/database/migrations/2026_12_12_200600_create_billing_accounts.php`:
    - `billing_accounts`: id, email unique, name, timestamps.
    - `workspaces.billing_account_id` (nullable FK).
    - `webhook_events`: id, `event_id` unique, `event_type`, `occurred_at`, `processed_at`, timestamps.
    - `subscriptions.last_event_at` (timestamp, nullable).
  - `api/app/Models/BillingAccount.php` (`use Laravel\Paddle\Billable`; `paddleEmail()` returns `email`, `paddleName()` returns `name`)
  - `api/app/Services/Billing/BillingAccounts.php`
  - `api/app/Services/Billing/SubscriptionMapper.php`
  - `api/app/Listeners/Billing/RecordWebhook.php`, `api/app/Listeners/Billing/ApplySubscriptionEvent.php`
  - `api/app/Listeners/Billing/PauseOnSuspend.php` (handles `WorkspaceSuspended` and `WorkspaceUnsuspended`)
  - `api/app/Console/Commands/BillingSync.php` (`billing:sync`)
  - `api/tests/Feature/Billing/WebhookTest.php`
  - `api/tests/Support/PaddleWebhook.php`: helper to sign fixture payloads with the `Paddle-Signature: ts=…;h1=…` HMAC over `"{ts}:{body}"`.
- Modify:
  - `api/app/Providers/AppServiceProvider.php`: `Cashier::useCustomerModel` is not needed. Register listeners. Call `Cashier::ignoreRoutes()` only if needed; keep the default `/paddle/webhook`.
  - `api/bootstrap/app.php`: exclude `paddle/*` from CSRF.
  - Settings admin controller: the Paddle section lists environment, `api_key`/`client_side_token`/`webhook_secret` present (bool), webhook URL `config('app.url').'/paddle/webhook'`, `last_webhook_at`, `last_sync_at`, plus a `POST settings/paddle/sync` button.
  - Customer admin (Task 3): `billing` block and the delete guard.

**Interfaces:**
- `BillingAccounts::forWorkspace(Workspace $w): BillingAccount`:
  - finds or creates the account for `$w->billingEmail()` (the account's own email if set, else the owner's email);
  - links the workspace.
- `BillingAccounts::setBillingEmail(Workspace $w, string $email): BillingAccount`: re-links the workspace to the account for that email.
- `SubscriptionMapper::apply(\Laravel\Paddle\Subscription $sub, array $customData, CarbonInterface $occurredAt): void`:
  1. **Resolve the container.** Load the container by `custom_data.container_id`. It must belong to `custom_data.workspace_id`, and its `subscription_type` must equal `"container:{id}"`. Otherwise log a warning and return.
  2. **Ignore old events.** If `$sub->last_event_at` is later than `$occurredAt`, return.
  3. **Map status:**
     - `active` or `trialing`: set the container's `plan_id` to the plan whose active or historic `plan_prices.paddle_price_id` matches the subscription's first item price.
     - `past_due`: keep the plan; set `containers.billing_state = 'past_due'`; fire `subscription.past_due`.
     - `canceled`, or `paused` not caused by suspension: set the plan to Free; fire `subscription.canceled`.
  4. Set `last_event_at`.
- New column `containers.billing_state` (string(16), nullable: `past_due`|null), in this task's migration.
- `RecordWebhook` listens to `Laravel\Paddle\Events\WebhookReceived`:
  - inserts into `webhook_events` (by `event_id`);
  - on a duplicate, marks the request as already processed so `ApplySubscriptionEvent` skips it (shared in-request flag `app('billing.duplicate_event')`).
- `ApplySubscriptionEvent` listens to Cashier's `SubscriptionCreated`, `SubscriptionUpdated`, `SubscriptionCanceled`, `SubscriptionPaused` and `TransactionCompleted` (fires `transaction.completed`). On a `transaction.payment_failed` payload it fires `transaction.payment_failed` and notifies the workspace Owner and Billing members (`PaymentFailed` notification).
- A failed signature returns Cashier's 403 and fires `webhook.signature_failed`, via a Cashier signature-failure listener or by wrapping its middleware.
- `PauseOnSuspend`:
  - on suspend: `$sub->pause()` (immediately) for each active subscription of the workspace's containers, recording `paused_by_suspension` in `subscriptions` metadata (add a nullable boolean `paused_by_suspension` column);
  - on unsuspend: `resume()` those subscriptions.
  - The mapper must not drop a container to Free for these pauses.
- `billing:sync`: pages through `PaddleClient::listSubscriptions` and `listTransactions` (last 90 days), upserts Cashier rows, and runs `SubscriptionMapper` for each subscription. Idempotent. It updates the `last_sync_at` setting (key `billing.last_sync_at`, non-editable, added to the registry as internal).

- [ ] **Step 1: Write the failing tests**:
  - `test_subscription_created_sets_container_plan`
  - `test_replayed_event_is_ignored` (same `event_id`; the second request changes nothing; `webhook_events` count is 1)
  - `test_older_event_does_not_override_newer`
  - `test_custom_data_for_foreign_container_is_ignored`
  - `test_past_due_keeps_plan_and_fires_event`
  - `test_canceled_drops_to_free`
  - `test_bad_signature_is_403_and_fires_event`
  - `test_billing_accounts_shared_by_email_across_workspaces`
  - `test_suspend_pauses_and_unsuspend_resumes_subscriptions` (Paddle faked; container plan unchanged)
  - `test_delete_customer_with_active_subscription_is_422`
  - `test_billing_sync_upserts_from_paddle`
  - `test_paddle_settings_show_presence_not_values`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Fill the Paddle section in the Nuxt settings page.** Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `billing: Cashier Paddle, billing accounts, webhooks`.

### Task 9: Subscriptions: customer checkout and changes, admin actions

**Files:**
- Create:
  - `api/app/Http/Controllers/Api/BillingController.php`
  - `api/app/Http/Controllers/Admin/SubscriptionAdminController.php`
  - `api/app/Console/Commands/ApplyScheduledPlanChanges.php` (`billing:apply-scheduled`, every 15 min)
  - `api/tests/Feature/Billing/SubscriptionFlowTest.php`
  - `web/app/components/app/AppPlanPanel.vue`, `web/app/composables/usePaddle.ts`
  - `web/app/pages/admin/subscriptions.vue`
- Migration: `subscriptions.scheduled_price_id` (nullable), `subscriptions.scheduled_for` (nullable timestamp).
- Modify:
  - `api/routes/api.php`
  - `api/app/Http/Controllers/Api/ContainerController.php` (`destroy` cancels the subscription now)
  - the container page in web (add a Plan tab or section)
  - the Admin container detail (change plan)

**Interfaces:**
- Customer routes. These require `WorkspaceRole::canManageBilling()` (Owner, Billing) and are allowed while suspended.
  - `GET containers/{container}/billing` returns:
    - `{plan, interval|null, status|null, next_billed_at|null, next_amount_cents|null, scheduled: {plan, at}|null, cancel_at|null, past_due: bool, comped_until|null}`
    - and `available: [{plan code, name, prices: {month, year}}]`, public and not retired.
  - `POST containers/{container}/checkout` (`{"plan": code, "interval": "month"|"year"}`) returns:
    - `{"client_token", "environment": "sandbox"|"production", "price_id", "customer_id", "custom_data": {...}, "email"}`
    - 409 `{"error":"already_subscribed"}` if a subscription exists; use change instead.
  - `POST containers/{container}/change-plan` (`{plan, interval}`):
    - **Upgrade** (higher monthly-equivalent amount): `swapAndInvoice()` with `prorated_immediately`.
    - **Downgrade:** set `scheduled_price_id` and `scheduled_for` = `next_billed_at`. `billing:apply-scheduled` swaps with `full_next_billing_period` when due.
    - To Free: same as cancel.
  - `POST containers/{container}/cancel`: `cancel()` at period end.
  - `POST containers/{container}/resume-subscription`: `stopCancelation()`, which undoes a scheduled cancel.
  - `GET containers/{container}/payment-method-url`: Cashier's `redirectToUpdatePaymentMethod` URL as JSON `{url}`.
- `ContainerController::destroy`: if there is a subscription, `cancelNow()` first. The web delete modal copy must include "Billing for this container stops now. The rest of this period is not refunded."
- Admin routes:
  - `GET subscriptions?status=&plan=&q=` (with customer, container, plan, interval, amount, next bill, MRR contribution)
  - `POST subscriptions/{subscription}/change-plan` (`{plan, interval, proration: "now"|"next_period"}`)
  - `POST subscriptions/{subscription}/cancel` (`{when: "now"|"period_end"}`)
  - `POST subscriptions/{subscription}/pause`, `POST subscriptions/{subscription}/resume`
  - Each audited `subscription.*`.
  - `AdminCustomerResource` (Task 3) gains `mrr_cents` and `paid_containers`. Its detail gains `subscriptions` (same shape as the list).
  - The response includes `paddle_url` = `https://{sandbox-}vendors.paddle.com/subscriptions-v2/{paddle_id}`.
- `usePaddle()` loads `https://cdn.paddle.com/paddle/v2/paddle.js` once, calls `Paddle.Environment.set` and `Paddle.Initialize({token})`, and exposes `openCheckout({priceId, customerId, customData, email})`.

- [ ] **Step 1: Write the failing tests** (Paddle and Cashier HTTP faked):
  - `test_checkout_returns_params_with_custom_data_and_subscription_type`
  - `test_checkout_refused_for_viewer_and_developer_roles`
  - `test_checkout_allowed_while_suspended`
  - `test_checkout_409_when_already_subscribed`
  - `test_upgrade_swaps_prorated_immediately`
  - `test_downgrade_is_scheduled_and_applied_by_command`
  - `test_cancel_at_period_end_and_undo`
  - `test_delete_container_cancels_subscription_now`
  - `test_admin_change_plan_with_proration_choice`
  - `test_admin_cancel_now`
  - `test_billing_endpoint_shape`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pieces.**
  - `AppPlanPanel` on the container page:
    - shows the current plan, next bill, past-due banner and scheduled change;
    - a plan picker with a month/year toggle opens the Paddle checkout, then polls `GET containers/{id}/billing` every 3 s for up to 60 s until the plan changes, else shows "Your plan will update in a moment";
    - Change, Cancel, Undo cancel and Update card buttons.
  - Admin subscriptions page.
  - Customer detail Subscriptions tab, and MRR and paid-container columns in the customers list.
  - Admin container detail: change plan (subscription path) and comp (Task 4).
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `billing: checkout, plan changes, admin subscription actions`.

### Task 10: Invoicing

**Files:**
- Create:
  - `api/app/Http/Controllers/Api/InvoiceController.php`, `api/app/Http/Controllers/Admin/InvoiceAdminController.php`
  - `api/app/Services/Billing/ManualInvoices.php`
  - `api/tests/Feature/Billing/InvoicingTest.php`
  - `web/app/pages/app/billing.vue`, `web/app/pages/admin/invoices.vue`
- Modify: `web/app/layouts/dashboard.vue` (a Billing nav item for the Owner and Billing roles).

**Interfaces:**
- Customer:
  - `GET workspaces/{workspace}/transactions` (paginated; only rows whose `custom_data.workspace_id` matches, or whose subscription belongs to the workspace's containers)
  - `GET transactions/{transaction}/invoice`: a 302 to `PaddleClient::invoicePdfUrl`, after authorising that the transaction belongs to a workspace the user can bill for.
- Admin:
  - `GET invoices?status=&q=&from=&to=`
  - `GET invoices/{transaction}/pdf` (302)
  - `POST invoices/{transaction}/refund`:
    - `{"type": "full"|"partial", "reason": string, "items": [{"item_id", "amount_cents"}]}`
    - calls `createAdjustment` with `action: refund`;
    - audits `invoice.refund_requested`;
    - fires `refund.created`.
  - `POST invoices/manual`, through `ManualInvoices::create(array $data, User $by): array{transaction_id, checkout_url}`:
    - `kind: "one_off"`: `workspace_id`, `billing_email`, `items: [{description, amount_cents, quantity}]` (non-catalog prices inline: `price: {description, unit_price, product: {name, tax_category: "standard"}}`), `due_days` (7|14|30).
    - `kind: "container_plan"`: `workspace_id`, `container_id`, `plan`, `interval`, `billing_email`, `due_days`. Uses the plan's active `paddle_price_id` with `custom_data` + `subscription_type`, `collection_mode: "manual"`, `billing_details: {enable_checkout: true, payment_terms: {interval: "day", frequency: due_days}}`.
    - The customer for `billing_email` comes from `BillingAccounts` (create the Paddle customer if missing).
  - Listen for Cashier's `adjustment.*` webhooks: update the transaction's refund status column (`transactions.refund_status`, nullable string; migration in this task).

- [ ] **Step 1: Write the failing tests**:
  - `test_customer_sees_only_own_workspace_transactions`
  - `test_invoice_pdf_redirects_after_authorization`
  - `test_other_workspace_invoice_is_403`
  - `test_refund_full_calls_adjustment_and_fires_event`
  - `test_refund_partial_requires_items`
  - `test_manual_one_off_invoice_creates_manual_transaction` (asserts `collection_mode` manual, `enable_checkout` true, `payment_terms`, returns `checkout_url`)
  - `test_manual_container_plan_invoice_has_custom_data_and_subscription_type`
  - `test_paid_manual_container_invoice_maps_plan_via_webhook`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pages.**
  - Customer Billing page: billing email (editable by Owner and Billing; calls `BillingAccounts::setBillingEmail` through `PATCH workspaces/{w}/billing-email`) and transactions with PDF links.
  - Admin invoices page:
    - list and filters;
    - a refund modal;
    - a "New invoice" modal with the two kinds and a copyable checkout link.
  - Admin customer detail: Invoices tab (the same list filtered by `workspace`).
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `billing: invoices, refunds, manual invoices`.

### Task 11: Gateway request metering (Go)

**Files:**
- Create: `gateway/internal/usage/counter.go`, `gateway/internal/usage/counter_test.go`
- Modify: `gateway/internal/proxy/handler.go` (count after routing, before the reverse proxy), `gateway/cmd/gateway/main.go` (start, and flush on shutdown)

**Interfaces:**
- `usage.New(rdb *redis.Client, now func() time.Time) *Counter`
- `(*Counter).Add(publicID string)`
- `(*Counter).Flush(ctx context.Context) error`:
  - `HINCRBY gw:usage:<YYYYMMDDHH UTC> <publicID> n` in one pipeline, plus `EXPIRE … 604800`;
  - on error, keep the pending counts for the next flush.
- `(*Counter).Run(ctx context.Context, every time.Duration)` flushes every `every` (5 s in main) and once more when `ctx` ends.
- The handler counts only requests that reach the upstream proxy:
  - not `/healthy`;
  - not gateway-generated 4xx or 5xx responses (421, 403 blocked, 410, 503 `domain_not_ready`).

- [ ] **Step 1: Write the failing tests**:
  - `TestFlushWritesHourBucket` (miniredis; HGET is 3 after 3 Adds)
  - `TestFlushKeepsCountsOnRedisError`
  - `TestHourRollover` (Adds before and after the hour boundary land in two keys)
  - `TestHandlerCountsProxiedNotHealthyOrBlocked` (in `proxy` tests with a fake counter interface `Counter interface{ Add(string) }`)
- [ ] **Step 2: Run** `go test ./...`. Expected: FAIL.
- [ ] **Step 3: Implement.** The handler takes an optional `Counter` (nil means no counting).
- [ ] **Step 4: Run** `go vet ./... && go test ./...`. Expected: PASS.
- [ ] **Step 5: Commit** `gateway: request metering into Redis`.

### Task 12: Usage rollup and limit evaluation

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200700_create_usage_tables.php`:
    - `usage_hourly`: container_id uuid, hour (datetime, UTC), requests bigint; unique (container_id, hour).
    - `containers`: `period_started_at`, `period_ends_at`, `period_requests` (bigint default 0), `grace_started_at`.
    - `containers.limit_state` stays string(16).
  - `api/app/Services/Usage/UsageRollup.php`, `api/app/Services/Usage/UsageWindow.php`, `api/app/Services/Usage/LimitEvaluator.php`
  - `api/app/Console/Commands/RollupUsage.php` (`usage:rollup`, every 5 min, `withoutOverlapping`)
  - `api/app/Notifications/UsageLimitNotification.php`
  - `api/tests/Feature/UsageLimitsTest.php`
  - `web/app/components/app/AppUsageMeter.vue`
- Modify:
  - the container resources (add `usage: {requests, limit, percent, window_ends_at, state}`);
  - the container page and the admin customer and container detail pages (show the meter);
  - `SubscriptionMapper` and comp changes (call `LimitEvaluator::evaluate($container)` after a plan change).

**Interfaces:**
- `UsageRollup::run(CarbonInterface $now): void`:
  - for the current hour and the 2 previous, reads `HGETALL gw:usage:<YYYYMMDDHH>` on the gateway Redis connection;
  - maps `public_id` to a container;
  - upserts `usage_hourly` with `requests` = the value (set, not add);
  - then evaluates each container that changed.
- `UsageWindow::for(Container $c, CarbonInterface $now): array{0: CarbonImmutable, 1: CarbonImmutable}`:
  - **Free and comped:** calendar month UTC.
  - **Paid:** monthly windows anchored on the subscription's `created_at` day-of-month, clamped to the month length. For an anchor on the 31st, February's window starts on the 28th or 29th.
- `LimitEvaluator::evaluate(Container $c, ?CarbonInterface $now = null): void`:
  1. If the window changed, reset `period_requests`, `limit_state` = `ok` and `grace_started_at` = null.
  2. Sum `usage_hourly` in the window into `period_requests`.
  3. Compute `p = requests / plan.request_limit * 100` and the state, with thresholds from settings:
     - `p < warn` → `ok`
     - `p ≥ warn` → `warn_80`
     - `p ≥ warn2` → `warn_100`
     - `p ≥ block`:
       - Free → `blocked`;
       - paid or comped → `grace` (set `grace_started_at` if null), and `blocked` once `grace_started_at + grace_days ≤ now`.
  4. If `p` drops below the block threshold (upgrade), it is `warn_100`/`warn_80`/`ok` and `grace_started_at` is cleared.
  5. **Notify only when the state rank increases within the window** (`ok` 0 < `warn_80` 1 < `warn_100` 2 < `grace` 3 < `blocked` 4): `UsageLimitNotification` to the Owner, Admin and Developer members. `blocked` also fires `usage.blocked`.
  6. Saving `limit_state` republishes routes (the existing observer does this).

- [ ] **Step 1: Write the failing tests**:
  - `test_rollup_sets_hourly_from_redis_idempotently` (run twice; the same count)
  - `test_window_calendar_month_for_free`
  - `test_window_anchored_monthly_for_paid_annual` (subscription created Jan 31; Feb window starts Feb 28, 2027)
  - `test_thresholds_warn_80_warn_100`
  - `test_free_blocks_at_110`
  - `test_paid_enters_grace_then_blocks_after_grace_days`
  - `test_upgrade_unblocks_immediately`
  - `test_new_window_unblocks`
  - `test_notification_only_on_escalation`
  - `test_thresholds_read_from_settings`
  - `test_blocked_publishes_route_state` (`InMemoryRouteBus` route `limit_state` = `blocked`)
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.** Schedule `usage:rollup` in `routes/console.php`.
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Build the Nuxt pieces.**
  - `AppUsageMeter` shows "12,340 of 500,000 requests · resets 1 Jan" with an amber bar at warn, red at grace or blocked, and the grace end date.
  - Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `usage: rollup, monthly windows, limits with grace`.

### Task 13: Custom domains over a smaller plan's limit

**Files:**
- Create:
  - `api/database/migrations/2026_12_12_200800_add_domain_limit_columns.php`: `containers.domains_grace_until`, `domains.over_limit_since`.
  - `api/app/Services/DomainLimits.php`
  - `api/app/Console/Commands/EnforceDomainLimits.php` (`domains:enforce-limits`, hourly)
  - `api/app/Notifications/DomainLimitNotification.php`
  - `api/tests/Feature/DomainLimitsTest.php`
- Modify:
  - `api/app/Enums/DomainStatus.php`: add `OverLimit = 'over_limit'`; not routable.
  - `api/app/Services/Gateway/GatewayRoutes.php`
  - the plan-change points (mapper, comp, expire comps): call `DomainLimits::check($container)`.
  - `web/app/components/ui/StatusBadge.vue` and `AppDomainPanel.vue` (show the `over_limit` reason).

**Interfaces:**
- `DomainLimits::check(Container $c, ?CarbonInterface $now = null): void`. With `custom` = custom domains not soft-deleted, and `limit` = `plan.domain_limit`:
  - **Within limit** (`count(custom) ≤ limit`): clear `domains_grace_until`. Restore every `over_limit` domain (oldest first, up to the limit) to `active`, clearing `over_limit_since`, and republish.
  - **Over limit, no grace yet:** set `domains_grace_until = now + 14 days` and notify (kind `started`).
  - **Over limit, grace ended:** keep the oldest `limit` domains by `created_at`. Set the rest to `over_limit` with `over_limit_since = now`, and forget their routes.
- `domains:enforce-limits` runs `check` for containers with `domains_grace_until` set or any `over_limit` domain, and sends a `reminder` notification when `domains_grace_until - 3 days` falls in the last hour's window.
- `DomainController::store` keeps refusing new domains over the limit (existing check).

- [ ] **Step 1: Write the failing tests**:
  - `test_downgrade_starts_14_day_grace_and_notifies`
  - `test_after_grace_oldest_kept_others_over_limit_and_unrouted`
  - `test_upgrade_restores_over_limit_domains`
  - `test_removing_domains_restores_within_limit`
  - `test_reminder_sent_3_days_before`
  - `test_over_limit_not_routable`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** the full suite. Expected: PASS.
- [ ] **Step 5: Web badge and reason.** Run `vue-tsc`. Expected: exit 0.
- [ ] **Step 6: Commit** `domains: 14-day grace when over a smaller plan's limit`.

### Task 14: Overview, audit log, docs, and end-to-end

**Files:**
- Create:
  - `api/app/Http/Controllers/Admin/OverviewAdminController.php`, `api/app/Http/Controllers/Admin/AuditLogAdminController.php`
  - `api/tests/Feature/Admin/OverviewTest.php`
  - `web/app/pages/admin/audit.vue`
- Modify: `web/app/pages/admin/index.vue`, `README.md`, the spec (append results).

**Interfaces:**
- `GET admin/overview` returns:
  - `customers {total, new_7d, new_30d}`
  - `subscriptions {active, past_due}`
  - `mrr_cents`: sum over active subscriptions of the monthly-equivalent of the current item price (yearly ÷ 12, rounded).
  - `containers_by_status {status: n}`, `failing_domains`, `containers_over_limit` (state in `warn_100`, `grace`, `blocked`).
  - `recent_transactions [10]`, `recent_signups [10]`.
- `GET admin/audit?workspace=&actor=&action=&from=&to=` (paginated).

- [ ] **Step 1: Write the failing tests**:
  - `test_overview_counts_and_mrr` (one monthly 2000 and one yearly 20000 gives `mrr_cents` 3667)
  - `test_audit_filters`
- [ ] **Step 2: Run.** Expected: FAIL.
- [ ] **Step 3: Implement**, including the Nuxt overview cards and the audit page.
- [ ] **Step 4: Run** the full PHP and Go suites and `vue-tsc`. Expected: all PASS.
- [ ] **Step 5: Update the README.**
  - Admin section.
  - Paddle setup: sandbox account, the four env vars, webhook URL `/paddle/webhook`, a tunnel (`cloudflared tunnel --url http://localhost:8710`), `billing:sync`.
  - Worker queues now `default,provision,dns,notify`.
  - New scheduled commands.
- [ ] **Step 6: End-to-end with the owner's Paddle sandbox credentials.** These must be provided by the owner; never create accounts. If they are unavailable, record "not run" in the spec and stop here.
  - subscribe Pro monthly
  - upgrade to Business
  - schedule a downgrade
  - cancel and undo
  - full refund
  - manual one-off invoice
  - manual container-plan invoice paid with Paddle's test card
  - Record the results in the spec.
- [ ] **Step 7: Commit** `admin: overview, audit log, docs and results`.
