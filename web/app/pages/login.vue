<script setup lang="ts">
definePageMeta({ layout: 'auth', middleware: 'guest' })
useSeoMeta({ title: 'Sign in · Trackr' })

const auth = useAuth()
const route = useRoute()
const form = reactive({ email: '', password: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)

async function submit() {
  busy.value = true
  errors.value = {}
  try {
    const result = await auth.login(form.email, form.password)
    if (result === 'two_factor') return navigateTo({ path: '/two-factor', query: route.query })
    await navigateTo((route.query.redirect as string) || '/app')
  } catch (e) {
    const err = toApiError(e)
    errors.value = Object.keys(err.errors).length ? err.errors : { email: [err.message] }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="card p-7">
    <h1 class="font-display text-2xl font-semibold">Sign in</h1>
    <p class="mt-1 text-sm text-muted">Welcome back. Your containers are where you left them.</p>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
      <UiField id="email" label="Email" :error="errors.email">
        <input id="email" v-model="form.email" type="email" class="input" autocomplete="email" required autofocus>
      </UiField>
      <UiField id="password" label="Password" :error="errors.password">
        <input id="password" v-model="form.password" type="password" class="input" autocomplete="current-password" required>
      </UiField>
      <div class="flex justify-end">
        <NuxtLink to="/forgot-password" class="text-xs text-muted hover:text-fg">Forgot password?</NuxtLink>
      </div>
      <button class="btn-primary w-full" :disabled="busy">
        <UiSpinner v-if="busy" /> Sign in
      </button>
    </form>
    <p class="mt-6 text-center text-sm text-muted">
      New here? <NuxtLink :to="{ path: '/register', query: route.query }" class="text-signal hover:underline">Create an account</NuxtLink>
    </p>
  </div>
</template>
