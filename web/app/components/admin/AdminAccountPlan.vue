<script setup lang="ts">
import type { AdminCustomer } from '~/utils/admin-types'
import type { Plan } from '~/utils/types'

/** The customer's plan (it covers all their containers): a complimentary plan, a custom request pool and a custom container count. */
const props = defineProps<{ customer: AdminCustomer }>()
const emit = defineEmits<{ updated: [AdminCustomer] }>()

const toast = useToast()
const busy = ref(false)
const plans = ref<Plan[]>([])
const compOpen = ref(false)
const comp = reactive({ plan: 'pro', until: '' })
const compErrors = ref<Record<string, string[]>>({})
const limitOpen = ref(false)
const requests = ref<string | number>('')
const limitErrors = ref<Record<string, string[]>>({})
const countOpen = ref(false)
const count = ref<string | number>('')
const countErrors = ref<Record<string, string[]>>({})
const base = computed(() => `/api/v1/admin/customers/${props.customer.id}`)
const plan = computed(() => props.customer.plan)
const usage = computed(() => {
  const p = plan.value
  if (!p) return null
  const limit = p.limits.requests
  return { requests: p.usage.requests, limit, percent: limit > 0 ? Math.floor(p.usage.requests / limit * 100) : 0, state: p.usage.state, window_started_at: null, window_ends_at: p.usage.window_ends_at, grace_ends_at: null }
})
onMounted(async () => { plans.value = (await api<{ data: Plan[] }>('/api/v1/plans')).data })

async function send(method: 'POST' | 'PUT' | 'DELETE', path: string, body: Record<string, any> | null, done: string, errors?: Ref<Record<string, string[]>>) {
  if (errors) errors.value = {}
  busy.value = true
  try {
    emit('updated', (await api<{ data: AdminCustomer }>(`${base.value}${path}`, { method, body })).data)
    toast.ok(done)
    return true
  } catch (e) {
    const err = toApiError(e)
    if (errors && Object.keys(err.errors).length) errors.value = err.errors
    else toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
    return false
  } finally { busy.value = false }
}
async function saveComp() {
  if (await send('POST', '/comp', { plan: comp.plan, until: comp.until || null }, 'Complimentary plan set', compErrors)) compOpen.value = false
}
function openLimit() {
  limitErrors.value = {}
  requests.value = plan.value?.request_limit_override ?? ''
  limitOpen.value = true
}
async function saveLimit(value: number | null) {
  if (await send('PUT', '/limits', { request_limit: value }, value === null ? 'Back to the plan\'s requests' : 'Custom requests saved', limitErrors)) limitOpen.value = false
}
function openCount() {
  countErrors.value = {}
  count.value = plan.value?.container_limit_override ?? ''
  countOpen.value = true
}
async function saveCount(value: number | null) {
  if (await send('PUT', '/limits', { container_limit: value }, value === null ? 'Back to the plan\'s containers' : 'Custom container count saved', countErrors)) countOpen.value = false
}
const paying = computed(() => (props.customer.billing?.active_subscriptions ?? 0) > 0)
</script>

