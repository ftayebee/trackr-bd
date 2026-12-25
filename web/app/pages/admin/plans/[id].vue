<script setup lang="ts">
import { PLAN_FEATURES, type AdminPlan } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })

const route = useRoute()
const toast = useToast()
const plan = ref<AdminPlan | null>(null)
const error = ref('')
const busy = ref(false)
const form = reactive({ name: '', request_limit: 0, domain_limit: 0, container_limit: '' as number | string, log_retention_days: 0, replicas: 1, public: true, sort: 0, features: [] as string[] })
const errors = ref<Record<string, string[]>>({})
const price = reactive({ month: '' as string, year: '' as string })
const priceErrors = ref<Record<string, string[]>>({})
const bdt = reactive({ month: '' as string })
const bdtErrors = ref<Record<string, string[]>>({})

const base = computed(() => `/api/v1/admin/plans/${route.params.id}`)
const offerOpen = ref(false)
async function withdraw(ws: { id: string, name: string }) {
  if (!confirm(`Stop offering ${plan.value?.name} to ${ws.name}? It leaves their plan picker; a container already on it keeps it.`)) return
  try {
    set((await api<{ data: AdminPlan }>(`${base.value}/offers/${ws.id}`, { method: 'DELETE' })).data)
    toast.ok('Offer withdrawn')
  } catch (e) { toast.bad(toApiError(e).message) }
}
useSeoMeta({ title: () => `${plan.value?.name ?? 'Plan'} · Admin · Trackr` })

function set(p: AdminPlan) {
  plan.value = p
  Object.assign(form, { name: p.name, request_limit: p.request_limit, domain_limit: p.domain_limit, container_limit: p.container_limit ?? '', log_retention_days: p.log_retention_days, replicas: p.replicas, public: p.public, sort: p.sort, features: [...p.features] })
  price.month = p.prices.month ? String(p.prices.month.amount_cents / 100) : ''
  price.year = p.prices.year ? String(p.prices.year.amount_cents / 100) : ''
  bdt.month = p.price_bdt_month !== null ? String(p.price_bdt_month / 100) : ''
}
onMounted(async () => {
  try { set((await api<{ data: AdminPlan }>(base.value)).data) } catch (e) { error.value = toApiError(e).message }
})

async function save() {
  errors.value = {}
  busy.value = true
  try {
    set((await api<{ data: AdminPlan }>(base.value, { method: 'PATCH', body: form })).data)
    toast.ok('Plan saved')
  } catch (e) { errors.value = toApiError(e).errors } finally { busy.value = false }
}
async function savePrice(interval: 'month' | 'year') {
  priceErrors.value = {}
  const raw = price[interval].trim()
  const cents = raw === '' ? null : Math.round(Number(raw) * 100)
  if (cents !== null && (Number.isNaN(cents) || cents < 0)) {
    priceErrors.value = { [interval]: ['Enter an amount in US dollars, or leave it empty.'] }
    return
  }
  const current = plan.value?.prices[interval]?.amount_cents ?? null
  if (cents === current) return
  if (current !== null && !confirm(`Change the ${interval === 'month' ? 'monthly' : 'annual'} price to ${fmtMoney(cents)}? Existing subscribers keep ${fmtMoney(current)}; new subscriptions get the new price.`)) return
  busy.value = true
  try {
    set((await api<{ data: AdminPlan }>(`${base.value}/prices/${interval}`, { method: 'PUT', body: { amount_cents: cents } })).data)
    toast.ok('Price saved')
  } catch (e) { priceErrors.value = { [interval]: Object.values(toApiError(e).errors)[0] ?? [toApiError(e).message] } } finally { busy.value = false }
}
async function saveBdt(interval: 'month') {
  bdtErrors.value = {}
  const raw = bdt[interval].trim()
  const poisha = raw === '' ? null : Math.round(Number(raw) * 100)
  if (poisha !== null && (Number.isNaN(poisha) || poisha < 0)) {
    bdtErrors.value = { [interval]: ['Enter an amount in taka, or leave it empty.'] }
    return
  }
  const field = 'price_bdt_month'
  if (poisha === (plan.value?.[field] ?? null)) return
  busy.value = true
  try {
    set((await api<{ data: AdminPlan }>(base.value, { method: 'PATCH', body: { [field]: poisha } })).data)
    toast.ok('Taka price saved')
  } catch (e) { bdtErrors.value = { [interval]: toApiError(e).errors[field] ?? [toApiError(e).message] } } finally { busy.value = false }
}
async function post(path: string, done: string) {
  busy.value = true
  try {
    set((await api<{ data: AdminPlan }>(`${base.value}${path}`, { method: 'POST' })).data)
    plan.value?.paddle_sync_error ? toast.bad(plan.value.paddle_sync_error) : toast.ok(done)
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  } finally { busy.value = false }
}
async function remove() {
  if (!confirm('Delete this plan? Only possible when no container has ever used it.')) return
  try {
    await api(base.value, { method: 'DELETE' })
    navigateTo('/admin/plans')
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  }
}
</script>

