<script setup lang="ts">
import { normalizeSite } from '~/utils/landing/site'

const props = withDefaults(defineProps<{ idPrefix?: string }>(), { idPrefix: 'hero' })

const ERRORS = {
  empty: 'Enter your website\'s domain.',
  email: 'That looks like an email address. Enter your website\'s domain, like yourstore.com.',
  invalid: 'Enter a domain like yourstore.com.',
} as const

const value = ref('')
const error = ref('')

const inputId = computed(() => `${props.idPrefix}-site`)
const errorId = computed(() => `${props.idPrefix}-site-error`)

async function onSubmit() {
  const result = normalizeSite(value.value)
  if (!result.ok) {
    error.value = ERRORS[result.reason]
    return
  }
  error.value = ''
  await navigateTo(`/register?site=${encodeURIComponent(result.site)}`)
}
</script>

<template>
  <form action="/register" method="get" novalidate class="w-full sm:w-auto" @submit.prevent="onSubmit">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
      <label :for="inputId" class="sr-only">Your website</label>
      <input
        :id="inputId"
        v-model="value"
        name="site"
        type="text"
        inputmode="url"
        autocomplete="url"
        required
        placeholder="yourstore.com"
        :aria-invalid="error ? 'true' : undefined"
        :aria-describedby="errorId"
        class="mono h-12 w-full rounded-lg border border-line-2 bg-surface/60 px-4 text-[15px] text-fg placeholder:text-faint focus:border-signal focus:outline-none focus-visible:ring-2 focus-visible:ring-signal/50 sm:w-72"
      >
      <button type="submit" class="btn-primary px-5 py-3 text-[15px]">
        Start free
        <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2 7h10M8 3l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
      </button>
    </div>
    <p :id="errorId" aria-live="polite" class="mt-2 min-h-5 max-w-md text-sm text-bad">{{ error }}</p>
  </form>
</template>
