<script setup lang="ts">
import type { BillingPlanOption, CheckoutParams, ContainerBilling, Usage } from '~/utils/types'

const props = defineProps<{ containerId: string, usage?: Usage }>()
const emit = defineEmits<{ changed: [] }>()

const toast = useToast()
const { openCheckout } = usePaddle()
const billing = ref<ContainerBilling | null>(null)
const busy = ref(false)
const pickerOpen = ref(false)
const cancelOpen = ref(false)
const interval = ref<'month' | 'year'>('month')
const waitingFor = ref<string | null>(null)
const base = computed(() => `/api/v1/containers/${props.containerId}`)

async function load() {
  try { billing.value = await api<ContainerBilling>(`${base.value}/billing`) } catch { billing.value = null }
}
onMounted(load)

const subscribed = computed(() => !!billing.value?.status)
const options = computed(() => (billing.value?.available ?? []).filter(p => p.code === 'free' || p.prices[interval.value]))

function isCurrent(p: BillingPlanOption) {
  const b = billing.value
  return !!b && b.plan.code === p.code && (p.code === 'free' || b.interval === interval.value)
}
function priceLabel(p: BillingPlanOption) {
  if (p.code === 'free') return 'Free'
  const price = p.prices[interval.value]
  return price ? `${fmtMoney(price.amount_cents)} / ${interval.value === 'month' ? 'month' : 'year'}` : '—'
}

function message(e: unknown) {
  const err = toApiError(e)
  return Object.values(err.errors)[0]?.[0] ?? err.message
}

async function choose(p: BillingPlanOption) {
  if (!billing.value || isCurrent(p)) return
  busy.value = true
  try {
    if (!subscribed.value) {
      const params = await api<CheckoutParams>(`${base.value}/checkout`, { method: 'POST', body: { plan: p.code, interval: interval.value } })
      pickerOpen.value = false
      if (await openCheckout(params) === 'completed') await waitForPlan(p.code)
      return
    }
    const toFree = p.code === 'free'
    if (!confirm(toFree
      ? 'Move to Free? Your subscription is canceled at the end of the period you paid for; until then the plan stays as it is.'
      : `Switch to ${p.name} (${interval.value === 'month' ? 'monthly' : 'annual'})? Upgrades start now and you pay the difference for the rest of this period; downgrades start at your next bill.`)) return
    billing.value = await api<ContainerBilling>(`${base.value}/change-plan`, { method: 'POST', body: { plan: p.code, interval: toFree ? null : interval.value } })
    pickerOpen.value = false
    toast.ok(billing.value.scheduled ? `${p.name} starts at your next bill` : toFree ? 'Subscription ends at the period end' : `Now on ${p.name}`)
    emit('changed')
  } catch (e) { toast.bad(message(e)) } finally { busy.value = false }
}

/** After checkout the plan arrives by webhook: poll for up to a minute. */
async function waitForPlan(code: string) {
  waitingFor.value = code
  for (let i = 0; i < 20; i++) {
    await new Promise(r => setTimeout(r, 3000))
    await load()
    if (billing.value?.plan.code === code) {
      waitingFor.value = null
      toast.ok(`Now on ${billing.value.plan.name}`)
      emit('changed')
      return
    }
  }
}

