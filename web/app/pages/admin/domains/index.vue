<script setup lang="ts">
import type { AdminDomain } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Domains · Admin · Trackr' })

const toast = useToast()
const list = useAdminList<AdminDomain>('/api/v1/admin/domains', ['status', 'failing'])
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})
const checking = ref<string | null>(null)
async function check(d: AdminDomain) {
  checking.value = d.id
  try {
    const res = await api<{ data: AdminDomain }>(`/api/v1/admin/domains/${d.id}/check`, { method: 'POST' })
    Object.assign(d, res.data)
    toast.ok(`${d.host}: ${res.data.status.replace('_', ' ')}`)
  } catch (e) { toast.bad(toApiError(e).message) } finally { checking.value = null }
}
const columns = [
  { key: 'host', label: 'Host' },
  { key: 'workspace', label: 'Customer' },
  { key: 'status', label: 'Status' },
  { key: 'last_checked_at', label: 'Last check', class: 'hidden md:table-cell' },
  { key: 'actions', label: '', class: 'text-right' },
]
</script>

<template>
  <div>
    <AdminPageHeader title="Domains" subtitle="Custom and built-in hosts, with their DNS and certificate state." />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-72" placeholder="Host" aria-label="Search domains">
      <button class="btn-ghost" :class="list.query.value.failing ? 'ring-1 ring-signal/50 text-fg' : ''" @click="list.setQuery({ failing: list.query.value.failing ? null : '1' })">Failing</button>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value" empty="No domains match." @page="list.setPage">
      <template #cell-host="{ row }">
        <p class="mono text-xs">{{ row.host }}</p>
        <p v-if="row.status_reason" class="mt-0.5 max-w-md text-xs text-muted">{{ row.status_reason }}</p>
      </template>
      <template #cell-workspace="{ row }">
        <NuxtLink v-if="row.workspace" :to="`/admin/customers/${row.workspace.id}`" class="hover:text-signal">{{ row.workspace.name }}</NuxtLink>
      </template>
      <template #cell-status="{ row }"><UiStatusBadge :status="row.status" /></template>
      <template #cell-last_checked_at="{ row }">{{ row.last_checked_at ? timeAgo(row.last_checked_at) : '—' }}</template>
      <template #cell-actions="{ row }">
        <button v-if="row.kind === 'custom'" class="btn-ghost" :disabled="checking === row.id" @click.stop="check(row)">
          {{ checking === row.id ? 'Checking…' : 'Check DNS now' }}
        </button>
      </template>
    </AdminTable>
  </div>
</template>
