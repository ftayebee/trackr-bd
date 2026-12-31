<script setup lang="ts">
import type { AccountPlan, BillingPlanOption, CheckoutParams, Usage } from '~/utils/types'
import { supportLinks } from '~/utils/support'
import { intentFromQuery, methodForCurrency } from '~/utils/plan-intent'
import { fitPeriod, periodLabel, periodsFor, perPeriod, type BillingPeriod } from '~/utils/billing-periods'
import { fmtCount } from '~/utils/usage-charts'
import { couponDiscount, couponLabel, type CouponInfo } from '~/utils/coupon'

const platformInfo = usePlatform()
onMounted(() => platformInfo.load())
const support = computed(() => supportLinks(platformInfo.info.value?.company))

/** The account's plan: it covers every container in the workspace. */
const props = defineProps<{ workspaceId: string }>()
const emit = defineEmits<{ changed: [] }>()

const toast = useToast()
const auth = useAuth()
const route = useRoute()
const router = useRouter()
const { openCheckout } = usePaddle()
const billing = ref<AccountPlan | null>(null)
const busy = ref(false)
const pickerOpen = ref(false)
const cancelOpen = ref(false)
const interval = ref<BillingPeriod>('month')
const waitingFor = ref<string | null>(null)
const method = ref('paddle')
const phone = ref('')
const payOpen = ref(false)
/** The plan to point out in the picker: the one chosen on the pricing table. */
const suggested = ref<string | null>(null)
const base = computed(() => `/api/v1/workspaces/${props.workspaceId}/plan`)
/** A coupon code for the first payment: what the customer typed, the code the API accepted, and why one was refused. */
const couponInput = ref('')
const coupon = ref<CouponInfo | null>(null)
const couponError = ref('')
const couponBusy = ref(false)

async function load() {
  try { billing.value = await api<AccountPlan>(base.value) } catch { billing.value = null }
}
onMounted(async () => {
  await load()
  openFromQuery()
  // Back from a gateway: taka payments are already applied; Stripe's arrive by webhook.
  const outcome = route.query.payment
  if (typeof outcome === 'string') {
    router.replace({ query: { ...route.query, payment: undefined } })
    if (outcome === 'paid') {
      toast.ok('Payment received')
      if (!subscribed.value) await waitForPlan(null)
      else if (auth.user?.intended_plan) auth.fetchMe()
    } else if (outcome === 'canceled') {
      toast.info('Payment canceled. Nothing was charged.')
    } else {
      toast.bad('The payment did not go through. Nothing changed; you can try again.')
    }
  }
})

const local = computed(() => billing.value?.local ?? null)
const subscribed = computed(() => !!billing.value?.status || !!local.value)
/** Taka (BDT) subscriptions stay in taka; everything else is priced in USD. */
const currency = computed<'USD' | 'BDT'>(() => {
  if (local.value) return local.value.currency
  if (billing.value?.status) return 'USD'
  return billing.value?.gateways.find(g => g.key === method.value)?.currency
    ?? (platformInfo.info.value?.billing?.usd === false ? 'BDT' : 'USD')
})
const methods = computed(() => billing.value?.gateways ?? [])
const needsPhone = computed(() => !subscribed.value && currency.value === 'BDT' && !billing.value?.billing_phone)
const cancelAt = computed(() => billing.value?.cancel_at ?? (local.value?.cancel_at_period_end ? local.value.period_end : null))
/** Taka: the periods the admin offers; USD: monthly or yearly. */
const periods = computed(() => periodsFor(currency.value, platformInfo.info.value?.billing?.periods))
watch(periods, list => { if (!list.some(x => x.interval === interval.value)) interval.value = 'month' })
function amountFor(p: BillingPlanOption): number | null {
  if (currency.value === 'BDT') return p.bdt[interval.value] ?? null
  return interval.value === 'month' || interval.value === 'year' ? (p.prices[interval.value]?.amount_cents ?? null) : null
}
const options = computed(() => (billing.value?.available ?? []).filter(p => p.code === 'free' || amountFor(p) !== null))

