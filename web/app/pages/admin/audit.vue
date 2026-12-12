<script setup lang="ts">
import type { AdminAuditEntry } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Audit log · Admin · Trackr' })

const list = useAdminList<AdminAuditEntry>('/api/v1/admin/audit', ['workspace', 'actor', 'action', 'from', 'to'])
const action = ref(list.query.value.action ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(action, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ action: v.trim() || null }), 300)
})
const filtered = computed(() => ['workspace', 'actor'].some(k => list.query.value[k]))

const columns = [
  { key: 'when', label: 'When' },
  { key: 'action', label: 'Action' },
  { key: 'actor', label: 'By' },
  { key: 'customer', label: 'Customer', class: 'hidden md:table-cell' },
  { key: 'details', label: 'Details', class: 'hidden lg:table-cell' },
]
function details(p: Record<string, any> | null): string {
  if (!p) return ''
  return Object.entries(p).filter(([k]) => k !== 'via').map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : v}`).join(' · ')
}
</script>

<template>
  <div>
    <AdminPageHeader title="Audit log" subtitle="Every customer and admin action, newest first. Admin actions are marked." />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="action" type="search" class="input w-full sm:w-64" placeholder="Action, e.g. container or plan.updated" aria-label="Filter by action">
      <label class="flex items-center gap-2 text-xs text-muted">From
        <input type="date" class="input w-auto" :value="list.query.value.from ?? ''" @change="list.setQuery({ from: ($event.target as HTMLInputElement).value || null })">
      </label>
      <label class="flex items-center gap-2 text-xs text-muted">To
        <input type="date" class="input w-auto" :value="list.query.value.to ?? ''" @change="list.setQuery({ to: ($event.target as HTMLInputElement).value || null })">
      </label>
      <button v-if="filtered" class="rounded-md px-2 py-1 text-xs text-muted hover:bg-surface-2 hover:text-fg" @click="list.setQuery({ workspace: null, actor: null })">Clear customer / person filter</button>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value" empty="No entries match." @page="list.setPage">
      <template #cell-when="{ row }">
        <span class="whitespace-nowrap text-xs text-muted" :title="row.created_at">{{ timeAgo(row.created_at) }}</span>
      </template>
      <template #cell-action="{ row }">
        <code class="text-xs">{{ row.action }}</code>
        <span v-if="row.properties?.via === 'admin'" class="ml-1.5 rounded bg-signal/10 px-1.5 py-0.5 text-[10px] font-medium uppercase text-signal">admin</span>
      </template>
      <template #cell-actor="{ row }">
        <button v-if="row.actor" class="hover:text-signal" :title="`Only actions by ${row.actor.name}`" @click="list.setQuery({ actor: String(row.actor.id) })">{{ row.actor.name }}</button>
        <span v-else class="text-faint">System</span>
      </template>
      <template #cell-customer="{ row }">
        <button v-if="row.workspace" class="hover:text-signal" :title="`Only ${row.workspace.name}`" @click="list.setQuery({ workspace: row.workspace.id })">{{ row.workspace.name }}</button>
        <span v-else class="text-faint">Platform</span>
      </template>
      <template #cell-details="{ row }">
        <span class="line-clamp-2 max-w-md text-xs text-muted">{{ details(row.properties) }}</span>
      </template>
    </AdminTable>
  </div>
</template>
