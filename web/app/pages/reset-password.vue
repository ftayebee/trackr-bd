<script setup lang="ts">
definePageMeta({ layout: 'auth' })
useSeoMeta({ title: 'Choose a new password · Trackr' })

const route = useRoute()
const toast = useToast()
const auth = useAuth()
const form = reactive({ token: route.query.token as string, email: route.query.email as string, password: '', password_confirmation: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)

async function submit() {
  busy.value = true
  errors.value = {}
  try {
    // A browser still signed in (often as someone else) is signed out first, then the reset is sent again.
    await submitPasswordReset(api, form, async () => {
      auth.user = null
      auth.workspaces = []
      await ensureCsrf(true)
    })
    toast.ok('Password changed. Sign in with your new password.')
    await navigateTo('/login')
  } catch (e) {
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
    <form class="mt-6 space-y-4" @submit.prevent="submit">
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
