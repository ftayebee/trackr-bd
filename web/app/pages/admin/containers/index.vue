<script setup lang="ts">
import type { AdminContainer } from '~/utils/admin-types'
import type { Plan, Region } from '~/utils/types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Containers · Admin · Trackr' })

const list = useAdminList<AdminContainer>('/api/v1/admin/containers', ['status', 'region', 'plan', 'limit'])
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

/** All of them: old containers are still in retired regions. */
const regions = ref<Region[]>([])
const plans = ref<Plan[]>([])
onMounted(async () => {
  const [r, p] = await Promise.all([api<{ data: Region[] }>('/api/v1/admin/regions'), api<{ data: Plan[] }>('/api/v1/plans')])
  regions.value = r.data
  plans.value = p.data
})
const statuses = ['awaiting_config', 'provisioning', 'running', 'paused', 'disabled', 'error']
const columns = [
  { key: 'name', label: 'Container' },
  { key: 'workspace', label: 'Customer' },
  { key: 'status', label: 'Status' },
  { key: 'plan', label: 'Plan' },
  { key: 'region', label: 'Region', class: 'hidden md:table-cell' },
]
</script>

<template>
  <div>
    <AdminPageHeader title="Containers" subtitle="Every sGTM container on the platform." />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-72" placeholder="Name, container ID or GTM ID" aria-label="Search containers">
      <select class="input w-auto min-w-40" aria-label="Status" :value="list.query.value.status ?? ''" @change="list.setQuery({ status: ($event.target as HTMLSelectElement).value })">
        <option value="">Any status</option>
        <option v-for="s in statuses" :key="s" :value="s">{{ s.replace('_', ' ') }}</option>
      </select>
      <select class="input w-auto min-w-40" aria-label="Region" :value="list.query.value.region ?? ''" @change="list.setQuery({ region: ($event.target as HTMLSelectElement).value })">
        <option value="">Any region</option>
        <option v-for="r in regions" :key="r.code" :value="r.code">{{ r.name }}{{ r.active === false ? ' (retired)' : '' }}</option>
      </select>
      <label class="flex items-center gap-2 text-xs text-muted"><input type="checkbox" :checked="list.query.value.limit === 'over'" @change="list.setQuery({ limit: ($event.target as HTMLInputElement).checked ? 'over' : null })"> At or over limit</label>
      <select class="input w-auto min-w-40" aria-label="Plan" :value="list.query.value.plan ?? ''" @change="list.setQuery({ plan: ($event.target as HTMLSelectElement).value })">
        <option value="">Any plan</option>
        <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
      </select>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable
      class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value"
      empty="No containers match." :row-to="(c) => `/admin/containers/${c.id}`" @page="list.setPage"
    >
      <template #cell-name="{ row }">
        <p class="font-medium">{{ row.name }}</p>
        <p class="mono text-xs text-muted">{{ row.public_id }}<span v-if="row.gtm_container_id"> · {{ row.gtm_container_id }}</span></p>
      </template>
      <template #cell-workspace="{ row }">{{ row.workspace?.name }}</template>
      <template #cell-status="{ row }"><UiStatusBadge :status="row.status" /></template>
      <template #cell-plan="{ row }">
        {{ row.plan?.name }}
        <span v-if="row.comp" class="ml-1 text-[10px] uppercase text-server">comped</span>
      </template>
      <template #cell-region="{ row }">{{ row.region?.name }}</template>
    </AdminTable>
  </div>
</template>
