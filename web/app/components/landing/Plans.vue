<script setup lang="ts">
import { limitPolicySentence } from '~/data/landing/limits'
import { LANDING_CODES, shortCount } from '~/data/landing/plans'
import {
  PAGES_PER_VISIT,
  REQUESTS_PER_PAGE,
  VISITORS_MAX,
  VISITORS_MIN,
  estimateMonthlyRequests,
  recommendPlan,
  sliderToVisitors,
} from '~/utils/landing/estimate'

const { t } = useI18n()
const localePath = useLocalePath()
// Latin digits with Western grouping in every language, so numbers read the same on / and /bn.
const nf = new Intl.NumberFormat('en-US')
const fmt = (n: number) => nf.format(n)

// The plans: the built-in lineup in the built page, then every plan on sale once the price list loads (an admin's
// change wins, matching the plan picker and checkout). This section shows a short list; /pricing shows them all.
const { plans, catalog, load } = usePlanCatalog()
const shown = computed(() => {
  const picked = plans.value.filter(p => LANDING_CODES.includes(p.code))
  return picked.length >= 3 ? picked : plans.value.slice(0, 4)
})
const largest = computed(() => Math.max(...plans.value.map(p => p.requests)))

const STEPS = 100
const pos = ref(40) // fixed start so server and client render the same
const visitors = computed(() => sliderToVisitors(pos.value, STEPS))
const requests = computed(() => estimateMonthlyRequests(visitors.value))
const recommended = computed(() => {
  const code = recommendPlan(requests.value, plans.value)
  return code === 'contact' ? t('plans.customPlan') : plans.value.find(p => p.code === code)!.name
})

const { loadPlatform, currency, period, currencies, takaPeriods, periods, periodName } = usePriceToggles()
onMounted(() => {
  loadPlatform()
  load()
})
</script>

<template>
  <section id="plans" aria-labelledby="plans-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="plans-title" index="12" :eyebrow="t('plans.eyebrow')" :title="t('plans.title')">
        {{ t('plans.lede') }}
      </LandingSectionHeading>

      <PricingToggles v-model:currency="currency" v-model:period="period" class="mt-12" :currencies="currencies" :periods="periods" :period-name="periodName" />

      <ul class="mt-8 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <PricingPlanCard v-for="p in shown" :key="p.code" :plan="p" :currency="currency" :period="period" :catalog="catalog" :periods="takaPeriods" />
      </ul>

      <p class="mt-6 text-center">
        <NuxtLink :to="localePath('/pricing')" class="text-sm font-medium text-server underline underline-offset-4 hover:decoration-2" data-testid="all-plans-link">
          {{ t('pricing.seeAll', { n: plans.length }) }} →
        </NuxtLink>
      </p>

      <div class="card mt-4 flex flex-col gap-4 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-7" data-testid="plan-enterprise">
        <div>
          <h3 class="font-display text-2xl font-semibold text-fg">
            {{ t('pricing.custom.title') }}
          </h3>
          <p class="mt-1.5 text-sm text-muted">{{ t('pricing.custom.body', { requests: shortCount(largest) }) }}</p>
        </div>
        <NuxtLink :to="`${localePath('/pricing')}#custom-plan`" class="btn-ghost shrink-0" :aria-label="t('plans.enterprise.ctaAria')">{{ t('pricing.tile.cta') }}</NuxtLink>
      </div>

      <p class="mt-8 text-sm leading-relaxed text-muted">
        {{ limitPolicySentence(t) }}
      </p>

      <details class="card mt-6 p-5 text-sm">
        <summary class="cursor-pointer text-fg">{{ t('plans.requestQuestion') }}</summary>
        <p class="mt-3 leading-relaxed text-muted">
          {{ t('plans.requestAnswer', { perPage: REQUESTS_PER_PAGE }) }}
        </p>
      </details>

      <div class="card mt-6 p-6 sm:p-7">
        <label for="plans-visitors" class="block text-sm text-fg">
          {{ t('plans.visitors') }} <span class="mono ml-1" aria-hidden="true">{{ fmt(visitors) }}</span>
        </label>
        <input
          id="plans-visitors"
          v-model.number="pos"
          type="range"
          min="0"
          :max="STEPS"
          step="1"
          class="mt-4 w-full accent-signal"
          :aria-valuetext="t('plans.visitorsValue', { n: fmt(visitors) })"
        >
        <div class="mono mt-1 flex justify-between text-[11px] text-muted" aria-hidden="true">
          <span>{{ fmt(VISITORS_MIN) }}</span>
          <span>{{ fmt(VISITORS_MAX) }}</span>
        </div>
        <output for="plans-visitors" aria-live="polite" class="mono mt-4 block text-lg text-fg">
          {{ t('plans.estimate', { requests: fmt(requests), plan: recommended }) }}
        </output>
        <p class="mono mt-1 text-xs text-muted">{{ t('plans.formula', { pages: PAGES_PER_VISIT, perPage: REQUESTS_PER_PAGE }) }}</p>
      </div>

      <p class="mono mt-8 flex items-center gap-2 text-[12.5px] text-muted">
        <span class="text-signal" aria-hidden="true">✓</span>{{ t('plans.builtIn') }}
      </p>
    </div>
  </section>
</template>
