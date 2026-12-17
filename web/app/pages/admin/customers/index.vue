<script setup lang="ts">
import { MoreHorizontal } from 'lucide-vue-next'
import type { AdminCustomer } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Customers · Admin · Trackr' })

const list = useAdminList<AdminCustomer>('/api/v1/admin/customers', ['suspended'])
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

const columns = [
  { key: 'name', label: 'Customer' },
  { key: 'containers', label: 'Containers' },
  { key: 'mrr', label: 'MRR' },
  { key: 'members_count', label: 'Members', class: 'hidden md:table-cell' },
  { key: 'created_at', label: 'Since', class: 'hidden md:table-cell' },
  { key: 'actions', label: '', class: 'w-12 text-right' },
]

// Row menu: one open at a time, drawn above the page (the table's scroll box would clip it).
// Any click elsewhere, a scroll or a resize closes it.
const toast = useToast()
const menu = ref<{ row: AdminCustomer, top: number, right: number } | null>(null)
const busy = ref(false)
const closeMenu = () => { menu.value = null }
function toggleMenu(row: AdminCustomer, e: MouseEvent) {
  if (menu.value?.row.id === row.id) return closeMenu()
  const r = (e.currentTarget as HTMLElement).getBoundingClientRect()
  menu.value = { row, top: r.bottom + 4, right: window.innerWidth - r.right }
}
onMounted(() => {
  document.addEventListener('click', closeMenu)
  window.addEventListener('scroll', closeMenu, true)
  window.addEventListener('resize', closeMenu)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', closeMenu)
  window.removeEventListener('scroll', closeMenu, true)
  window.removeEventListener('resize', closeMenu)
})
async function ownerAction(c: AdminCustomer, path: string, done: string) {
  closeMenu()
  if (!c.owner) return
  busy.value = true
  try {
    await api(`/api/v1/admin/users/${c.owner.id}/${path}`, { method: 'POST' })
    toast.ok(done)
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  } finally { busy.value = false }
}
function total(c: AdminCustomer) {
  return Object.values(c.containers_by_status).reduce((a, b) => a + (b ?? 0), 0)
}
</script>

<template>
  <div>
    <AdminPageHeader title="Customers" subtitle="Every workspace, with its people, containers and billing." />

    <div class="mt-6 flex flex-wrap items-center gap-2">
      <input v-model="search" type="search" class="input w-full sm:w-96" placeholder="Name, owner email, container ID or domain" aria-label="Search customers">
      <button class="btn-ghost" :class="list.query.value.suspended ? 'ring-1 ring-signal/50 text-fg' : ''" @click="list.setQuery({ suspended: list.query.value.suspended ? null : '1' })">Suspended</button>
    </div>

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable
      class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value"
      empty="No customers match." :row-to="(c) => `/admin/customers/${c.id}`" @page="list.setPage"
    >
      <template #cell-name="{ row }">
        <p class="font-medium">
          {{ row.name }}
          <span v-if="row.suspended" class="ml-1.5 rounded-full bg-bad/10 px-1.5 py-0.5 text-[10px] uppercase text-bad">Suspended</span>
        </p>
        <p class="text-xs text-muted">
          {{ row.owner?.email ?? 'No owner' }}
          <span v-if="row.owner && !row.owner.email_verified" class="ml-1 rounded-full bg-warn/10 px-1.5 py-0.5 text-[10px] uppercase text-warn">Unverified</span>
        </p>
      </template>
      <template #cell-containers="{ row }">
        <span v-if="!total(row)" class="text-faint">None</span>
        <span v-else class="flex flex-wrap gap-1.5">
          <span v-for="(n, status) in row.containers_by_status" :key="status" class="text-xs text-muted">
            {{ n }} {{ String(status).replace('_', ' ') }}
          </span>
        </span>
      </template>
      <template #cell-mrr="{ row }">
        <span v-if="row.mrr_cents">{{ fmtMoney(row.mrr_cents) }} <span class="text-xs text-muted">· {{ row.paid_containers }} paid</span></span>
        <span v-else class="text-faint">Free</span>
      </template>
      <template #cell-created_at="{ row }">{{ fmtDate(row.created_at) }}</template>
      <template #cell-actions="{ row }">
        <button class="rounded-lg p-1.5 text-muted hover:bg-surface-2 hover:text-fg" :aria-expanded="menu?.row.id === row.id" aria-haspopup="menu" :aria-label="`Actions for ${row.name}`" @click.stop="toggleMenu(row, $event)">
          <MoreHorizontal class="size-4" />
        </button>
      </template>
    </AdminTable>

    <Teleport to="body">
      <div v-if="menu" class="pop fixed z-50 w-56 p-1.5 text-left" :style="{ top: `${menu.top}px`, right: `${menu.right}px` }" role="menu" @click.stop>
        <template v-if="menu.row.owner">
          <button v-if="!menu.row.owner.email_verified" class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-surface-2" role="menuitem" :disabled="busy" @click="ownerAction(menu.row, 'verification-email', 'Verification email sent')">Resend verification email</button>
          <button class="block w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-surface-2" role="menuitem" :disabled="busy" @click="ownerAction(menu.row, 'password-reset', 'Password reset email sent')">Send password reset</button>
        </template>
        <NuxtLink :to="`/admin/customers/${menu.row.id}`" class="block rounded-lg px-3 py-2 text-sm hover:bg-surface-2" role="menuitem" @click="closeMenu">Open</NuxtLink>
        <NuxtLink :to="`/admin/customers/${menu.row.id}?delete=1`" class="block rounded-lg px-3 py-2 text-sm text-bad hover:bg-bad/10" role="menuitem" @click="closeMenu">Delete…</NuxtLink>
      </div>
    </Teleport>
  </div>
</template>
