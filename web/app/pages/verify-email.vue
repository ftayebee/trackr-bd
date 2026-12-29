<script setup lang="ts">
definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Verify your email · Trackr' })

/**
 * The link in the verification email lands here with id, hash, expires and signature.
 * Signed-out readers sign in first and come back; then the API verifies the address.
 */
type State = 'working' | 'done' | 'wrong-account' | 'expired' | 'invalid' | 'error'

const auth = useAuth()
const route = useRoute()
const { resend, sending } = useVerificationResend()
const state = ref<State>('working')
const message = ref('')
const sent = ref(false)

onMounted(async () => {
  const q = route.query
  const [id, hash, expires, signature] = [q.id, q.hash, q.expires, q.signature].map(v => (typeof v === 'string' ? v : ''))
  if (!auth.loaded && id) await auth.fetchMe()

  const next = verifyLinkState({ id, hash, expires, signature }, auth.user)
  if (next === 'sign-in') return navigateTo({ path: '/login', query: { redirect: route.fullPath } })
  if (next !== 'verify') {
    state.value = next
    return
  }

  try {
    await api(`/auth/email/verify/${encodeURIComponent(id)}/${encodeURIComponent(hash)}`, { query: { expires, signature } })
    await auth.fetchMe()
    state.value = 'done'
  } catch (e) {
    const err = toApiError(e)
    state.value = err.status === 403 ? 'expired' : 'error'
    message.value = err.status === 429 ? 'Too many attempts. Wait a minute and open the link again.' : err.message
  }
})

async function sendNew() {
  sent.value = await resend()
}
</script>

<template>
  <div class="card p-7" aria-live="polite">
    <template v-if="state === 'working'">
      <h1 class="font-display text-2xl font-semibold">Verifying your email…</h1>
      <p class="mt-3 flex items-center gap-2 text-sm text-muted"><UiSpinner /> One moment.</p>
    </template>

    <template v-else-if="state === 'done'">
      <h1 class="font-display text-2xl font-semibold">Your email is verified.</h1>
      <template v-if="auth.user?.intended_plan">
        <p class="mt-1.5 text-sm text-muted">Thanks. Next, create the container for your site; you'll pay for your plan right after.</p>
        <NuxtLink to="/app/containers/new" class="btn-primary mt-6 w-full">Continue</NuxtLink>
      </template>
      <template v-else>
        <p class="mt-1.5 text-sm text-muted">Thanks. You can create containers now.</p>
        <NuxtLink to="/app" class="btn-primary mt-6 w-full">Go to your dashboard</NuxtLink>
      </template>
    </template>

    <template v-else-if="state === 'wrong-account'">
      <h1 class="font-display text-2xl font-semibold">This link is for another account</h1>
      <p class="mt-1.5 text-sm text-muted">
        This link was sent to a different account. Sign out and sign in with the address it was sent to.
      </p>
      <button class="btn-ghost mt-6 w-full" @click="auth.logout()">Sign out</button>
    </template>

    <template v-else-if="state === 'expired'">
      <h1 class="font-display text-2xl font-semibold">This link has expired.</h1>
      <p class="mt-1.5 text-sm text-muted">
        We can send a new one to {{ auth.user?.email }}. If it does not arrive within a minute, look in your Spam folder.
      </p>
      <button class="btn-primary mt-6 w-full" :disabled="sending || sent" @click="sendNew">
        <UiSpinner v-if="sending" /> {{ sent ? 'Sent. Check your inbox.' : 'Send a new link' }}
      </button>
    </template>

    <template v-else-if="state === 'invalid'">
      <h1 class="font-display text-2xl font-semibold">This link is incomplete</h1>
      <p class="mt-1.5 text-sm text-muted">Open the link straight from the email, or sign in and send a new one from your dashboard.</p>
      <NuxtLink to="/app" class="btn-ghost mt-6 w-full">Go to your dashboard</NuxtLink>
    </template>

    <template v-else>
      <h1 class="font-display text-2xl font-semibold">We couldn't verify your email</h1>
      <p class="mt-1.5 text-sm text-muted">{{ message }}</p>
      <NuxtLink to="/app" class="btn-ghost mt-6 w-full">Go to your dashboard</NuxtLink>
    </template>
  </div>
</template>
