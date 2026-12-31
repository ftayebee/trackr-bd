import type { BillingPeriod } from '~/utils/billing-periods'

import type { AuditEntry, Container, ContainerStatus, Domain, Invoice, LimitState, Plan, Region, Role, Usage } from './types'

export interface AdminUser {
  id: number
  name: string
  email: string
  is_admin: boolean
  email_verified: boolean
  two_factor_enabled: boolean
  disabled_at: string | null
  disabled_reason: string | null
  last_login_at: string | null
  created_at: string
  workspaces?: { id: string, name: string, role: Role }[]
}

export interface AdminCustomerContainer {
  id: string
  public_id: string
  name: string
  status: ContainerStatus
  status_reason: string | null
  limit_state: string
  region: Region
  plan: Plan
  period_requests: number
  usage?: Usage
  created_at: string
}

/** The workspace owner's sign-in account. The detail adds the fields marked optional. */
export interface AdminCustomerOwner {
  id: number
  name: string
  email: string
  email_verified: boolean
  disabled: boolean
  disabled_reason?: string | null
  two_factor_enabled?: boolean
  intended_plan?: import('~/utils/plan-intent').PlanIntent | null
  last_login_at?: string | null
  /** Deleting the customer may also remove this login (no other workspace, not an admin). */
  removable?: boolean
}

export interface AdminCustomer {
  id: string
  name: string
  billing_country: string | null
  suspended: boolean
  suspended_at: string | null
  suspended_reason: string | null
  created_at: string
  owner: AdminCustomerOwner | null
  members_count?: number
  containers_by_status: Partial<Record<ContainerStatus, number>>
  members?: { id: number, name: string, email: string, role: Role, two_factor_enabled: boolean, disabled: boolean }[]
  containers?: AdminCustomerContainer[]
  domains?: Domain[]
  billing?: { email: string, account_id: number, name: string | null, paddle_customer_id: string | null, active_subscriptions: number } | null
  mrr_cents?: number
  paid_containers?: number
  subscriptions?: AdminSubscription[]
  plan?: AdminAccountPlan
}

/** The account's plan: it covers every container, with one shared monthly request pool. */
export interface AdminAccountPlan {
  code: string
  name: string
  comp: { plan: string, until: string | null } | null
  past_due: boolean
  limits: { requests: number, plan_requests: number, containers: number | null, plan_containers: number | null, domains_per_container: number }
  request_limit_override: number | null
  container_limit_override: number | null
  usage: { requests: number, state: LimitState, window_ends_at: string | null }
}

export interface AdminSubscription {
  id: number
  paddle_id: string
  status: string
  plan: { code: string, name: string } | null
  interval: BillingPeriod | null
  amount_cents: number | null
  mrr_cents: number
  next_billed_at: string | null
  ends_at: string | null
  paused_at: string | null
  paused_by_suspension: boolean
  scheduled: { plan: { code: string, name: string }, interval: string, at: string } | null
  billing_email: string | null
  customer: { id: string, name: string } | null
  paddle_url: string
  created_at: string
}

export type { AuditEntry }

export interface AdminContainer extends Container {
  /** The customer account: it holds the plan and any complimentary plan. */
  workspace?: { id: string, name: string, suspended: boolean, plan: { code: string, name: string } | null, comp: { plan: string, until: string | null } | null }
  /** A custom domain limit set by an admin; null means the plan's. */
  limit_overrides: { domains: number | null }
  period_requests: number
}

export interface AdminDomain extends Domain {
  container: { id: string, public_id: string, name: string } | null
  workspace: { id: string, name: string } | null
}

export interface AdminPlan extends Plan {
  sort: number
  public: boolean
  retired: boolean
  retired_at: string | null
  paddle_product_id: string | null
  /** Paddle is switched on and has its keys; Paddle sync, its status and errors only matter then. */
  paddle_active: boolean
  /** Settings → Billing "Offer USD"; the USD price fields only show while it is on. */
  usd_enabled: boolean
  paddle_sync_error: string | null
  price_bdt_month: number | null
  price_bdt_year: number | null
  /** Customers this plan is offered to: they can choose it even while it is hidden. */
  offered_to?: { id: string, name: string, owner_email: string | null, offered_at: string }[]
  containers_count?: number
}

export interface PaymentGatewayRow {
  key: 'paddle' | 'stripe' | 'bkash' | 'sslcommerz' | 'eps'
  label: string
  currency: 'USD' | 'BDT'
  renews: 'auto' | 'invoice'
  sandbox: boolean
  configured: boolean
  /** Labels of the fields still empty. */
  missing: string[]
  enabled: boolean
  switched_on: boolean
  live_subscriptions: number
  /** On the page: the admin added it, or it was already in use. */
  added: boolean
  fields: GatewayField[]
  /** Stripe has no switch: a sk_live_ key is live. */
  sandbox_switch: boolean
  /** Where the mode comes from; null for Stripe. */
  sandbox_source: 'panel' | 'env' | null
  /** Paddle and Stripe: the URL to paste into their dashboard. */
  webhook_url: string | null
}

