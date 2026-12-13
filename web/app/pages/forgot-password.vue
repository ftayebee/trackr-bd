<script setup lang="ts">
definePageMeta({ layout: 'auth', middleware: 'guest' })
useSeoMeta({ title: 'Reset password · Trackr' })

const email = ref('')
const sent = ref(false)
const error = ref('')
const busy = ref(false)

async function submit() {
  busy.value = true
  error.value = ''
  try {
    await api('/auth/forgot-password', { method: 'POST', body: { email: email.value } })
    sent.value = true
  } catch (e) {
    const err = toApiError(e)
    // Don't reveal whether the address has an account.
    if (err.status === 422 && err.errors.email) sent.value = true
    else error.value = err.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7">
    <h1 class="font-display text-2xl font-semibold">Reset your password</h1>
    <template v-if="sent">
      <p class="mt-3 text-sm text-muted">If an account exists for <span class="text-fg">{{ email }}</span>, a reset link is on its way.</p>
      <p class="mt-2 text-xs text-faint">The link works once, for 60 minutes. If you ask again, only the newest email's link works.</p>
      <NuxtLink to="/login" class="btn-ghost mt-6 w-full">Back to sign in</NuxtLink>
    </template>
    <form v-else class="mt-6 space-y-4" @submit.prevent="submit">
      <UiField id="email" label="Email" :error="error">
        <input id="email" v-model="email" type="email" class="input" autocomplete="email" required autofocus>
      </UiField>
      <button class="btn-primary w-full" :disabled="busy"><UiSpinner v-if="busy" /> Send reset link</button>
      <NuxtLink to="/login" class="block text-center text-xs text-muted hover:text-fg">Back to sign in</NuxtLink>
    </form>
  </div>
</template>
