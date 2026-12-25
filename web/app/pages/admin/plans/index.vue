<script setup lang="ts">
import type { AdminPlan } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Plans · Admin · Trackr' })

const toast = useToast()
const plans = ref<AdminPlan[] | null>(null)
const syncing = ref(false)
const createOpen = ref(useRoute().query.new === '1')
const form = reactive({ code: '', name: '', request_limit: 1000000, domain_limit: 5, container_limit: 3 as number | string, log_retention_days: 7, replicas: 2 })
const errors = ref<Record<string, string[]>>({})

async function load() { plans.value = (await api<{ data: AdminPlan[] }>('/api/v1/admin/plans')).data }
onMounted(load)

async function syncAll() {
  syncing.value = true
  try {
    plans.value = (await api<{ data: AdminPlan[] }>('/api/v1/admin/plans/sync', { method: 'POST' })).data
    const failed = plans.value.filter(p => p.paddle_sync_error)
    failed.length ? toast.bad(`${failed.length} plan(s) failed to sync`) : toast.ok('Plans synced with Paddle')
  } catch (e) { toast.bad(toApiError(e).message) } finally { syncing.value = false }
}
async function create() {
  errors.value = {}
  try {
    const res = await api<{ data: AdminPlan }>('/api/v1/admin/plans', { method: 'POST', body: form })
    navigateTo(`/admin/plans/${res.data.id}`)
  } catch (e) { errors.value = toApiError(e).errors }
}
const paddleActive = computed(() => !!plans.value?.some(p => p.paddle_active))
const usd = computed(() => !!plans.value?.some(p => p.usd_enabled))
const columns = computed(() => [
  { key: 'name', label: 'Plan' },
  { key: 'limits', label: 'Limits' },
  { key: 'bdt', label: 'Taka / month' },
  ...(usd.value ? [{ key: 'month', label: 'USD / month' }, { key: 'year', label: 'USD / year' }] : []),
  { key: 'containers_count', label: 'Containers' },
  ...(paddleActive.value ? [{ key: 'sync', label: 'Paddle' }] : []),
])
</script>

<template>
  <div>
    <AdminPageHeader title="Plans" subtitle="Limits, features and prices. Price changes apply to new subscriptions only.">
      <template #actions>
        <button v-if="paddleActive" class="btn-ghost" :disabled="syncing" @click="syncAll">{{ syncing ? 'Syncing…' : 'Sync with Paddle' }}</button>
        <button class="btn-primary" @click="createOpen = true">New plan</button>
      </template>
    </AdminPageHeader>

    <AdminTable class="mt-6" :columns="columns" :rows="plans ?? []" :loading="!plans" :row-to="(p) => `/admin/plans/${p.id}`">
      <template #cell-name="{ row }">
        <p class="font-medium">
          {{ row.name }}
          <span v-if="row.retired" class="ml-1.5 rounded-full bg-surface-2 px-1.5 py-0.5 text-[10px] uppercase text-muted">Retired</span>
          <span v-else-if="!row.public" class="ml-1.5 rounded-full bg-surface-2 px-1.5 py-0.5 text-[10px] uppercase text-muted">Hidden</span>
        </p>
        <p class="mono text-xs text-muted">{{ row.code }}</p>
      </template>
      <template #cell-limits="{ row }">
        <span class="text-muted">{{ fmtNumber(row.request_limit) }} req · {{ row.container_limit ?? '∞' }} containers · {{ row.domain_limit }} domains</span>
      </template>
      <template #cell-bdt="{ row }">{{ fmtMinor(row.price_bdt_month, 'BDT') }}</template>
      <template #cell-month="{ row }">{{ fmtMoney(row.prices.month?.amount_cents) }}</template>
      <template #cell-year="{ row }">{{ fmtMoney(row.prices.year?.amount_cents) }}</template>
      <template #cell-sync="{ row }">
        <span v-if="row.paddle_sync_error" class="text-bad" :title="row.paddle_sync_error">Sync failed</span>
        <span v-else-if="row.code === 'free'" class="text-faint">Not billed</span>
        <span v-else-if="row.paddle_product_id" class="text-ok">Synced</span>
        <span v-else class="text-faint">Not synced</span>
      </template>
    </AdminTable>

    <UiModal v-model="createOpen" title="New plan">
      <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="create">
        <UiField id="p-code" label="Code" hint="Lowercase, fixed for good." :error="errors.code"><input id="p-code" v-model="form.code" class="input mono mt-1.5 w-full" placeholder="agency"></UiField>
        <UiField id="p-name" label="Name" :error="errors.name"><input id="p-name" v-model="form.name" class="input mt-1.5 w-full" placeholder="Agency"></UiField>
        <UiField id="p-req" label="Requests per month" :error="errors.request_limit"><input id="p-req" v-model.number="form.request_limit" type="number" class="input mt-1.5 w-full"></UiField>
        <UiField id="p-dom" label="Custom domains" :error="errors.domain_limit"><input id="p-dom" v-model.number="form.domain_limit" type="number" class="input mt-1.5 w-full"></UiField>
        <UiField id="p-cont" label="Containers" hint="Per account. Empty: unlimited." :error="errors.container_limit"><input id="p-cont" v-model="form.container_limit" type="number" min="1" class="input mt-1.5 w-full"></UiField>
        <UiField id="p-logs" label="Log retention (days)" :error="errors.log_retention_days"><input id="p-logs" v-model.number="form.log_retention_days" type="number" class="input mt-1.5 w-full"></UiField>
        <UiField id="p-rep" label="Replicas" :error="errors.replicas"><input id="p-rep" v-model.number="form.replicas" type="number" class="input mt-1.5 w-full"></UiField>
        <div class="flex justify-end gap-2 sm:col-span-2">
          <button type="button" class="btn-ghost" @click="createOpen = false">Cancel</button>
          <button class="btn-primary">Create plan</button>
        </div>
      </form>
    </UiModal>
  </div>
</template>
