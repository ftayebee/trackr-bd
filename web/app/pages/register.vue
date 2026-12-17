<script setup lang="ts">
import { normalizeSite } from '~/utils/landing/site'
import type { CatalogPrices } from '~/data/landing/plans'
import type { Container } from '~/utils/types'
import { afterSignupPath, firstContainerName, intentFromQuery, intentSummary, offeredIntent, payFirstPath } from '~/utils/plan-intent'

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
// The paid plan picked on the pricing table: saved on the account, paid for right after the first container.
const intent = intentFromQuery(route.query)
const platform = usePlatform()
const catalog = ref<CatalogPrices>()
type CatalogPlan = { code: string, bdt: CatalogPrices[string]['bdt'], prices: Record<'month' | 'year', { amount_cents: number } | null> }
const dollars = (price: { amount_cents: number } | null) => (price ? price.amount_cents / 100 : null)
onMounted(() => {
  platform.load()
  if (intent) {
    $fetch<{ data: CatalogPlan[] }>('/api/v1/plans')
      .then(r => { catalog.value = Object.fromEntries(r.data.map(p => [p.code, { bdt: p.bdt, usd: { month: dollars(p.prices.month), year: dollars(p.prices.year) } }])) })
      .catch(() => {}) // keep the list price
  }
})
// Named as the account will store it (USD while it is off is taka; a period no longer offered is monthly), at today's prices.
const chosen = computed(() => {
  const billing = platform.info.value?.billing
  return intent ? intentSummary(offeredIntent(intent, billing), catalog.value, billing?.periods) : null
})
const closed = computed(() => platform.info.value?.signup_open === false)

async function submit() {
  busy.value = true
  errors.value = {}
  try {
    await auth.register({ ...form, ...(intent ?? {}) })
    const redirect = route.query.redirect as string | undefined
    // Chose a paid plan: pay first, verify the email after. Make the container to pay for and open payment.
    const stored = auth.user?.intended_plan
    if (!redirect && stored && auth.workspace) {
      try {
        const res = await api<{ data: Container }>(`/api/v1/workspaces/${auth.workspace.id}/containers`, { method: 'POST', body: { name: firstContainerName(site) } })
        await auth.fetchMe()
        return await navigateTo(payFirstPath(res.data.id, stored))
      } catch { /* fall back to the container form */ }
    }
    await navigateTo(afterSignupPath({ redirect, site, intent }))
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
    <p v-if="chosen" class="mt-1 text-sm text-muted">You chose <strong class="text-fg">{{ chosen }}</strong>. Create your account, then pay. You'll confirm your email after. No overage charges.</p>
    <p v-else class="mt-1 text-sm text-muted">Free plan, no card. No overage charges.</p>
    <p v-if="closed" class="mt-4 rounded-lg bg-warn/10 px-3 py-2 text-sm text-warn">
      Sign-up is closed right now. If a workspace invited you, use the email address the invitation was sent to.
    </p>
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