/** One key of a gateway, as the admin form shows it. Secrets come back as their last 4 characters only. */
export interface GatewayField {
  name: string
  label: string
  env: string
  secret: boolean
  set: boolean
  source: 'panel' | 'env' | null
  hint: string
  /** A non-secret saved in the panel, in full; otherwise ''. */
  value: string
}

interface GatewayRef { id: string, name: string | null }

export interface AdminGatewaySubscription {
  id: number
  gateway: string
  status: 'pending' | 'active' | 'past_due' | 'canceled' | 'ended'
  currency: string
  amount_minor: number
  interval: BillingPeriod
  plan: { code: string, name: string }
  workspace: GatewayRef
  container: { id: string, name: string, deleted: boolean } | null
  current_period_end: string | null
  cancel_at_period_end: boolean
  grace_ends_at: string | null
  external_id: string | null
  created_at: string
}

export interface AdminGatewayInvoice {
  id: number
  number: string
  status: 'open' | 'paid' | 'void' | 'paid_late'
  currency: string
  amount_minor: number
  interval: BillingPeriod
  plan: { code: string, name: string }
  workspace: GatewayRef
  container: { id: string, name: string, deleted: boolean } | null
  period_start: string | null
  period_end: string | null
  due_at: string | null
  paid_at: string | null
  paid_gateway: string | null
  reference: string | null
}

export const PLAN_FEATURES: Record<string, string> = {
  logs: 'Request logs',
  alerts_email: 'Email alerts',
  multi_domain: 'Multiple domains',
}

export interface AdminInvoice extends Invoice {
  checkout_url: string | null
  billing_email?: string | null
  customer?: { id: string, name: string } | null
  paddle_subscription_id: string | null
  paddle_url: string
  items?: { id: string, description: string, quantity: number, total_cents: number }[]
}

export interface AdminOverview {
  customers: { total: number, new_7d: number, new_30d: number }
  subscriptions: { active: number, past_due: number }
  mrr_cents: number
  containers_by_status: Record<string, number>
  failing_domains: number
  containers_over_limit: number
  recent_transactions: AdminInvoice[]
  recent_signups: { id: string, name: string, owner: { id: number, name: string, email: string } | null, created_at: string }[]
}

export interface AdminAuditEntry extends AuditEntry {
  workspace?: { id: string, name: string } | null
}

export type PlanRequestStatus = 'new' | 'contacted' | 'won' | 'closed'

/** A coupon code: a discount on a customer's first payment. */
export interface AdminCoupon {
  id: number
  code: string
  note: string | null
  type: 'percent' | 'fixed'
  /** percent: 1 to 99; fixed: minor units of its currency. */
  value: number
  currency: 'BDT' | 'USD' | null
  label: string
  max_redemptions: number | null
  redeemed_count: number
  new_customers_only: boolean
  active: boolean
  starts_at: string | null
  expires_at: string | null
  state: 'live' | 'scheduled' | 'expired' | 'used_up' | 'off'
  created_at: string
  redemptions?: {
    id: number
    workspace: { id: string, name: string } | null
    gateway: string
    currency: string
    full_minor: number
    discount_minor: number
    invoice: { id: number, number: string | null } | null
    redeemed_at: string
  }[]
}

/** A custom plan request from the pricing page. */
export interface AdminPlanRequest {
  id: number
  name: string
  email: string
  phone: string | null
  company: string | null
  website: string | null
  monthly_requests: number | null
  domains: number | null
  message: string
  status: PlanRequestStatus
  admin_note: string | null
  user: { id: number, name: string, email: string } | null
  workspace: { id: string, name: string } | null
  plan: { id: number, code: string, name: string } | null
  handled_at: string | null
  created_at: string
}

/** A new customer an admin invited on a plan, with the plan's first invoice. */
export interface AdminCustomerInvite {
  id: string
  status: 'pending' | 'accepted' | 'expired'
  user: { id: number, name: string, email: string } | null
  workspace: { id: string, name: string } | null
  container_id: string | null
  plan: { id: number, code: string, name: string } | null
  interval: string
  invoice: { id: number, number: string | null, status: string, amount_minor: number, currency: string, due_at: string | null } | null
  inviter: string | null
  message: string | null
  expires_at: string
  accepted_at: string | null
  sent_at: string | null
  created_at: string
}