function isCurrent(p: BillingPlanOption) {
  const b = billing.value
  return !!b && b.plan.code === p.code && (p.code === 'free' || (b.interval ?? local.value?.interval) === interval.value)
}
function priceLabel(p: BillingPlanOption) {
  return planPriceLabel({ code: p.code, amount: amountFor(p), currency: currency.value, interval: interval.value, bdt: p.bdt_estimate?.[interval.value] ?? null, bdtExact: (p.bdt[interval.value] ?? null) !== null })
}

async function applyCoupon() {
  const code = couponInput.value.trim()
  if (!code) return
  couponBusy.value = true
  couponError.value = ''
  try {
    coupon.value = await api<CouponInfo>(`${base.value}/coupon`, { method: 'POST', body: { code } })
    couponInput.value = coupon.value.code
  } catch (e) {
    coupon.value = null
    couponError.value = message(e)
  } finally { couponBusy.value = false }
}
function removeCoupon() {
  coupon.value = null
  couponInput.value = ''
  couponError.value = ''
}
/** What the applied code takes off this plan's first payment, or null when there is no code or it does not fit the plan. */
function couponOff(p: BillingPlanOption): number | null {
  const amount = amountFor(p)
  return coupon.value && !subscribed.value && p.code !== 'free' && amount !== null ? couponDiscount(coupon.value, amount, currency.value) : null
}
/** The applied code, but only for a plan it fits: checkout refuses a code that does not. */
const couponFor = (p: BillingPlanOption) => (couponOff(p) !== null ? coupon.value!.code : null)

function message(e: unknown) {
  const err = toApiError(e)
  return Object.values(err.errors)[0]?.[0] ?? err.message
}

async function choose(p: BillingPlanOption) {
  if (!billing.value || isCurrent(p)) return
  busy.value = true
  try {
    if (!subscribed.value) {
      if (method.value !== 'paddle') {
        const { redirect_url } = await api<{ redirect_url: string }>(`${base.value}/checkout`, {
          method: 'POST', body: { plan: p.code, interval: interval.value, gateway: method.value, phone: needsPhone.value ? phone.value.trim() : null, coupon: couponFor(p) },
        })
        window.location.href = redirect_url
        return
      }
      const params = await api<CheckoutParams>(`${base.value}/checkout`, { method: 'POST', body: { plan: p.code, interval: interval.value, gateway: 'paddle', coupon: couponFor(p) } })
      pickerOpen.value = false
      if (await openCheckout(params) === 'completed') await waitForPlan(p.code)
      return
    }
    const toFree = p.code === 'free'
    const taka = local.value?.renews === 'invoice'
    if (!confirm(toFree
      ? 'Move to Free? Your subscription is canceled at the end of the period you paid for; until then the plan stays as it is.'
      : taka
        ? `Switch to ${p.name} (${periodLabel(interval.value).toLowerCase()}) from your next renewal? Your next invoice will be for the new plan.`
        : `Switch to ${p.name} (${periodLabel(interval.value).toLowerCase()})? Upgrades start now and you pay the difference for the rest of this period; downgrades start at your next bill.`)) return
    billing.value = await api<AccountPlan>(`${base.value}/change`, { method: 'POST', body: { plan: p.code, interval: toFree ? null : interval.value } })
    pickerOpen.value = false
    toast.ok(billing.value.scheduled || billing.value.local?.scheduled ? `${p.name} starts at your next bill` : toFree ? 'Subscription ends at the period end' : `Now on ${p.name}`)
    emit('changed')
  } catch (e) { toast.bad(message(e)) } finally { busy.value = false }
}

/** After checkout the plan arrives by webhook: poll for up to a minute. null waits for any subscription. */
async function waitForPlan(code: string | null) {
  waitingFor.value = code ?? 'any'
  for (let i = 0; i < 20; i++) {
    await new Promise(r => setTimeout(r, 3000))
    await load()
    if (code ? billing.value?.plan.code === code : subscribed.value) {
      waitingFor.value = null
      toast.ok(`Now on ${billing.value.plan.name}`)
      if (auth.user?.intended_plan) auth.fetchMe() // the plan chosen at sign-up is paid for: drop its reminder
      emit('changed')
      return
    }
  }
}

