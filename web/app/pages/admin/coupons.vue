<script setup lang="ts">
import type { AdminCoupon } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Coupons · Admin · Trackr' })

const toast = useToast()
const list = useAdminList<AdminCoupon>('/api/v1/admin/coupons')
const search = ref(list.query.value.q ?? '')
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, (v) => {
  clearTimeout(timer)
  timer = setTimeout(() => list.setQuery({ q: v.trim() || null }), 300)
})

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'discount', label: 'First payment' },
  { key: 'used', label: 'Used' },
  { key: 'window', label: 'Valid', class: 'hidden md:table-cell' },
  { key: 'state', label: 'Status' },
  { key: 'actions', label: '', class: 'w-36 text-right' },
]
const tone: Record<AdminCoupon['state'], string> = {
  live: 'bg-ok/15 text-ok',
  scheduled: 'bg-server/15 text-server',
  expired: 'bg-surface-2 text-muted',
  used_up: 'bg-warn/15 text-warn',
  off: 'bg-surface-2 text-muted',
}
const stateLabel: Record<AdminCoupon['state'], string> = { live: 'Live', scheduled: 'Not started', expired: 'Expired', used_up: 'Used up', off: 'Off' }

/** The discount as the form holds it: a percentage, or an amount in whole taka or dollars. */
type Kind = 'percent' | 'BDT' | 'USD'
const blank = () => ({ code: '', kind: 'percent' as Kind, amount: 20 as number | string, max: '' as number | string, starts: '', expires: '', newOnly: true, active: true, note: '' })
const open = ref(false)
const editing = ref<AdminCoupon | null>(null)
const form = reactive(blank())
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)

/** An ISO time as a datetime-local value in the admin's own timezone, and back. */
function toLocal(iso: string | null): string {
  if (!iso) return ''
  const d = new Date(iso)
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16)
}
const toIso = (local: string) => (local ? new Date(local).toISOString() : null)

