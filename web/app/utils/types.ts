import type { BillingPeriod } from '~/utils/billing-periods'

/** A price for each billing period on offer: month always; 3 and 6 months and year when the admin has them on. */
export type TakaPrices = Partial<Record<BillingPeriod, number | null>>

export type Role = 'owner' | 'admin' | 'developer' | 'billing' | 'viewer'

export interface User {
  id: number
  name: string
  email: string
  email_verified: boolean
  /** Verification is required and this address isn't verified yet: creating containers is blocked. */
  needs_verification: boolean
  two_factor_enabled: boolean
  two_factor_pending: boolean
  current_workspace_id: string | null
  is_admin: boolean
  /** The paid plan picked on the pricing table before sign-up, until a container is on a paid plan. */
  intended_plan: import('~/utils/plan-intent').PlanIntent | null
  /** Language of reminder emails and SMS: Bangla unless the user chose English. */
  locale: 'bn' | 'en'
  /** The confirmed mobile number (+8801XXXXXXXXX), and one still waiting for its SMS code. */
  phone: string | null
  phone_pending: string | null
  sms_opt_in: boolean
  marketing_opt_in: boolean
  /** Opted out of reminder emails. Urgent service emails are still sent. */
  unsubscribed: boolean
}

export interface Workspace {
  id: string
  name: string
  owner_id: number
  role: Role
  containers_count?: number
  members_count?: number
  suspended?: boolean
  suspended_reason?: string | null
}

/** `active: false`: a retired region, which only old containers are still in. Missing means active. */
export interface Region { id: number, code: string, name: string, location: string, ingress_host: string, active?: boolean }
export interface PlanPrice { amount_cents: number, price_id: string | null }
export interface Plan { id: number, code: string, name: string, request_limit: number, domain_limit: number, container_limit?: number | null, log_retention_days: number, replicas: number, features: string[], prices: { month: PlanPrice | null, year: PlanPrice | null }, bdt?: TakaPrices }

export type ContainerStatus = 'awaiting_config' | 'provisioning' | 'running' | 'paused' | 'disabled' | 'error'
export type DomainStatus = 'pending_dns' | 'dns_mismatch' | 'proxied_detected' | 'caa_blocked' | 'dns_ok' | 'issuing' | 'active' | 'acme_failed' | 'expired_unverified'

export interface DnsRecord { type: string, name: string, value: string, recommended: boolean }

export interface Domain {
  id: string
  container_id: string
  host: string
  kind: 'builtin' | 'custom'
  record_type: 'cname' | 'a'
  expected_target: string
  status: DomainStatus
  status_reason: string | null
  observed: { resolvers?: Record<string, { verdict: string, cname?: string[], a?: string[], error?: string }>, caa?: any, certificate?: { issuer: string, not_after?: string, renewal_error?: string, note?: string } } | null
  records?: DnsRecord[]
  check_attempts: number
  last_checked_at: string | null
  next_check_at: string | null
  verified_at: string | null
  cert_expires_at: string | null
  warnings: string[]
  /** Local dev only: the API answers DNS from its own table, so the panel can play the DNS provider. */
  dns_simulated: boolean
}

/** A region change that is not finished. A completed one is not returned. */
export interface ContainerMove {
  id: string
  status: 'queued' | 'checking' | 'switching' | 'awaiting_dns' | 'failed'
  from: { code: string, name: string }
  to: { code: string, name: string }
  error: string | null
  /** Custom domains still waiting on the DNS change this move needs. */
  pending_domains: { id: string, host: string, status: string, record: MoveRecord }[]
  created_at: string
  updated_at: string
}
export interface MoveRecord { type: 'CNAME' | 'A', name: string, value: string }
/** A region a paused container can move to, and what that changes. */
export interface RegionOption {
  code: string
  name: string
  location: string
  /** false: the retired region a move came from, offered while that move waits for DNS. Missing means active. */
  active?: boolean
  builtin_host: string
  domains: { id: string, host: string, dns_change: boolean, record: MoveRecord | null }[]
}

export interface Container {
  usage?: Usage
  /** The limits that apply: an admin's custom limits where set, else the plan's. */
  limits?: { requests: number, domains: number, custom: boolean }
  id: string
  public_id: string
  workspace_id: string
  name: string
  status: ContainerStatus
  status_reason: string | null
  limit_state: string
  domains_grace_until?: string | null
  has_config: boolean
  gtm_container_id: string | null
  /** The web container the install snippet is for, and its Tag serving path. */
  web_gtm_id: string | null
  gtm_serving_path: string | null
  builtin_url: string
  server_url: string
  region?: Region
  plan?: Plan
  domains?: Domain[]
  domains_count?: number
  api_key_hint: string | null
  runtime_simulated: boolean
  certificates_simulated: boolean
  provisioned_at: string | null
  /** When the gateway first counted a request (the checklist's "Install" step). */
  first_request_at: string | null
  /** Manual checklist ticks: server_url, meta, test. */
  setup_progress: Partial<Record<'server_url' | 'meta' | 'test', boolean>>
  /** Adds the X-GEO-* headers (country, country name, IP address) to requests for the tagging server; available: the gateway can add them. */
  geo_headers?: boolean
  geo_headers_available?: boolean
  can_resume?: boolean
  resume_blocked?: 'move_in_progress' | 'dns_pending' | null
  move?: ContainerMove | null
  created_at: string
}

