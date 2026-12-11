<script setup lang="ts">
definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Two-factor authentication · Trackr' })

const auth = useAuth()
const route = useRoute()
const useRecovery = ref(false)
const code = ref('')
const error = ref('')
const busy = ref(false)

async function submit() {
  busy.value = true
  error.value = ''
  try {
    await auth.twoFactorChallenge(useRecovery.value ? { recovery_code: code.value.trim() } : { code: code.value.replace(/\s/g, '') })
    await navigateTo((route.query.redirect as string) || '/app')
  } catch (e) {
    const err = toApiError(e)
    error.value = err.status === 422 ? 'That code did not work. Check your authenticator app and try again.' : err.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7">
    <h1 class="font-display text-2xl font-semibold">Two-factor check</h1>
    <p class="mt-1 text-sm text-muted">
      {{ useRecovery ? 'Enter one of your recovery codes.' : 'Enter the 6-digit code from your authenticator app.' }}
    </p>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
      <UiField id="code" :label="useRecovery ? 'Recovery code' : 'Code'" :error="error">
        <input id="code" v-model="code" class="input mono tracking-widest" :inputmode="useRecovery ? 'text' : 'numeric'" autocomplete="one-time-code" required autofocus>
      </UiField>
      <button class="btn-primary w-full" :disabled="busy"><UiSpinner v-if="busy" /> Verify</button>
    </form>
    <button class="mt-4 w-full text-center text-xs text-muted hover:text-fg" @click="useRecovery = !useRecovery; code = ''; error = ''">
      {{ useRecovery ? 'Use an authenticator code instead' : 'Lost your device? Use a recovery code' }}
    </button>
  </div>
</template>
