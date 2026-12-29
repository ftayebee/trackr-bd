<script setup lang="ts">
definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Unsubscribe · Trackr' })

/**
 * The link at the foot of every reminder email lands here with ?t=<token>. Opening the page changes nothing
 * (mail scanners open links); the button does. Mail apps' own one-click button POSTs to this same address,
 * which server/routes/unsubscribe.post.ts answers.
 */
interface State { email: string, unsubscribed: boolean, sms: boolean }
type View = 'loading' | 'ready' | 'done' | 'invalid' | 'error'

const route = useRoute()
const token = typeof route.query.t === 'string' ? route.query.t : ''
const view = ref<View>('loading')
const state = ref<State | null>(null)
const stopSms = ref(true)
const busy = ref(false)

onMounted(async () => {
  if (!token) {
    view.value = 'invalid'
    return
  }
  try {
    state.value = (await api<{ data: State }>('/api/v1/unsubscribe', { query: { t: token } })).data
    view.value = state.value.unsubscribed && !state.value.sms ? 'done' : 'ready'
  } catch (e) {
    view.value = toApiError(e).status === 404 ? 'invalid' : 'error'
  }
})

async function unsubscribe() {
  busy.value = true
  try {
    const body = state.value?.sms && stopSms.value ? { sms: false } : {}
    state.value = (await api<{ data: State }>('/api/v1/unsubscribe', { method: 'POST', query: { t: token }, body })).data
    view.value = 'done'
  } catch (e) {
    view.value = toApiError(e).status === 404 ? 'invalid' : 'error'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7" data-testid="unsubscribe">
    <h1 class="font-display text-2xl font-semibold">Unsubscribe</h1>

    <p v-if="view === 'loading'" class="mt-4 flex items-center gap-2 text-sm text-muted"><UiSpinner /> Checking your link…</p>

    <template v-else-if="view === 'ready' && state">
      <p class="mt-2 text-sm text-muted">
        Stop reminder emails to <strong class="text-fg">{{ state.email }}</strong>?
      </p>
      <label v-if="state.sms" class="mt-5 flex items-center gap-3 text-sm">
        <input v-model="stopSms" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
        Also stop SMS
      </label>
      <button class="btn-primary mt-6 w-full" :disabled="busy" @click="unsubscribe"><UiSpinner v-if="busy" /> Unsubscribe</button>
      <p class="mt-4 text-xs text-faint">Receipts, security emails and urgent service emails are still sent.</p>
    </template>

    <template v-else-if="view === 'done'">
      <p class="mt-4 rounded-lg bg-ok/10 px-3 py-2 text-sm text-ok">You're unsubscribed. Urgent service emails, like a disconnected domain, still reach you.</p>
      <p class="mt-4 text-sm text-muted">Changed your mind? Turn reminders back on under Messages on your <NuxtLink to="/app/settings" class="text-signal hover:underline">Account page</NuxtLink>.</p>
    </template>

    <p v-else-if="view === 'invalid'" class="mt-4 rounded-lg bg-warn/10 px-3 py-2 text-sm text-warn">This link is not valid.</p>
    <p v-else class="mt-4 rounded-lg bg-bad/10 px-3 py-2 text-sm text-bad">Something went wrong. Try again in a minute.</p>
  </div>
</template>
