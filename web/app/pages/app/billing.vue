<script setup lang="ts">
import type { Invoice } from '~/utils/types'
import type { PageMeta } from '~/composables/useAdminList'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'Billing · Trackr' })

const auth = useAuth()
const toast = useToast()
const ws = computed(() => auth.workspace)
const email = ref('')
const editing = ref(false)
const newEmail = ref('')
const emailErrors = ref<Record<string, string[]>>({})
const invoices = ref<Invoice[] | null>(null)
const meta = ref<PageMeta | null>(null)
const page = ref(1)

async function load() {
  if (!ws.value || !auth.canManageBilling) return
  const [acct, list] = await Promise.all([
    api<{ email: string }>(`/api/v1/workspaces/${ws.value.id}/billing`),
    api<{ data: Invoice[], meta: PageMeta }>(`/api/v1/workspaces/${ws.value.id}/transactions?page=${page.value}`),
  ])
  email.value = acct.email
  invoices.value = list.data
  meta.value = list.meta
}
watch([() => ws.value?.id, page], load, { immediate: true })

async function saveEmail() {
  emailErrors.value = {}
  try {
    email.value = (await api<{ email: string }>(`/api/v1/workspaces/${ws.value!.id}/billing-email`, { method: 'PATCH', body: { email: newEmail.value } })).email
    editing.value = false
    toast.ok('Billing email saved')
  } catch (e) { emailErrors.value = toApiError(e).errors }
}

const statusLabel: Record<string, string> = { completed: 'Paid', paid: 'Paid', billed: 'Due', past_due: 'Overdue', canceled: 'Void', ready: 'Draft' }
const refundLabel: Record<string, string> = { pending_approval: 'Refund pending', approved: 'Refunded', rejected: 'Refund declined', reversed: 'Refund reversed' }
const pdfUrl = (i: Invoice) => `/api/v1/transactions/${i.id}/invoice`
</script>

<template>
  <div class="mx-auto max-w-4xl">
    <h1 class="font-display text-2xl font-semibold">Billing</h1>
    <p class="mt-1 text-sm text-muted">One plan covers your whole account: every container shares its monthly requests.</p>

    <p v-if="!auth.canManageBilling" class="card mt-6 p-6 text-sm text-muted">Only the workspace owner and billing members can see invoices.</p>
    <template v-else>
      <AppPlanPanel v-if="ws" :key="ws.id" class="mt-6" :workspace-id="ws.id" data-testid="billing-plan" />

      <section class="card mt-6 p-6">
        <h2 class="font-display text-lg font-semibold">Billing email</h2>
        <p class="mt-1 text-sm text-muted">Receipts and invoices go here. A change applies to new subscriptions and invoices; existing subscriptions keep billing the email they started with.</p>
        <form v-if="editing" class="mt-4 flex flex-wrap items-start gap-2" @submit.prevent="saveEmail">
          <UiField id="billing-email" label="Email" class="min-w-64 flex-1" :error="emailErrors.email">
            <input id="billing-email" v-model="newEmail" type="email" class="input mt-1.5 w-full" required autofocus>
          </UiField>
          <div class="flex gap-2 pt-7">
            <button type="button" class="btn-ghost" @click="editing = false">Cancel</button>
            <button class="btn-primary">Save</button>
          </div>
        </form>
        <div v-else class="mt-4 flex items-center justify-between gap-3">
          <span class="mono text-sm">{{ email || '—' }}</span>
          <button class="btn-ghost" @click="newEmail = email; editing = true">Change</button>
        </div>
      </section>

      <AppGatewayInvoices v-if="ws" :workspace-id="ws.id" />
      <!-- Paddle (USD) invoices: only shown once there are some. -->
      <section v-if="invoices?.length" class="card mt-6 overflow-hidden">
        <h2 class="border-b border-line px-6 py-4 font-display text-lg font-semibold">Card invoices (USD)</h2>
        <div v-if="!invoices" class="h-24 animate-pulse" />
        <p v-else-if="!invoices.length" class="p-6 text-sm text-muted">No invoices yet. They appear here after your first payment.</p>
        <table v-else class="w-full text-left text-sm">
          <thead class="th-label text-left">
            <tr><th class="px-6 py-3 font-normal">Date</th><th class="px-3 py-3 font-normal">Invoice</th><th class="hidden px-3 py-3 font-normal sm:table-cell">For</th><th class="px-3 py-3 font-normal">Amount</th><th class="px-3 py-3 font-normal">Status</th><th class="px-6 py-3" /></tr>
          </thead>
          <tbody class="divide-y divide-line/60">
            <tr v-for="i in invoices" :key="i.id">
              <td class="px-6 py-3">{{ fmtDate(i.billed_at) }}</td>
              <td class="mono px-3 py-3 text-xs">{{ i.invoice_number ?? i.paddle_id }}</td>
              <td class="hidden px-3 py-3 text-muted sm:table-cell">{{ i.container?.name ?? (i.kind === 'one_off' ? 'Services' : '—') }}</td>
              <td class="px-3 py-3">{{ fmtMoney(i.total_cents, i.currency) }}</td>
              <td class="px-3 py-3">
                <span :class="{ 'text-ok': ['completed', 'paid'].includes(i.status), 'text-bad': i.status === 'past_due', 'text-warn': i.status === 'billed' }">{{ statusLabel[i.status] ?? i.status }}</span>
                <p v-if="i.refund_status" class="text-xs text-muted">{{ refundLabel[i.refund_status] ?? i.refund_status }}</p>
              </td>
              <td class="px-6 py-3 text-right">
                <a v-if="i.pay_url" :href="i.pay_url" target="_blank" rel="noopener" class="btn-primary px-2.5 py-1 text-xs">Pay</a>
                <a v-else :href="pdfUrl(i)" target="_blank" rel="noopener" class="text-xs text-signal hover:underline">PDF</a>
              </td>
            </tr>
          </tbody>
        </table>
        <div v-if="meta && meta.last_page > 1" class="flex items-center justify-between border-t border-line px-6 py-3 text-xs text-muted">
          <button class="btn-ghost px-2 py-1" :disabled="page <= 1" @click="page--">Previous</button>
          <span>Page {{ meta.current_page }} of {{ meta.last_page }}</span>
          <button class="btn-ghost px-2 py-1" :disabled="page >= meta.last_page" @click="page++">Next</button>
        </div>
      </section>
    </template>
  </div>
</template>