export interface Member { id: number, name: string, email: string, role: Role, two_factor_enabled: boolean, joined_at: string }
export interface Invitation { id: string, email: string, role: Role, workspace: { id: string, name: string }, invited_by: string, expires_at: string, pending: boolean }
export interface AuditEntry { id: number, action: string, actor: { id: number, name: string } | null, subject_type: string | null, subject_id: string | null, properties: Record<string, any> | null, created_at: string }

export interface PlanRef { code: string, name: string }
export interface BillingPlanOption {
  code: string, name: string, request_limit: number, domain_limit: number, container_limit: number | null, features: string[], prices: Plan['prices']
  /** A custom plan an admin offered to this customer only. */
  custom?: boolean
  /** Poisha: what taka checkout charges for each period on offer (null: not sold in taka). */
  bdt: TakaPrices
  /** Whole taka shown beside a USD price: the admin's taka price, else USD at the display rate. */
  bdt_estimate: TakaPrices
}
export interface GatewayOption { key: string, label: string, currency: 'USD' | 'BDT', renews: 'auto' | 'invoice' }
export interface OpenInvoice { id: number, number: string, amount_minor: number, currency: string, due_at: string | null }
export interface LocalSubscription {
  status: 'pending' | 'active' | 'past_due' | 'canceled' | 'ended'
  gateway: string
  currency: 'USD' | 'BDT'
  amount_minor: number
  plan: PlanRef
  interval: BillingPeriod
  renews: 'auto' | 'invoice'
  period_end: string | null
  cancel_at_period_end: boolean
  grace_ends_at: string | null
  scheduled: { plan: PlanRef, interval: BillingPeriod } | null
  open_invoice: OpenInvoice | null
}
export interface GatewayInvoiceRow {
  id: number
  number: string
  container: { id: string, name: string, deleted: boolean } | null
  plan: PlanRef
  interval: BillingPeriod
  amount_minor: number
  currency: string
  status: 'open' | 'paid' | 'void' | 'paid_late'
  period_start: string | null
  period_end: string | null
  due_at: string | null
  paid_at: string | null
  paid_gateway: string | null
  reference: string | null
}
/** The account's plan: one plan covers every container in the workspace, and requests are one shared pool. */
export interface AccountPlan {
  plan: PlanRef
  limits: { requests: number, containers: number | null, domains_per_container: number, custom_requests: boolean }
  usage: { requests: number, state: LimitState, window_started_at: string | null, window_ends_at: string | null, containers: { id: string, name: string, requests: number }[] }
  containers_count: number
  interval: BillingPeriod | null
  status: string | null
  next_billed_at: string | null
  next_amount_cents: number | null
  scheduled: { plan: PlanRef, interval: BillingPeriod, at: string } | null
  cancel_at: string | null
  past_due: boolean
  paused_by_suspension: boolean
  comped: boolean
  comped_until: string | null
  can_manage: boolean
  available: BillingPlanOption[]
  gateway: string | null
  gateways: GatewayOption[]
  local: LocalSubscription | null
  billing_phone: string | null
}
export interface CheckoutParams {
  client_token: string
  environment: 'sandbox' | 'production'
  price_id: string
  customer_id: string
  email: string
  custom_data: Record<string, string | number>
  /** The Paddle discount made for a coupon code: it applies to the first bill only. */
  discount_id?: string | null
}

export interface Invoice {
  id: number
  paddle_id: string
  invoice_number: string | null
  status: string
  total_cents: number
  tax_cents: number
  currency: string
  billed_at: string
  refund_status: string | null
  kind: 'one_off' | 'container_plan' | null
  pay_url: string | null
  container?: { id: string, name: string } | null
}

export type LimitState = 'ok' | 'warn_80' | 'warn_100' | 'grace' | 'blocked'
export interface Usage {
  /** The account's requests this window (one pool for all its containers). */
  requests: number
  /** This container's part of them. */
  container_requests?: number
  limit: number
  percent: number
  state: LimitState
  window_started_at: string | null
  window_ends_at: string | null
  grace_ends_at: string | null
}

/** Usage per day for the dashboard's charts. Days are UTC dates, oldest first, with no gaps. */
export interface WorkspaceUsage {
  days: number
  from: string
  to: string
  requests: { date: string, count: number }[]
  requests_total: number
  /** The most frequent event names, the rest together as "(other)". */
  events: { name: string, count: number }[]
  events_total: number
  /** `purchase` events: a count, not revenue. */
  purchases: { date: string, count: number }[]
  purchases_total: number
  /** When event counting began; null before the first event. */
  events_since: string | null
}