<template>
  <section v-if="plan" class="card mt-6 p-6 text-sm" data-testid="account-plan">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 class="font-display text-lg font-semibold">Plan</h2>
      <span class="text-xs text-muted">Covers all {{ customer.containers?.length ?? 0 }} of this customer's containers</span>
    </div>
    <p class="mt-3 text-2xl font-semibold">{{ plan.name }}</p>
    <p class="mt-1 text-xs text-muted">
      {{ customer.containers?.length ?? 0 }} of {{ plan.limits.containers ?? '∞' }} containers ·
      {{ plan.limits.domains_per_container }} custom domain{{ plan.limits.domains_per_container === 1 ? '' : 's' }} per container
    </p>
    <p v-if="plan.past_due" class="mt-3 rounded-lg bg-bad/10 px-3 py-2 text-bad">The last payment failed.</p>
    <p v-if="plan.comp" class="mt-3 rounded-lg bg-server/10 px-3 py-2 text-server">
      Complimentary {{ plan.comp.plan }}{{ plan.comp.until ? ` until ${fmtDate(plan.comp.until)}` : ', no end date' }}
    </p>
    <AppUsageMeter v-if="usage" class="mt-3" :usage="usage" />

    <div class="mt-4 flex items-center justify-between gap-3 rounded-lg border border-line p-3">
      <p>
        <span class="font-medium">Requests / month</span>
        <span v-if="plan.request_limit_override != null" class="ml-1 rounded bg-signal/15 px-1.5 py-0.5 text-xs font-medium text-signal">Custom</span>
        <span class="ml-2">{{ fmtNumber(plan.limits.requests) }}</span>
        <span v-if="plan.request_limit_override != null" class="text-xs text-muted"> (plan {{ fmtNumber(plan.limits.plan_requests) }})</span>
      </p>
      <div class="flex gap-2">
        <button class="btn-ghost text-xs" :disabled="busy" @click="openLimit">{{ plan.request_limit_override != null ? 'Change' : 'Set custom requests' }}</button>
        <button v-if="plan.request_limit_override != null" class="btn-ghost text-xs" :disabled="busy" @click="saveLimit(null)">Use plan limit</button>
      </div>
    </div>

    <div class="mt-2 flex items-center justify-between gap-3 rounded-lg border border-line p-3" data-testid="container-count">
      <p>
        <span class="font-medium">Containers</span>
        <span v-if="plan.container_limit_override != null" class="ml-1 rounded bg-signal/15 px-1.5 py-0.5 text-xs font-medium text-signal">Custom</span>
        <span class="ml-2">{{ customer.containers?.length ?? 0 }} of {{ plan.limits.containers ?? '∞' }}</span>
        <span v-if="plan.container_limit_override != null" class="text-xs text-muted"> (plan {{ plan.limits.plan_containers ?? '∞' }})</span>
      </p>
      <div class="flex gap-2">
        <button class="btn-ghost text-xs" :disabled="busy" @click="openCount">{{ plan.container_limit_override != null ? 'Change' : 'Set custom containers' }}</button>
        <button v-if="plan.container_limit_override != null" class="btn-ghost text-xs" :disabled="busy" @click="saveCount(null)">Use plan count</button>
      </div>
    </div>

    <div v-if="!paying" class="mt-5 flex flex-wrap gap-2">
      <button class="btn-ghost" :disabled="busy" @click="compOpen = true">{{ plan.comp ? 'Change complimentary plan' : 'Give a complimentary plan' }}</button>
      <button v-if="plan.comp" class="btn-ghost" :disabled="busy" @click="send('DELETE', '/comp', null, 'Complimentary plan ended')">End complimentary plan</button>
    </div>
    <p v-else class="mt-5 text-xs text-muted">This customer pays for a subscription. Cancel it before giving a complimentary plan.</p>

    <UiModal v-model="compOpen" title="Complimentary plan">
      <form class="space-y-4" @submit.prevent="saveComp">
        <p class="text-sm text-muted">Any plan at no charge, for all of this customer's containers. When the end date passes, the account returns to Free.</p>
        <UiField id="comp-plan" label="Plan" :error="compErrors.plan">
          <select id="comp-plan" v-model="comp.plan" class="input mt-1.5 w-full">
            <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
          </select>
        </UiField>
        <UiField id="comp-until" label="Ends on (optional)" :error="compErrors.until">
          <input id="comp-until" v-model="comp.until" type="date" class="input mt-1.5 w-full">
        </UiField>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="compOpen = false">Cancel</button>
          <button class="btn-primary" :disabled="busy">Save</button>
        </div>
      </form>
    </UiModal>

    <UiModal v-model="limitOpen" title="Custom requests">
      <form class="space-y-4" @submit.prevent="saveLimit(requests === '' ? null : Number(requests))">
        <p class="text-sm text-muted">
          Monthly requests for this customer, shared by all their containers. The plan and its price stay the same.
          Leave it empty to use the plan's limit. It stays if the plan changes, until you clear it.
        </p>
        <UiField id="lim-req" label="Requests per month" :hint="`Plan: ${fmtNumber(plan.limits.plan_requests)}`" :error="limitErrors.request_limit">
          <input id="lim-req" v-model="requests" type="number" min="1" step="1" class="input mt-1.5 w-full" :placeholder="String(plan.limits.plan_requests)">
        </UiField>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="limitOpen = false">Cancel</button>
          <button class="btn-primary" :disabled="busy">Save</button>
        </div>
      </form>
    </UiModal>

    <UiModal v-model="countOpen" title="Custom containers">
      <form class="space-y-4" @submit.prevent="saveCount(count === '' ? null : Number(count))">
        <p class="text-sm text-muted">
          How many containers this customer may have. The plan, its price and its monthly requests stay the same.
          Leave it empty to use the plan's count. It stays if the plan changes, until you clear it.
          A lower number removes nothing: it only stops new containers.
        </p>
        <UiField id="lim-containers" label="Containers" :hint="`Plan: ${plan.limits.plan_containers ?? 'no limit'}`" :error="countErrors.container_limit">
          <input id="lim-containers" v-model="count" type="number" min="1" max="1000" step="1" class="input mt-1.5 w-full" :placeholder="String(plan.limits.plan_containers ?? '')">
        </UiField>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="countOpen = false">Cancel</button>
          <button class="btn-primary" :disabled="busy">Save</button>
        </div>
      </form>
    </UiModal>
  </section>
</template>
