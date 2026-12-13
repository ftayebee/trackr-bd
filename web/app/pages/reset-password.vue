<script setup lang="ts">
definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Choose a new password · Trackr' })

const route = useRoute()
const toast = useToast()
const auth = useAuth()
const form = reactive({ token: route.query.token as string, email: route.query.email as string, password: '', password_confirmation: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)
// The link was used, is over 60 minutes old, or a newer reset email replaced it: offer a fresh one.
const deadLink = ref(false)
const resend = ref<'idle' | 'sending' | 'sent'>('idle')
const resendError = ref('')

/** After this browser was signed out: forget the old user and pick up the new session's CSRF token. */
async function forgetSignedInUser() {
  auth.user = null
  auth.workspaces = []
  await ensureCsrf(true)
}

async function signOutHere() {
  await api('/auth/logout', { method: 'POST' }).catch(() => {})
  await forgetSignedInUser()
}

async function sendNewLink() {
  resend.value = 'sending'
  resendError.value = ''
  const ask = () => api('/auth/forgot-password', { method: 'POST', body: { email: form.email } })
  try {
    try {
      await ask()
    } catch (e) {
      if (toApiError(e).status !== 409) throw e
      await signOutHere() // still signed in on this browser
      await ask()
    }
    resend.value = 'sent'
  } catch (e) {
    const err = toApiError(e)
    // 422 on the email (no such account, or a link was sent under a minute ago): don't reveal which; say it's sent.
    if (err.status === 422 && err.errors.email) resend.value = 'sent'
    else { resend.value = 'idle'; resendError.value = err.message }
  }
}

async function submit() {
  busy.value = true
  errors.value = {}
  try {
    // A browser still signed in (often as someone else) is signed out first, then the reset is sent again.
    await submitPasswordReset(api, form, forgetSignedInUser)
    toast.ok('Password changed. Sign in with your new password.')
    await navigateTo('/login')
  } catch (e) {
    if (isDeadResetLink(e)) {
      deadLink.value = true
      return
    }
    const err = toApiError(e)
    errors.value = Object.keys(err.errors).length ? err.errors : { password: [err.message] }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7">
    <h1 class="font-display text-2xl font-semibold">Choose a new password</h1>
    <p class="mt-1 text-sm text-muted">For {{ form.email }}</p>
    <div v-if="deadLink" class="mt-6 space-y-4" data-testid="reset-dead-link">
      <div class="rounded-lg border border-warn/30 bg-warn/5 px-4 py-3 text-sm" role="alert">
        <p class="font-medium text-fg">This reset link no longer works.</p>
        <p class="mt-1 text-muted">A link works once and for 60 minutes, and only the link in your newest reset email works: asking again replaces the older ones.</p>
      </div>
      <p v-if="resend === 'sent'" class="rounded-lg border border-signal/30 bg-signal/5 px-4 py-3 text-sm text-fg" role="status" data-testid="reset-new-link-sent">
        A new link is on its way to {{ form.email }}. Open the newest email from Trackr BD; earlier links won't work.
      </p>
      <template v-else>
        <p v-if="resendError" class="text-xs text-bad">{{ resendError }}</p>
        <button type="button" class="btn-primary w-full" :disabled="resend === 'sending'" @click="sendNewLink">
          <UiSpinner v-if="resend === 'sending'" /> Email me a new link
        </button>
      </template>
      <NuxtLink to="/login" class="block text-center text-sm text-muted hover:text-fg">Back to sign in</NuxtLink>
    </div>
    <form v-else class="mt-6 space-y-4" @submit.prevent="submit">
      <p v-if="errors.email" class="text-xs text-bad">{{ errors.email[0] }}</p>
      <UiField id="password" label="New password" :error="errors.password">
        <input id="password" v-model="form.password" type="password" class="input" autocomplete="new-password" required autofocus>
      </UiField>
      <UiField id="password_confirmation" label="Confirm password">
        <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required>
      </UiField>
      <button class="btn-primary w-full" :disabled="busy"><UiSpinner v-if="busy" /> Save password</button>
    </form>
  </div>
</template>
