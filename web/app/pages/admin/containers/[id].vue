<script setup lang="ts">
import type { AdminContainer } from '~/utils/admin-types'
import type { Plan } from '~/utils/types'

definePageMeta({ layout: 'admin', middleware: 'admin' })

const route = useRoute()
const toast = useToast()
const c = ref<AdminContainer | null>(null)
const error = ref('')
const busy = ref(false)
const disableOpen = ref(false)
const deleteOpen = ref(false)
const compOpen = ref(false)
const plans = ref<Plan[]>([])
const comp = reactive({ plan: 'pro', until: '' })
const compErrors = ref<Record<string, string[]>>({})
const limitsOpen = ref(false)
const limitsForm = reactive({ requests: '' as string | number, domains: '' as string | number })
const limitsErrors = ref<Record<string, string[]>>({})

const base = computed(() => `/api/v1/admin/containers/${route.params.id}`)
useSeoMeta({ title: () => `${c.value?.name ?? 'Container'} · Admin · Trackr` })

async function load() {
  try { c.value = (await api<{ data: AdminContainer }>(base.value)).data } catch (e) { error.value = toApiError(e).message }
}
onMounted(async () => {
  await load()
  plans.value = (await api<{ data: Plan[] }>('/api/v1/plans')).data
})

async function act(method: 'POST' | 'DELETE', path: string, body: Record<string, any> | null, done: string) {
  busy.value = true
  try {
    c.value = (await api<{ data: AdminContainer }>(`${base.value}${path}`, { method, body })).data
    toast.ok(done)
    return true
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
    return false
  } finally { busy.value = false }
}
async function disable(reason: string) {
  if (await act('POST', '/disable', { reason }, 'Container disabled')) disableOpen.value = false
}
async function saveComp() {
  compErrors.value = {}
  busy.value = true
  try {
    c.value = (await api<{ data: AdminContainer }>(`${base.value}/comp`, { method: 'POST', body: { plan: comp.plan, until: comp.until || null } })).data
    toast.ok('Complimentary plan set')
    compOpen.value = false
  } catch (e) { compErrors.value = toApiError(e).errors } finally { busy.value = false }
}
function openLimits() {
  limitsErrors.value = {}
  limitsForm.requests = c.value?.limit_overrides?.requests ?? ''
  limitsForm.domains = c.value?.limit_overrides?.domains ?? ''
  limitsOpen.value = true
}
// Empty means the plan's limit.
const orNull = (v: string | number) => (v === '' || v === null ? null : Number(v))
async function saveLimits(body?: { request_limit: number | null, domain_limit: number | null }) {
  limitsErrors.value = {}
  busy.value = true
  try {
    c.value = (await api<{ data: AdminContainer }>(`${base.value}/limits`, {
      method: 'PUT', body: body ?? { request_limit: orNull(limitsForm.requests), domain_limit: orNull(limitsForm.domains) },
    })).data
    toast.ok(c.value.limits?.custom ? 'Custom limits saved' : 'Back to the plan\'s limits')
    limitsOpen.value = false
  } catch (e) {
    limitsErrors.value = toApiError(e).errors
    if (!limitsOpen.value) toast.bad(toApiError(e).message)
  } finally { busy.value = false }
}
async function remove() {
  busy.value = true
  try {
    await api(base.value, { method: 'DELETE' })
    toast.ok('Container deleted')
    navigateTo('/admin/containers')
  } catch (e) { toast.bad(toApiError(e).message) } finally { busy.value = false }
}
const canPause = computed(() => ['running', 'error', 'provisioning'].includes(c.value?.status ?? ''))
const canResume = computed(() => ['paused', 'disabled'].includes(c.value?.status ?? ''))
</script>

