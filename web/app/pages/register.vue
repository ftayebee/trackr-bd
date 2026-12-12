<script setup lang="ts">
import { normalizeSite } from '~/utils/landing/site'

definePageMeta({ layout: 'auth', middleware: 'guest' })
useSeoMeta({ title: 'Create account · Trackr' })

const auth = useAuth()
const route = useRoute()
const form = reactive({ name: '', email: (route.query.email as string) ?? '', password: '', password_confirmation: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)
const rawSite = typeof route.query.site === 'string' ? route.query.site : ''
const parsedSite = normalizeSite(rawSite)
const site = parsedSite.ok ? parsedSite.site : ''

async function submit() {
  busy.value = true
  errors.value = {}
  try {
    await auth.register(form)
    await navigateTo((route.query.redirect as string) || (site ? `/app/containers/new?site=${site}` : '/app'))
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
    <h1 class="font-display text-2xl font-semibold">Create your account</h1>
    <p class="mt-1 text-sm text-muted">Free plan, no card. Auto-upgrade stays off unless you turn it on.</p>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
      <UiField id="name" label="Name" :error="errors.name">
        <input id="name" v-model="form.name" class="input" autocomplete="name" required autofocus>
      </UiField>
      <UiField id="email" label="Work email" :error="errors.email">
        <input id="email" v-model="form.email" type="email" class="input" autocomplete="email" required>
      </UiField>
      <UiField id="password" label="Password" :error="errors.password" hint="At least 8 characters.">
        <input id="password" v-model="form.password" type="password" class="input" autocomplete="new-password" required>
      </UiField>
      <UiField id="password_confirmation" label="Confirm password">
        <input id="password_confirmation" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required>
      </UiField>
      <button class="btn-primary w-full" :disabled="busy">
        <UiSpinner v-if="busy" /> Create account
      </button>
    </form>
    <p class="mt-6 text-center text-sm text-muted">
      Already have an account? <NuxtLink :to="{ path: '/login', query: route.query }" class="text-signal hover:underline">Sign in</NuxtLink>
    </p>
  </div>
</template>