function create() {
  editing.value = null
  Object.assign(form, blank())
  errors.value = {}
  open.value = true
}
async function edit(c: AdminCoupon) {
  editing.value = c
  Object.assign(form, {
    code: c.code, kind: c.type === 'percent' ? 'percent' : c.currency, amount: c.type === 'percent' ? c.value : c.value / 100,
    max: c.max_redemptions ?? '', starts: toLocal(c.starts_at), expires: toLocal(c.expires_at), newOnly: c.new_customers_only, active: c.active, note: c.note ?? '',
  })
  errors.value = {}
  open.value = true
  // Who paid with it comes with the coupon's own record.
  try { editing.value = (await api<{ data: AdminCoupon }>(`/api/v1/admin/coupons/${c.id}`)).data } catch {}
}
function body() {
  const percent = form.kind === 'percent'
  return {
    code: form.code.trim(), note: form.note.trim() || null,
    type: percent ? 'percent' : 'fixed', currency: percent ? null : form.kind,
    value: Math.round(Number(form.amount) * (percent ? 1 : 100)),
    max_redemptions: form.max === '' ? null : Number(form.max),
    starts_at: toIso(form.starts), expires_at: toIso(form.expires),
    new_customers_only: form.newOnly, active: form.active,
  }
}
async function save() {
  busy.value = true
  errors.value = {}
  try {
    const c = editing.value
    await api(c ? `/api/v1/admin/coupons/${c.id}` : '/api/v1/admin/coupons', { method: c ? 'PUT' : 'POST', body: body() })
    toast.ok(c ? 'Coupon saved' : 'Coupon created')
    open.value = false
    await list.reload()
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally { busy.value = false }
}
async function toggle(c: AdminCoupon) {
  try {
    await api(`/api/v1/admin/coupons/${c.id}`, { method: 'PUT', body: { code: c.code, note: c.note, type: c.type, value: c.value, currency: c.currency, max_redemptions: c.max_redemptions, starts_at: c.starts_at, expires_at: c.expires_at, new_customers_only: c.new_customers_only, active: !c.active } })
    toast.ok(c.active ? `${c.code} switched off` : `${c.code} switched on`)
    await list.reload()
  } catch (e) { toast.bad(toApiError(e).message) }
}
async function remove(c: AdminCoupon) {
  if (!confirm(`Delete the coupon ${c.code}? This cannot be undone.`)) return
  try {
    await api(`/api/v1/admin/coupons/${c.id}`, { method: 'DELETE' })
    toast.ok('Coupon deleted')
    open.value = false
    await list.reload()
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  }
}
const copy = async (c: AdminCoupon) => {
  try { await navigator.clipboard.writeText(c.code); toast.ok(`${c.code} copied`) } catch { toast.bad('Could not copy the code') }
}
const discountLabel = (c: AdminCoupon) => `${c.type === 'percent' ? `${c.value}%` : fmtMinor(c.value, c.currency ?? 'BDT')} off`
</script>

<template>
  <div>
    <AdminPageHeader title="Coupons" subtitle="A code gives a discount on a customer's first payment. Every renewal after it bills the plan's price.">
      <template #actions>
        <button class="btn-primary" data-testid="new-coupon" @click="create">New coupon</button>
      </template>
    </AdminPageHeader>

    <input v-model="search" type="search" class="input w-full sm:w-96" placeholder="Code or note" aria-label="Search coupons">

    <p v-if="list.error.value" class="mt-6 text-sm text-bad">{{ list.error.value }}</p>
    <AdminTable class="mt-4" :columns="columns" :rows="list.rows.value" :meta="list.meta.value" :loading="list.loading.value" empty="No coupons yet. Create one and share its code." @page="list.setPage">
      <template #cell-code="{ row }">
        <button class="text-left" @click.stop="edit(row)">
          <span class="mono block font-semibold text-fg hover:text-signal">{{ row.code }}</span>
          <span v-if="row.note" class="block text-xs text-muted">{{ row.note }}</span>
        </button>
      </template>
      <template #cell-discount="{ row }">
        <p>{{ discountLabel(row) }}</p>
        <p class="text-xs text-muted">{{ row.type === 'percent' ? 'Any payment method' : row.currency === 'BDT' ? 'Taka payments only' : 'USD card payments only' }}</p>
      </template>
      <template #cell-used="{ row }">
        <span class="mono">{{ row.redeemed_count }}<template v-if="row.max_redemptions !== null"> / {{ row.max_redemptions }}</template></span>
        <p class="text-xs text-muted">{{ row.new_customers_only ? 'New customers' : 'Any account, once' }}</p>
      </template>
      <template #cell-window="{ row }">
        <span class="text-xs text-muted">
          <template v-if="!row.starts_at && !row.expires_at">No end date</template>
          <template v-else>{{ row.starts_at ? fmtDate(row.starts_at) : 'Now' }} to {{ row.expires_at ? fmtDate(row.expires_at) : 'no end date' }}</template>
        </span>
      </template>
      <template #cell-state="{ row }">
        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="tone[row.state as AdminCoupon['state']]">{{ stateLabel[row.state as AdminCoupon['state']] }}</span>
      </template>
      <template #cell-actions="{ row }">
        <button class="btn-ghost text-xs" @click.stop="copy(row)">Copy</button>
        <button class="btn-ghost text-xs" @click.stop="toggle(row)">{{ row.active ? 'Switch off' : 'Switch on' }}</button>
      </template>
    </AdminTable>

    <UiModal v-model="open" :title="editing ? `Coupon ${editing.code}` : 'New coupon'" wide>
      <form class="space-y-5" @submit.prevent="save">
        <div class="grid gap-5 sm:grid-cols-2">
          <UiField id="coupon-code" label="Code" :error="errors.code" hint="What customers type at checkout. Letters, digits, dashes.">
            <input id="coupon-code" v-model="form.code" class="input mt-1.5 w-full uppercase" maxlength="40" autocomplete="off" spellcheck="false" placeholder="NEWYEAR27" required>
          </UiField>
          <UiField id="coupon-note" label="Note" :error="errors.note" hint="Only admins see this.">
            <input id="coupon-note" v-model="form.note" class="input mt-1.5 w-full" maxlength="255" placeholder="New year campaign">
          </UiField>
          <UiField id="coupon-kind" label="Discount" :error="errors.type ?? errors.currency">
            <select id="coupon-kind" v-model="form.kind" class="input mt-1.5 w-full">
              <option value="percent">Percentage (any payment method)</option>
              <option value="BDT">Fixed amount in taka</option>
              <option value="USD">Fixed amount in USD</option>
            </select>
          </UiField>
          <UiField id="coupon-amount" :label="form.kind === 'percent' ? 'Percent off (1 to 99)' : form.kind === 'BDT' ? 'Taka off' : 'Dollars off'" :error="errors.value" hint="Taken off the first payment only.">
            <input id="coupon-amount" v-model="form.amount" type="number" class="input mt-1.5 w-full" min="1" :max="form.kind === 'percent' ? 99 : undefined" :step="form.kind === 'percent' ? 1 : 0.01" required>
          </UiField>
          <UiField id="coupon-starts" label="Starts" :error="errors.starts_at" hint="Empty: usable right away.">
            <input id="coupon-starts" v-model="form.starts" type="datetime-local" class="input mt-1.5 w-full">
          </UiField>
          <UiField id="coupon-expires" label="Expires" :error="errors.expires_at" hint="Empty: no end date.">
            <input id="coupon-expires" v-model="form.expires" type="datetime-local" class="input mt-1.5 w-full">
          </UiField>
          <UiField id="coupon-max" label="Total uses" :error="errors.max_redemptions" hint="How many customers can pay with it. Empty: no limit.">
            <input id="coupon-max" v-model="form.max" type="number" class="input mt-1.5 w-full" min="1" step="1" placeholder="No limit">
          </UiField>
        </div>
        <label class="flex items-start gap-2 text-sm">
          <input v-model="form.newOnly" type="checkbox" class="mt-0.5 h-4 w-4 accent-[var(--color-signal)]">
          <span>New customers only<span class="block text-xs text-muted">Accounts that have paid before can't use it. Untick it for a win-back code: each account still uses a code once.</span></span>
        </label>
        <label class="flex items-center gap-2 text-sm">
          <input v-model="form.active" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]"> Switched on
        </label>

        <div v-if="editing?.redemptions?.length" class="border-t border-line pt-5">
          <p class="label">Paid with this code</p>
          <ul class="mt-2 divide-y divide-line/60 text-sm">
            <li v-for="r in editing.redemptions" :key="r.id" class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
              <NuxtLink v-if="r.workspace" :to="`/admin/customers/${r.workspace.id}`" class="hover:text-signal">{{ r.workspace.name }}</NuxtLink>
              <span v-else class="text-muted">Deleted account</span>
              <span class="text-xs text-muted">{{ fmtMinor(r.discount_minor, r.currency) }} off {{ fmtMinor(r.full_minor, r.currency) }} · {{ r.gateway }} · {{ fmtDate(r.redeemed_at) }}</span>
            </li>
          </ul>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
          <button v-if="editing" type="button" class="btn-ghost text-bad" @click="remove(editing)">Delete</button>
          <span v-else />
          <div class="flex gap-2">
            <button type="button" class="btn-ghost" @click="open = false">Cancel</button>
            <button class="btn-primary" :disabled="busy">{{ editing ? 'Save' : 'Create coupon' }}</button>
          </div>
        </div>
      </form>
    </UiModal>
  </div>
</template>