async function post(path: string, done: string) {
  busy.value = true
  try {
    billing.value = await api<AccountPlan>(`${base.value}/${path}`, { method: 'POST' })
    toast.ok(done)
    cancelOpen.value = false
    emit('changed')
  } catch (e) { toast.bad(message(e)) } finally { busy.value = false }
}

async function updateCard() {
  busy.value = true
  try {
    const { url } = await api<{ url: string }>(`${base.value}/payment-method-url`)
    window.open(url, '_blank', 'noopener')
  } catch (e) { toast.bad(message(e)) } finally { busy.value = false }
}

/**
 * ?upgrade=1 opens the picker; ?upgrade=<plan>&interval=&currency= (right after sign-up, or the reminder's
 * "Pay now") opens it on that plan's billing period with a payment method in that currency.
 * ?coupon=<code> (a link from a campaign) opens it with that code applied.
 */
function openFromQuery() {
  const code = route.query.coupon
  const wanted = route.query.upgrade ?? (typeof code === 'string' ? '1' : undefined)
  if (typeof wanted !== 'string') return
  const intent = intentFromQuery({ plan: wanted, interval: route.query.interval, currency: route.query.currency })
  router.replace({ query: { ...route.query, upgrade: undefined, interval: undefined, currency: undefined, coupon: undefined } })
  if (!billing.value?.can_manage) return
  openPicker()
  if (typeof code === 'string' && code.trim() && !subscribed.value) {
    couponInput.value = code.trim().slice(0, 40)
    applyCoupon()
  }
  if (!intent) return
  if (!subscribed.value) method.value = methodForCurrency(methods.value, intent.currency) ?? method.value
  // After the method, so the periods are the ones its currency offers.
  interval.value = fitPeriod(intent.interval, periods.value)
  suggested.value = intent.plan
}

function openPicker() {
  interval.value = billing.value?.interval ?? local.value?.interval ?? 'month'
  interval.value = fitPeriod(interval.value, periods.value)
  if (!subscribed.value && !methods.value.some(g => g.key === method.value)) method.value = methods.value[0]?.key ?? 'paddle'
  phone.value = billing.value?.billing_phone ?? ''
  pickerOpen.value = true
}
/** The shared request pool, in the usage meter's shape. */
const usage = computed<Usage | null>(() => {
  const b = billing.value
  if (!b) return null
  const limit = b.limits.requests
  return { requests: b.usage.requests, limit, percent: limit > 0 ? Math.floor(b.usage.requests / limit * 100) : 0, state: b.usage.state, window_started_at: b.usage.window_started_at, window_ends_at: b.usage.window_ends_at, grace_ends_at: null }
})
const containerLimitLabel = (n: number | null) => n === null ? 'Unlimited containers' : `${n} container${n === 1 ? '' : 's'}`
const canUpdateCard = computed(() => !!billing.value?.status || local.value?.gateway === 'stripe')
const gatewayLabel = computed(() => billing.value?.gateways.find(g => g.key === local.value?.gateway)?.label ?? local.value?.gateway)
</script>

