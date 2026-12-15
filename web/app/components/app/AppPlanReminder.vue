<script setup lang="ts">
import type { CatalogPrices } from '~/data/landing/plans'
import { intentSummary, offeredIntent, upgradeQuery, type PlanIntent } from '~/utils/plan-intent'

/**
 * The plan picked on the pricing table and not paid for yet. The container stays on Free meanwhile;
 * this offers to finish paying, or to stay on Free (which ends the reminder).
 */
const props = defineProps<{ intent: PlanIntent, firstContainerId: string | null }>()

const auth = useAuth()
const toast = useToast()
const busy = ref(false)
const catalog = ref<CatalogPrices>()
type CatalogPlan = { code: string, bdt: CatalogPrices[string]['bdt'], prices: Record<'month' | 'year', { amount_cents: number } | null> }
const dollars = (price: { amount_cents: number } | null) => (price ? price.amount_cents / 100 : null)
onMounted(() => {
  $fetch<{ data: CatalogPlan[] }>('/api/v1/plans')
    .then(r => { catalog.value = Object.fromEntries(r.data.map(p => [p.code, { bdt: p.bdt, usd: { month: dollars(p.prices.month), year: dollars(p.prices.year) } }])) })
    .catch(() => {}) // keep the list price
})
const { info: platform, load: loadPlatform } = usePlatform()
onMounted(() => loadPlatform())
const chosen = computed(() => {
  const billing = platform.value?.billing
  return intentSummary(offeredIntent(props.intent, billing), catalog.value, billing?.periods) ?? props.intent.plan
})
const planName = computed(() => chosen.value.split(' · ')[0])
const payNow = computed(() => (props.firstContainerId
  ? { path: `/app/containers/${props.firstContainerId}`, query: upgradeQuery(props.intent) }
  : '/app/containers/new'))

async function stayOnFree() {
  busy.value = true
  try {
    await api('/api/v1/me/intended-plan', { method: 'DELETE' })
    await auth.fetchMe()
  } catch (e) { toast.bad(toApiError(e).message) } finally { busy.value = false }
}
</script>

<template>
  <div class="card flex flex-col gap-4 border-signal/40 bg-signal/5 p-5 sm:flex-row sm:items-center sm:justify-between" data-testid="plan-reminder">
    <div>
      <p class="font-display font-semibold">Finish paying for {{ planName }}</p>
      <p class="mt-1 text-sm text-muted">
        You chose <strong class="text-fg">{{ chosen }}</strong>.
        <template v-if="firstContainerId">Your container is on Free until you pay.</template>
        <template v-else>Create your container first; you'll pay right after.</template>
      </p>
    </div>
    <div class="flex shrink-0 gap-2">
      <button class="btn-ghost" :disabled="busy" @click="stayOnFree">Stay on Free</button>
      <NuxtLink :to="payNow" class="btn-primary">{{ firstContainerId ? 'Pay now' : 'Create container' }}</NuxtLink>
    </div>
  </div>
</template>
