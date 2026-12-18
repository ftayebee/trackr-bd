<script setup lang="ts">
definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Set up your account · Trackr', robots: 'noindex' })

interface WelcomeInvite {
  name: string
  email: string
  workspace: string | null
  plan: string | null
  interval: string
  invoice: { id: number, number: string | null, amount_minor: number, currency: string, due_at: string | null } | null
}

/**
 * The link in an admin's invitation email: the account, plan and invoice already exist. The customer chooses a
 * password, is signed in, and lands on the invoice to pay it.
 */
const route = useRoute()
const auth = useAuth()
const toast = useToast()
const token = route.params.token as string
const invite = ref<WelcomeInvite | null>(null)
const loadError = ref('')
const form = reactive({ password: '', password_confirmation: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)

onMounted(async () => {
  try {
    invite.value = (await api<{ data: WelcomeInvite }>(`/api/v1/customer-invites/${token}`)).data
  } catch (e) {
    loadError.value = toApiError(e).message
  }
})

async function submit() {
  if (!invite.value) return
  busy.value = true
  errors.value = {}
  try {
    const res = await api<{ data: { email: string, invoice_id: number | null } }>(`/api/v1/customer-invites/${token}/accept`, { method: 'POST', body: form })
    // This browser may still be signed in as someone else: sign that session out first.
    await auth.fetchMe().catch(() => {})
    if (auth.user) {
      await api('/auth/logout', { method: 'POST' }).catch(() => {})
      auth.user = null
      auth.workspaces = []
      await ensureCsrf(true)
    }
    await auth.login(res.data.email, form.password)
    toast.ok('Your account is ready')
    await navigateTo(res.data.invoice_id ? { path: '/app/billing', query: { invoice: String(res.data.invoice_id) } } : '/app')
  } catch (e) {
    const err = toApiError(e)
    errors.value = Object.keys(err.errors).length ? err.errors : { password: [err.message] }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7" data-testid="welcome">
    <template v-if="loadError">
      <h1 class="font-display text-2xl font-semibold">This link doesn't work any more</h1>
      <p class="mt-2 text-sm text-muted">{{ loadError }} If you already set a password, sign in instead.</p>
      <NuxtLink to="/login" class="btn-ghost mt-6 w-full">Go to sign in</NuxtLink>
    </template>
    <template v-else-if="invite">
      <p class="label">Welcome to Trackr</p>
      <h1 class="font-display text-2xl font-semibold">Set up your account</h1>
      <p class="mt-2 text-sm text-muted">Hi {{ invite.name }}, your account is ready. Choose a password for <span class="text-fg">{{ invite.email }}</span>.</p>

      <dl class="mt-5 space-y-1.5 rounded-lg border border-line bg-surface-2 px-4 py-3 text-sm">
        <div v-if="invite.workspace" class="flex justify-between gap-4"><dt class="text-muted">Workspace</dt><dd class="text-right">{{ invite.workspace }}</dd></div>
        <div v-if="invite.plan" class="flex justify-between gap-4"><dt class="text-muted">Plan</dt><dd class="text-right">{{ invite.plan }} ({{ invite.interval }})</dd></div>
        <template v-if="invite.invoice">
          <div class="flex justify-between gap-4"><dt class="text-muted">Invoice</dt><dd class="text-right">{{ invite.invoice.number }}</dd></div>
          <div class="flex justify-between gap-4"><dt class="text-muted">Amount due</dt><dd class="text-right font-semibold">{{ fmtMoney(invite.invoice.amount_minor, invite.invoice.currency) }}</dd></div>
          <div v-if="invite.invoice.due_at" class="flex justify-between gap-4"><dt class="text-muted">Due by</dt><dd class="text-right">{{ fmtDate(invite.invoice.due_at) }}</dd></div>
        </template>
      </dl>

      <form class="mt-6 space-y-4" @submit.prevent="submit">
        <UiField id="password" label="Password" :error="errors.password">
          <input id="password" v-model="form.password" type="password" class="input" autocomplete="new-password" required autofocus>
        </UiField>
        <UiField id="password_confirmation" label="Confirm password">
          <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required>
        </UiField>
        <button class="btn-primary w-full" :disabled="busy"><UiSpinner v-if="busy" /> {{ invite.invoice ? 'Save and pay invoice' : 'Save password' }}</button>
        <p v-if="invite.invoice" class="text-center text-xs text-muted">Your plan starts as soon as the invoice is paid.</p>
      </form>
    </template>
    <div v-else class="flex justify-center py-10"><UiSpinner /></div>
  </div>
</template>