<template>
  <div class="card p-5">
    <div class="flex items-baseline justify-between gap-2">
      <h2 class="font-display font-semibold">Plan</h2>
      <span v-if="billing?.interval" class="text-xs text-faint">{{ periodLabel(billing.interval) }}</span>
    </div>
    <div v-if="!billing" class="mt-3 h-10 animate-pulse rounded bg-surface-2" />
    <template v-else>
      <p class="mt-2 text-lg font-semibold text-signal">{{ billing.plan.name }}</p>
      <p class="mt-1 text-xs text-muted" data-testid="plan-limits">
        {{ billing.containers_count }} of {{ billing.limits.containers ?? '∞' }} container{{ billing.limits.containers === 1 ? '' : 's' }} used ·
        {{ billing.limits.domains_per_container }} custom domain{{ billing.limits.domains_per_container === 1 ? '' : 's' }} per container
      </p>
      <AppUsageMeter v-if="usage" class="mt-3" :usage="usage" />
      <ul v-if="billing.usage.containers.length > 1" class="mt-3 space-y-1 text-xs" data-testid="plan-usage-breakdown">
        <li v-for="c in billing.usage.containers" :key="c.id" class="flex justify-between gap-2">
          <NuxtLink :to="`/app/containers/${c.id}`" class="truncate text-muted hover:text-fg">{{ c.name }}</NuxtLink>
          <span class="mono">{{ fmtCount(c.requests) }}</span>
        </li>
      </ul>

      <p v-if="billing.past_due && local?.renews === 'invoice'" class="mt-3 rounded-lg bg-bad/10 px-3 py-2 text-xs text-bad">
        Your renewal is unpaid. Pay {{ local.grace_ends_at ? `by ${fmtDate(local.grace_ends_at)}` : 'soon' }} to keep this plan.
      </p>
      <p v-else-if="billing.past_due" class="mt-3 rounded-lg bg-bad/10 px-3 py-2 text-xs text-bad">
        Your last payment failed. Update your card to keep this plan.
      </p>
      <p v-if="billing.paused_by_suspension" class="mt-3 rounded-lg bg-warn/10 px-3 py-2 text-xs text-warn">Billing is paused while the workspace is suspended.</p>
      <p v-if="waitingFor" class="mt-3 rounded-lg bg-surface-2 px-3 py-2 text-xs text-muted">Payment received. Your plan will update in a moment.</p>

      <dl class="mt-3 space-y-1.5 text-xs">
        <div v-if="billing.next_billed_at" class="flex justify-between gap-2">
          <dt class="text-muted">Next bill</dt>
          <dd>{{ fmtDate(billing.next_billed_at) }}<template v-if="billing.next_amount_cents !== null"> · {{ fmtMoney(billing.next_amount_cents) }}</template></dd>
        </div>
        <div v-if="billing.scheduled" class="flex justify-between gap-2">
          <dt class="text-muted">Changing to</dt>
          <dd>{{ billing.scheduled.plan.name }} on {{ fmtDate(billing.scheduled.at) }}</dd>
        </div>
        <template v-if="local">
          <div class="flex justify-between gap-2">
            <dt class="text-muted">Paid with</dt>
            <dd>{{ gatewayLabel }} · {{ fmtMinor(local.amount_minor, local.currency) }} / {{ perPeriod(local.interval) }}</dd>
          </div>
          <div v-if="local.period_end && !local.cancel_at_period_end" class="flex justify-between gap-2">
            <dt class="text-muted">{{ local.renews === 'invoice' ? 'Paid until' : 'Next bill' }}</dt>
            <dd>{{ fmtDate(local.period_end) }}</dd>
          </div>
          <div v-if="local.scheduled" class="flex justify-between gap-2">
            <dt class="text-muted">Changing to</dt>
            <dd>{{ local.scheduled.plan.name }} at renewal</dd>
          </div>
          <div v-if="local.open_invoice" class="flex justify-between gap-2">
            <dt class="text-muted">Invoice due</dt>
            <dd class="text-warn">{{ fmtMinor(local.open_invoice.amount_minor, local.open_invoice.currency) }}</dd>
          </div>
        </template>
        <div v-if="cancelAt" class="flex justify-between gap-2">
          <dt class="text-muted">Ends</dt>
          <dd class="text-warn">{{ fmtDate(cancelAt) }}, then Free</dd>
        </div>
        <div v-if="billing.comped" class="flex justify-between gap-2">
          <dt class="text-muted">Complimentary</dt>
          <dd>{{ billing.comped_until ? `until ${fmtDate(billing.comped_until)}` : 'no end date' }}</dd>
        </div>
      </dl>

      <div v-if="billing.can_manage" class="mt-4 grid gap-2">
        <button v-if="local?.open_invoice" class="btn-primary w-full" :disabled="busy" @click="payOpen = true">Pay invoice</button>
        <button :class="local?.open_invoice ? 'btn-ghost' : 'btn-primary'" class="w-full" :disabled="busy" @click="openPicker">{{ subscribed ? 'Change plan' : 'Upgrade' }}</button>
        <div v-if="subscribed" class="flex gap-2">
          <button v-if="canUpdateCard" class="btn-ghost flex-1 text-xs" :disabled="busy" @click="updateCard">Update card</button>
          <button v-if="cancelAt" class="btn-ghost flex-1 text-xs" :disabled="busy" @click="post('resume', 'Cancellation undone')">Undo cancel</button>
          <button v-else class="btn-ghost flex-1 text-xs" :disabled="busy" @click="cancelOpen = true">Cancel</button>
        </div>
      </div>
      <p v-else class="mt-3 text-xs text-faint">Owners and billing members can change the plan.</p>
    </template>

    <UiModal v-model="pickerOpen" title="Choose a plan" wide>
      <div v-if="!subscribed && methods.length > 1" class="mb-5">
        <p class="mb-2 text-sm font-medium">Pay with</p>
        <div class="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Payment method">
          <button v-for="g in methods" :key="g.key" type="button" role="radio" :aria-checked="method === g.key"
            class="rounded-xl border p-3 text-left text-sm" :class="method === g.key ? 'border-signal' : 'border-line'" @click="method = g.key">
            <span class="font-medium">{{ g.label }}</span>
            <span class="block text-xs text-muted">{{ g.currency === 'BDT' ? 'Taka · invoice each period' : 'Card in USD · renews automatically' }}</span>
          </button>
        </div>
      </div>
      <p v-if="!subscribed && !methods.length" class="mb-5 rounded-lg bg-warn/10 px-3 py-2 text-sm text-warn">
        Online payment isn't available yet.
        <template v-if="support.email || support.whatsapp">
          Contact support to upgrade:
          <a v-if="support.email" :href="support.email" class="font-medium underline underline-offset-2">email</a>
          <template v-if="support.email && support.whatsapp"> or </template>
          <a v-if="support.whatsapp" :href="support.whatsapp" target="_blank" rel="noopener" class="font-medium underline underline-offset-2">WhatsApp</a>.
        </template>
        <template v-else>Contact support to upgrade.</template>
      </p>
      <div v-if="needsPhone" class="mb-5 max-w-xs">
        <label for="plan-phone" class="label">Mobile number</label>
        <input id="plan-phone" v-model="phone" inputmode="tel" autocomplete="tel" class="input mt-1.5 w-full" placeholder="01712345678">
      </div>
      <div v-if="!subscribed && methods.length" class="mb-5 max-w-sm" data-testid="plan-coupon">
        <label for="plan-coupon" class="label">Coupon code</label>
        <p v-if="coupon" class="mt-1.5 flex items-center justify-between gap-3 rounded-xl border border-signal/50 bg-signal/10 px-3 py-2 text-sm" data-testid="plan-coupon-applied">
          <span><span class="mono font-semibold">{{ coupon.code }}</span> · {{ couponLabel(coupon, fmtMinor) }} your first payment</span>
          <button type="button" class="text-xs text-muted underline underline-offset-2 hover:text-fg" @click="removeCoupon">Remove</button>
        </p>
        <form v-else class="mt-1.5 flex gap-2" @submit.prevent="applyCoupon">
          <input id="plan-coupon" v-model="couponInput" class="input w-full uppercase placeholder:normal-case" maxlength="40" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Have a code?" :aria-invalid="!!couponError" aria-describedby="plan-coupon-error">
          <button class="btn-ghost shrink-0" :disabled="couponBusy || !couponInput.trim()"><UiSpinner v-if="couponBusy" /> Apply</button>
        </form>
        <p v-if="couponError" id="plan-coupon-error" class="mt-1.5 text-xs text-bad" role="alert">{{ couponError }}</p>
      </div>
      <div class="flex justify-center">
        <div class="inline-flex flex-wrap justify-center rounded-3xl bg-surface-2 p-1 text-sm sm:rounded-full" role="radiogroup" aria-label="Billing interval">
          <button v-for="i in periods" :key="i.interval" type="button" role="radio" :aria-checked="interval === i.interval"
            class="rounded-full px-3.5 py-1.5" :class="interval === i.interval ? 'bg-signal text-ink' : 'text-muted'" @click="interval = i.interval">
            {{ periodLabel(i.interval) }}<span v-if="i.discount" class="mono ml-1 text-[11px]" :class="interval === i.interval ? '' : 'text-signal'">−{{ i.discount }}%</span>
          </button>
        </div>
      </div>
      <div class="mt-5 grid gap-3 sm:grid-cols-2">
        <div v-for="p in options" :key="p.code" class="flex flex-col rounded-xl border p-4" :class="isCurrent(p) || suggested === p.code ? 'border-signal' : 'border-line'" :data-suggested="suggested === p.code || undefined">
          <p class="flex items-center gap-2 font-semibold">
            {{ p.name }}
            <span v-if="p.custom" class="rounded-full bg-signal/15 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-signal" data-testid="plan-custom">Custom for you</span>
          </p>
          <p class="mt-1 text-sm text-muted">{{ priceLabel(p) }}</p>
          <p v-if="couponOff(p) !== null" class="mt-1 text-sm font-medium text-signal" data-testid="plan-first-payment">
            First payment {{ fmtMinor(amountFor(p)! - couponOff(p)!, currency) }}, then {{ fmtMinor(amountFor(p), currency) }} / {{ perPeriod(interval) }}
          </p>
          <p v-else-if="coupon && !subscribed && p.code !== 'free'" class="mt-1 text-xs text-muted">{{ coupon.code }} can't be used with this plan and period.</p>
          <ul class="mt-3 flex-1 space-y-1 text-xs text-muted">
            <li>{{ fmtNumber(p.request_limit) }} requests / month, shared</li>
            <li>{{ containerLimitLabel(p.container_limit) }}</li>
            <li>{{ p.domain_limit }} custom domain{{ p.domain_limit === 1 ? '' : 's' }} per container</li>
          </ul>
          <button class="mt-4" :class="isCurrent(p) ? 'btn-ghost' : 'btn-primary'" :disabled="busy || isCurrent(p) || (!subscribed && (p.code === 'free' || !methods.length))" @click="choose(p)">
            {{ isCurrent(p) ? 'Current plan' : !subscribed && p.code === 'free' ? '—' : 'Choose' }}
          </button>
        </div>
      </div>
      <p class="mt-4 text-center text-xs text-faint">
        <template v-if="currency === 'BDT'">Prices in taka. You pay {{ interval === 'month' ? 'each month' : interval === 'year' ? 'each year' : `for ${perPeriod(interval)}` }} up front; we email an invoice 7 days before it ends.</template>
        <template v-else-if="method === 'stripe' || local?.gateway === 'stripe'">Prices in USD. Card payments are handled by Stripe.</template>
        <template v-else>Prices in USD. Tax is added at checkout where it applies. Payments are handled by Paddle.</template>
      </p>
    </UiModal>

    <AppPayInvoice v-model="payOpen" :invoice="local?.open_invoice ?? null" :gateways="billing?.gateways ?? []" :phone="billing?.billing_phone ?? null" />

    <UiModal v-model="cancelOpen" title="Cancel subscription">
      <p class="text-sm text-muted">The plan stays until {{ billing?.next_billed_at ? fmtDate(billing.next_billed_at) : local?.period_end ? fmtDate(local.period_end) : 'the end of the period' }}, then your account moves to Free. If it is over Free's limits then, your containers may be blocked until you upgrade again. Nothing is deleted.</p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn-ghost" @click="cancelOpen = false">Keep subscription</button>
        <button class="btn-danger" :disabled="busy" @click="post('cancel', 'Subscription ends at the period end')">Cancel at period end</button>
      </div>
    </UiModal>
  </div>
</template>