<template>
  <div>
    <NuxtLink to="/admin/plans" class="text-sm text-muted hover:text-fg">← Plans</NuxtLink>
    <p v-if="error" class="mt-6 text-sm text-bad">{{ error }}</p>
    <div v-else-if="!plan" class="card mt-6 h-48 animate-pulse" />
    <template v-else>
      <AdminPageHeader class="mt-3" :title="plan.name" :subtitle="`${plan.code} · ${plan.containers_count ?? 0} container(s)`" eyebrow="Plan">
        <template #actions>
          <button v-if="plan.paddle_active" class="btn-ghost" :disabled="busy" @click="post('/sync', 'Synced with Paddle')">Sync with Paddle</button>
          <button v-if="plan.retired" class="btn-ghost" :disabled="busy" @click="post('/unretire', 'Plan available again')">Unretire</button>
          <button v-else class="btn-ghost" :disabled="busy" @click="post('/retire', 'Plan retired')">Retire</button>
          <button class="btn-ghost text-bad" :disabled="busy" @click="remove">Delete</button>
        </template>
      </AdminPageHeader>

      <p v-if="plan.paddle_active && plan.paddle_sync_error" class="mt-6 rounded-lg bg-bad/10 px-4 py-3 text-sm text-bad">Paddle sync failed: {{ plan.paddle_sync_error }}</p>
      <p v-if="plan.retired" class="mt-6 rounded-lg bg-surface-2 px-4 py-3 text-sm text-muted">Retired {{ fmtDate(plan.retired_at) }}. Existing accounts keep it; nobody new can choose it.</p>

      <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_340px]">
        <section class="card p-6">
          <h2 class="font-display text-lg font-semibold">Limits and features</h2>
          <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <UiField id="p-name" label="Name" :error="errors.name"><input id="p-name" v-model="form.name" class="input mt-1.5 w-full"></UiField>
            <UiField id="p-sort" label="Order on pricing" :error="errors.sort"><input id="p-sort" v-model.number="form.sort" type="number" class="input mt-1.5 w-full"></UiField>
            <UiField id="p-req" label="Requests per month" :error="errors.request_limit"><input id="p-req" v-model.number="form.request_limit" type="number" class="input mt-1.5 w-full"></UiField>
            <UiField id="p-dom" label="Custom domains" :error="errors.domain_limit"><input id="p-dom" v-model.number="form.domain_limit" type="number" class="input mt-1.5 w-full"></UiField>
            <UiField id="p-cont" label="Containers" hint="Per account. Empty: unlimited." :error="errors.container_limit"><input id="p-cont" v-model="form.container_limit" type="number" min="1" class="input mt-1.5 w-full"></UiField>
            <UiField id="p-logs" label="Log retention (days)" :error="errors.log_retention_days"><input id="p-logs" v-model.number="form.log_retention_days" type="number" class="input mt-1.5 w-full"></UiField>
            <UiField id="p-rep" label="Replicas" :error="errors.replicas"><input id="p-rep" v-model.number="form.replicas" type="number" class="input mt-1.5 w-full"></UiField>
            <fieldset class="sm:col-span-2">
              <legend class="label">Features</legend>
              <div class="mt-2 grid gap-2 sm:grid-cols-3">
                <label v-for="(label, key) in PLAN_FEATURES" :key="key" class="flex items-center gap-2 text-sm">
                  <input v-model="form.features" type="checkbox" :value="key" class="h-4 w-4 accent-[var(--color-signal)]"> {{ label }}
                </label>
              </div>
            </fieldset>
            <label class="flex items-center gap-2 text-sm sm:col-span-2">
              <input v-model="form.public" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]"> Show on the pricing page and in plan pickers
            </label>
            <div class="sm:col-span-2"><button class="btn-primary" :disabled="busy">Save plan</button></div>
          </form>
        </section>

        <section v-if="plan.code !== 'free'" class="card p-6 lg:col-span-2" data-testid="plan-offers">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="font-display text-lg font-semibold">Offered to customers</h2>
              <p class="mt-1 max-w-2xl text-sm text-muted">
                These customers see this plan in their plan picker and can buy it{{ plan.public ? '' : ', even though it is hidden from everyone else' }}.
                <template v-if="plan.public"> This plan is public, so everyone can already choose it: untick “Show on the pricing page” to make it a custom plan.</template>
              </p>
            </div>
            <button class="btn-primary" :disabled="plan.retired" @click="offerOpen = true">Offer to a customer</button>
          </div>
          <ul v-if="plan.offered_to?.length" class="mt-4 divide-y divide-line rounded-xl border border-line">
            <li v-for="w in plan.offered_to" :key="w.id" class="flex items-center justify-between gap-3 px-4 py-3 text-sm">
              <div>
                <NuxtLink :to="`/admin/customers/${w.id}`" class="font-medium hover:text-signal">{{ w.name }}</NuxtLink>
                <p class="text-xs text-muted">{{ w.owner_email }} · offered {{ fmtDate(w.offered_at) }}</p>
              </div>
              <button class="btn-ghost px-2.5 py-1 text-xs text-bad" @click="withdraw(w)">Withdraw</button>
            </li>
          </ul>
          <p v-else class="mt-4 text-sm text-muted">Not offered to anyone yet.</p>
        </section>

        <section v-if="plan.usd_enabled" class="card p-6">
          <h2 class="font-display text-lg font-semibold">Prices (USD)</h2>
          <p class="mt-1 text-sm text-muted">Changes apply to new subscriptions. Existing subscribers keep their price.</p>
          <div v-if="plan.code === 'free'" class="mt-4 text-sm text-muted">The Free plan is never billed.</div>
          <div v-else class="mt-4 space-y-4">
            <UiField v-for="i in (['month', 'year'] as const)" :id="`price-${i}`" :key="i" :label="i === 'month' ? 'Monthly' : 'Annual'" :error="priceErrors[i]"
              :hint="!plan.prices[i] ? 'Empty = not offered' : !plan.paddle_active ? '' : plan.prices[i]!.price_id ? `Paddle price ${plan.prices[i]!.price_id}` : 'Not in Paddle yet'">
              <div class="mt-1.5 flex gap-2">
                <span class="grid place-items-center px-1 text-muted">$</span>
                <input :id="`price-${i}`" v-model="price[i]" inputmode="decimal" class="input w-full">
                <button class="btn-ghost" :disabled="busy" @click="savePrice(i)">Save</button>
              </div>
            </UiField>
          </div>
        </section>

        <section class="card p-6">
          <h2 class="font-display text-lg font-semibold">Prices (BDT)</h2>
          <p class="mt-1 text-sm text-muted">What bKash, SSLCommerz and EPS charge per month. 3-month, 6-month and yearly prices are this × months, less the discounts in <NuxtLink to="/admin/settings" class="text-signal hover:underline">Settings → Billing</NuxtLink>. A renewal invoice uses the price on the day it is issued.</p>
          <div v-if="plan.code === 'free'" class="mt-4 text-sm text-muted">The Free plan is never billed.</div>
          <div v-else class="mt-4 space-y-4">
            <UiField v-for="i in (['month'] as const)" :id="`bdt-${i}`" :key="i" label="Monthly" :error="bdtErrors[i]"
              hint="Empty = not offered in taka">
              <div class="mt-1.5 flex gap-2">
                <span class="grid place-items-center px-1 text-muted">৳</span>
                <input :id="`bdt-${i}`" v-model="bdt[i]" inputmode="decimal" class="input w-full">
                <button class="btn-ghost" :disabled="busy" @click="saveBdt(i)">Save</button>
              </div>
            </UiField>
          </div>
        </section>
      </div>
      <AdminOfferPlanModal v-model="offerOpen" :plan-id="plan.id" @offered="set" />
    </template>
  </div>
</template>
