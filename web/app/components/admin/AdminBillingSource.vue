<script setup lang="ts">
/**
 * Taka (EPS, bKash, SSLCommerz, paid by hand) or Paddle (USD): the two billing systems keep their own
 * subscriptions and invoices, so the admin Subscriptions and Invoices pages show one at a time. Taka comes first:
 * it is how customers in Bangladesh pay. The choice is ?source=paddle in the URL; switching clears the filters.
 */
const route = useRoute()
const router = useRouter()
const source = computed<'taka' | 'paddle'>(() => (route.query.source === 'paddle' ? 'paddle' : 'taka'))
function set(s: 'taka' | 'paddle') {
  if (s === source.value) return
  router.replace({ query: s === 'paddle' ? { source: 'paddle' } : {} })
}
</script>

<template>
  <div class="flex w-fit gap-1 rounded-xl border border-line bg-surface p-1 text-sm" role="group" aria-label="Billing system">
    <button v-for="t in [['taka', 'Taka (BDT)'], ['paddle', 'Paddle (USD)']] as const" :key="t[0]" type="button"
      class="rounded-lg px-3 py-1.5 font-medium" :class="source === t[0] ? 'bg-signal/10 text-signal' : 'text-muted hover:text-fg'"
      :aria-pressed="source === t[0]" @click="set(t[0])">
      {{ t[1] }}
    </button>
  </div>
</template>