async function post(path: string, done: string) {
  busy.value = true
  try {
    billing.value = await api<ContainerBilling>(`${base.value}/${path}`, { method: 'POST' })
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

function openPicker() {
  interval.value = billing.value?.interval ?? 'month'
  pickerOpen.value = true
}
</script>

<template>
  <div class="card p-5">
    <div class="flex items-baseline justify-between gap-2">
      <h2 class="font-display font-semibold">Plan</h2>
      <span v-if="billing?.interval" class="text-xs text-faint">{{ billing.interval === 'month' ? 'Monthly' : 'Annual' }}</span>
    </div>
    <div v-if="!billing" class="mt-3 h-10 animate-pulse rounded bg-surface-2" />
    <template v-else>
      <p class="mt-2 text-lg font-semibold text-signal">{{ billing.plan.name }}</p>
      <AppUsageMeter v-if="usage" class="mt-3" :usage="usage" />

      <p v-if="billing.past_due" class="mt-3 rounded-lg bg-bad/10 px-3 py-2 text-xs text-bad">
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
        <div v-if="billing.cancel_at" class="flex justify-between gap-2">
          <dt class="text-muted">Ends</dt>
          <dd class="text-warn">{{ fmtDate(billing.cancel_at) }}, then Free</dd>
        </div>
        <div v-if="billing.comped" class="flex justify-between gap-2">
          <dt class="text-muted">Complimentary</dt>
          <dd>{{ billing.comped_until ? `until ${fmtDate(billing.comped_until)}` : 'no end date' }}</dd>
        </div>
      </dl>

      <div v-if="billing.can_manage" class="mt-4 grid gap-2">
        <button class="btn-primary w-full" :disabled="busy" @click="openPicker">{{ subscribed ? 'Change plan' : 'Upgrade' }}</button>
        <div v-if="subscribed" class="flex gap-2">
          <button class="btn-ghost flex-1 text-xs" :disabled="busy" @click="updateCard">Update card</button>
          <button v-if="billing.cancel_at" class="btn-ghost flex-1 text-xs" :disabled="busy" @click="post('resume-subscription', 'Cancellation undone')">Undo cancel</button>
          <button v-else class="btn-ghost flex-1 text-xs" :disabled="busy" @click="cancelOpen = true">Cancel</button>
        </div>
      </div>
      <p v-else class="mt-3 text-xs text-faint">Owners and billing members can change the plan.</p>
    </template>

    <UiModal v-model="pickerOpen" title="Choose a plan" wide>
      <div class="flex justify-center">
        <div class="inline-flex rounded-full bg-surface-2 p-1 text-sm" role="radiogroup" aria-label="Billing interval">
          <button v-for="i in (['month', 'year'] as const)" :key="i" type="button" role="radio" :aria-checked="interval === i"
            class="rounded-full px-4 py-1.5" :class="interval === i ? 'bg-signal text-ink' : 'text-muted'" @click="interval = i">
            {{ i === 'month' ? 'Monthly' : 'Annual' }}
          </button>
        </div>
      </div>
      <div class="mt-5 grid gap-3 sm:grid-cols-3">
        <div v-for="p in options" :key="p.code" class="flex flex-col rounded-xl border p-4" :class="isCurrent(p) ? 'border-signal' : 'border-line'">
          <p class="font-semibold">{{ p.name }}</p>
          <p class="mt-1 text-sm text-muted">{{ priceLabel(p) }}</p>
          <ul class="mt-3 flex-1 space-y-1 text-xs text-muted">
            <li>{{ fmtNumber(p.request_limit) }} requests / month</li>
            <li>{{ p.domain_limit }} custom domain{{ p.domain_limit === 1 ? '' : 's' }}</li>
          </ul>
          <button class="mt-4" :class="isCurrent(p) ? 'btn-ghost' : 'btn-primary'" :disabled="busy || isCurrent(p) || (!subscribed && p.code === 'free')" @click="choose(p)">
            {{ isCurrent(p) ? 'Current plan' : !subscribed && p.code === 'free' ? '—' : 'Choose' }}
          </button>
        </div>
      </div>
      <p class="mt-4 text-center text-xs text-faint">Prices in USD. Tax is added at checkout where it applies. Payments are handled by Paddle.</p>
    </UiModal>

    <UiModal v-model="cancelOpen" title="Cancel subscription">
      <p class="text-sm text-muted">The plan stays until {{ billing?.next_billed_at ? fmtDate(billing.next_billed_at) : 'the end of the period' }}, then the container moves to Free. If it is over Free's limits then, it may be blocked until you upgrade again. Nothing is deleted.</p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn-ghost" @click="cancelOpen = false">Keep subscription</button>
        <button class="btn-danger" :disabled="busy" @click="post('cancel', 'Subscription ends at the period end')">Cancel at period end</button>
      </div>
    </UiModal>
  </div>
</template>
