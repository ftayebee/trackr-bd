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
  { key: 'actions', label: '', class: 'w-12 text-right' },
]

const toast = useToast()
const busy = ref(false)
const ITEM = 'block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-surface-2'
/** The workspace this person owns, where the customer actions (and Delete) live. */
const owned = (u: AdminUser) => u.workspaces?.find(w => w.role === 'owner')
async function send(u: AdminUser, path: string, done: string) {
  busy.value = true
  try {
    await api(`/api/v1/admin/users/${u.id}/${path}`, { method: 'POST' })
    toast.ok(done)
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  } finally { busy.value = false }
}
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
        <p class="text-xs text-muted">
          {{ row.email }}
          <span v-if="!row.email_verified" class="ml-1 rounded-full bg-warn/10 px-1.5 py-0.5 text-[10px] uppercase text-warn">Unverified</span>
        </p>
      </template>
      <template #cell-workspaces="{ row }">
        <span class="text-muted">{{ row.workspaces?.map(w => w.name).join(', ') || '—' }}</span>
      </template>
      <template #cell-two_factor_enabled="{ row }">
        <span :class="row.two_factor_enabled ? 'text-ok' : 'text-faint'">{{ row.two_factor_enabled ? 'On' : 'Off' }}</span>
      </template>
      <template #cell-last_login_at="{ row }">{{ row.last_login_at ? timeAgo(row.last_login_at) : 'Never' }}</template>
      <template #cell-created_at="{ row }">{{ fmtDate(row.created_at) }}</template>
      <template #cell-actions="{ row }">
        <AdminRowMenu v-slot="{ close }" :label="`Actions for ${row.name}`">
          <button v-if="!row.email_verified" :class="ITEM" role="menuitem" :disabled="busy" @click="close(); send(row, 'verification-email', 'Verification email sent')">Resend verification email</button>
          <button :class="ITEM" role="menuitem" :disabled="busy" @click="close(); send(row, 'password-reset', 'Password reset email sent')">Send password reset</button>
          <NuxtLink :to="`/admin/users/${row.id}`" :class="ITEM" role="menuitem" @click="close">Open user</NuxtLink>
          <template v-if="owned(row)">
            <NuxtLink :to="`/admin/customers/${owned(row)!.id}`" :class="ITEM" role="menuitem" @click="close">Open customer</NuxtLink>
            <NuxtLink :to="`/admin/customers/${owned(row)!.id}?delete=1`" :class="[ITEM, 'text-bad']" role="menuitem" @click="close">Delete customer…</NuxtLink>
          </template>
        </AdminRowMenu>
      </template>
    </AdminTable>
  </div>
</template>