<template>
  <div>
    <NuxtLink to="/admin/containers" class="text-sm text-muted hover:text-fg">← Containers</NuxtLink>
    <p v-if="error" class="mt-6 text-sm text-bad">{{ error }}</p>
    <div v-else-if="!c" class="card mt-6 h-48 animate-pulse" />
    <template v-else>
      <AdminPageHeader class="mt-3" :title="c.name" :subtitle="`${c.public_id} · ${c.region?.name}`" eyebrow="Container">
        <template #actions>
          <button v-if="canPause" class="btn-ghost" :disabled="busy" @click="act('POST', '/pause', null, 'Container paused')">Pause</button>
          <button v-if="canResume" class="btn-primary" :disabled="busy" @click="act('POST', '/resume', null, 'Container resumed')">Resume</button>
          <button v-if="c.status !== 'disabled'" class="btn-danger" :disabled="busy" @click="disableOpen = true">Disable</button>
          <button class="btn-ghost text-bad" :disabled="busy" @click="deleteOpen = true">Delete</button>
        </template>
      </AdminPageHeader>

      <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="card p-6 text-sm">
          <h2 class="font-display text-lg font-semibold">Status</h2>
          <dl class="mt-4 space-y-3">
            <div class="flex justify-between gap-3"><dt class="text-muted">Status</dt><dd><UiStatusBadge :status="c.status" /></dd></div>
            <div v-if="c.status_reason" class="flex justify-between gap-3"><dt class="text-muted">Reason</dt><dd class="text-right">{{ c.status_reason }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Customer</dt><dd><NuxtLink :to="`/admin/customers/${c.workspace?.id}`" class="hover:text-signal">{{ c.workspace?.name }}</NuxtLink></dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">GTM container</dt><dd class="mono text-xs">{{ c.gtm_container_id ?? 'Not set' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Server URL</dt><dd class="mono truncate text-xs">{{ c.server_url }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Usage limit</dt><dd>{{ c.limit_state }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Created</dt><dd>{{ fmtDate(c.created_at) }}</dd></div>
          </dl>
        </section>

        <section class="card p-6 text-sm">
          <h2 class="font-display text-lg font-semibold">Plan</h2>
          <p class="mt-4 text-2xl font-semibold">{{ c.plan?.name }}</p>
          <AppUsageMeter v-if="c.usage" class="mt-3" :usage="c.usage" />
          <p v-else class="text-muted">{{ fmtNumber(c.period_requests) }} of {{ fmtNumber(c.plan?.request_limit ?? 0) }} requests this period</p>
          <div class="mt-4 rounded-lg border border-line p-3" data-testid="container-limits">
            <div class="flex items-center justify-between gap-3">
              <p class="font-medium">Limits <span v-if="c.limits?.custom" class="ml-1 rounded bg-signal/15 px-1.5 py-0.5 text-xs font-medium text-signal">Custom</span></p>
              <div class="flex gap-2">
                <button class="btn-ghost text-xs" :disabled="busy" @click="openLimits">{{ c.limits?.custom ? 'Change' : 'Set custom limits' }}</button>
                <button v-if="c.limits?.custom" class="btn-ghost text-xs" :disabled="busy" @click="saveLimits({ request_limit: null, domain_limit: null })">Use plan limits</button>
              </div>
            </div>
            <dl class="mt-2 space-y-1 text-xs">
              <div class="flex justify-between gap-3">
                <dt class="text-muted">Requests / month</dt>
                <dd>{{ fmtNumber(c.limits?.requests ?? c.plan?.request_limit ?? 0) }}<span v-if="c.limit_overrides?.requests != null" class="text-muted"> (plan {{ fmtNumber(c.plan?.request_limit ?? 0) }})</span></dd>
              </div>
              <div class="flex justify-between gap-3">
                <dt class="text-muted">Custom domains</dt>
                <dd>{{ c.limits?.domains ?? c.plan?.domain_limit }}<span v-if="c.limit_overrides?.domains != null" class="text-muted"> (plan {{ c.plan?.domain_limit }})</span></dd>
              </div>
            </dl>
          </div>
          <p v-if="c.comp" class="mt-3 rounded-lg bg-server/10 px-3 py-2 text-server">
            Complimentary {{ c.comp.plan }}{{ c.comp.until ? ` until ${fmtDate(c.comp.until)}` : ', no end date' }}
          </p>
          <div v-if="c.subscription" class="mt-4 rounded-lg border border-line p-3">
            <p>
              Paddle subscription <span class="mono text-xs">{{ c.subscription.paddle_id }}</span> · {{ c.subscription.status.replace('_', ' ') }}
              <template v-if="c.subscription.interval"> · {{ fmtMoney(c.subscription.amount_cents) }} / {{ c.subscription.interval }}</template>
            </p>
            <p v-if="c.subscription.next_billed_at" class="text-xs text-muted">Next bill {{ fmtDate(c.subscription.next_billed_at) }}</p>
            <p v-if="c.subscription.scheduled" class="text-xs text-muted">Moving to {{ c.subscription.scheduled.plan.name }} on {{ fmtDate(c.subscription.scheduled.at) }}</p>
            <AdminSubscriptionActions class="mt-3" :sub="c.subscription" @updated="load" />
          </div>
          <div v-if="!c.subscription || !['active', 'trialing', 'past_due', 'paused'].includes(c.subscription.status)" class="mt-5 flex flex-wrap gap-2">
            <button class="btn-ghost" :disabled="busy" @click="compOpen = true">{{ c.comp ? 'Change complimentary plan' : 'Give a complimentary plan' }}</button>
            <button v-if="c.comp" class="btn-ghost" :disabled="busy" @click="act('DELETE', '/comp', null, 'Back on Free')">End complimentary plan</button>
          </div>
        </section>
      </div>

      <section class="card mt-6 overflow-hidden">
        <h2 class="border-b border-line px-6 py-4 font-display text-lg font-semibold">Domains</h2>
        <ul class="divide-y divide-line/60 text-sm">
          <li v-for="d in c.domains" :key="d.id" class="flex items-center justify-between gap-3 px-6 py-3">
            <span class="mono text-xs">{{ d.host }}</span>
            <UiStatusBadge :status="d.status" />
          </li>
        </ul>
      </section>
    </template>

    <AdminReasonModal v-model="disableOpen" title="Disable container" confirm-label="Disable" danger require-reason :busy="busy"
      description="Stops its sGTM. The gateway answers its hosts with 410, and the customer sees your reason." @confirm="disable" />
    <AdminReasonModal v-model="deleteOpen" title="Delete container" confirm-label="Delete" danger :busy="busy"
      description="Deletes the container and its domains. Its sGTM stops at once. If it has a paid subscription, billing stops now and the rest of the period is not refunded." @confirm="remove" />
    <UiModal v-model="limitsOpen" title="Custom limits">
      <form class="space-y-4" @submit.prevent="saveLimits()">
        <p class="text-sm text-muted">
          Limits for this container only, over its plan's. The plan and its price stay the same. Leave a field empty to use
          the plan's limit. Custom limits stay if the plan changes, until you clear them.
        </p>
        <UiField id="lim-req" label="Requests per month" :hint="`Plan: ${fmtNumber(c?.plan?.request_limit ?? 0)}`" :error="limitsErrors.request_limit">
          <input id="lim-req" v-model="limitsForm.requests" type="number" min="1" step="1" class="input mt-1.5 w-full" :placeholder="String(c?.plan?.request_limit ?? '')">
        </UiField>
        <UiField id="lim-dom" label="Custom domains" :hint="`Plan: ${c?.plan?.domain_limit ?? 0}`" :error="limitsErrors.domain_limit">
          <input id="lim-dom" v-model="limitsForm.domains" type="number" min="0" step="1" class="input mt-1.5 w-full" :placeholder="String(c?.plan?.domain_limit ?? '')">
        </UiField>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="limitsOpen = false">Cancel</button>
          <button class="btn-primary" :disabled="busy">Save limits</button>
        </div>
      </form>
    </UiModal>
    <UiModal v-model="compOpen" title="Complimentary plan">
      <form class="space-y-4" @submit.prevent="saveComp">
        <p class="text-sm text-muted">Any plan at no charge. When the end date passes, the container returns to Free.</p>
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
  </div>
</template>
