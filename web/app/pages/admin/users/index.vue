<script setup lang="ts">
import type { AdminUser } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Users · Admin · Trackr' })

const list = useAdminList<AdminUser>('/api/v1/admin/users', ['admin', 'disabled'])
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

const columns = [
  { key: 'name', label: 'Name' },
  { key: 'workspaces', label: 'Workspaces' },
  { key: 'two_factor_enabled', label: '2FA' },
  { key: 'last_login_at', label: 'Last sign-in' },
  { key: 'created_at', label: 'Joined', class: 'hidden md:table-cell' },
]
function toggle(key: 'admin' | 'disabled') {
  list.setQuery({ [key]: list.query.value[key] ? null : '1' })
}
</script>

<template>
  <div>
    <AdminPageHeader title="Users" subtitle="Everyone with a Trackr sign-in." />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-80" placeholder="Search name or email" aria-label="Search users">
      <button class="btn-ghost" :class="list.query.value.admin ? 'ring-1 ring-signal/50 text-fg' : ''" @click="toggle('admin')">Admins</button>
      <button class="btn-ghost" :class="list.query.value.disabled ? 'ring-1 ring-signal/50 text-fg' : ''" @click="toggle('disabled')">Disabled</button>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable
      class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value"
      empty="No users match." :row-to="(u) => `/admin/users/${u.id}`" @page="list.setPage"
    >
      <template #cell-name="{ row }">
        <p class="font-medium">
          {{ row.name }}
          <span v-if="row.is_admin" class="ml-1.5 rounded-full bg-warn/10 px-1.5 py-0.5 text-[10px] uppercase text-warn">Admin</span>
          <span v-if="row.disabled_at" class="ml-1.5 rounded-full bg-bad/10 px-1.5 py-0.5 text-[10px] uppercase text-bad">Disabled</span>
        </p>
        <p class="text-xs text-muted">{{ row.email }}</p>
      </template>
      <template #cell-workspaces="{ row }">
        <span class="text-muted">{{ row.workspaces?.map(w => w.name).join(', ') || '—' }}</span>
      </template>
      <template #cell-two_factor_enabled="{ row }">
        <span :class="row.two_factor_enabled ? 'text-ok' : 'text-faint'">{{ row.two_factor_enabled ? 'On' : 'Off' }}</span>
      </template>
      <template #cell-last_login_at="{ row }">{{ row.last_login_at ? timeAgo(row.last_login_at) : 'Never' }}</template>
      <template #cell-created_at="{ row }">{{ fmtDate(row.created_at) }}</template>
    </AdminTable>
  </div>
</template>
