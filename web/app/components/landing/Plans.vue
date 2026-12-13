<script setup lang="ts">
import { limitPolicySentence } from '~/data/landing/limits'
import { DEFAULT_BDT_PER_USD, PLANS, homepageBdt, type CatalogBdt } from '~/data/landing/plans'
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
// Latin digits with Western grouping in every language, so numbers read the same on / and /bn.
const nf = new Intl.NumberFormat('en-US')
const fmt = (n: number) => nf.format(n)

const STEPS = 100
const pos = ref(40) // fixed start so server and client render the same
const visitors = computed(() => sliderToVisitors(pos.value, STEPS))
const requests = computed(() => estimateMonthlyRequests(visitors.value))
const recommended = computed(() => {
  const code = recommendPlan(requests.value)
  return code === 'contact' ? t('plans.customPlan') : PLANS.find(p => p.code === code)!.name
})
const days = (n: number) => t(n === 1 ? 'plans.dayOne' : 'plans.dayMany', { n })

// Taka beside dollars: the prerendered page uses the default rate; once loaded, the price list's taka (an admin-set
// taka price, else dollars at the admin's rate), so the homepage matches the plan picker and taka checkout.
const { info: platform, load: loadPlatform } = usePlatform()
const catalog = ref<CatalogBdt>()
onMounted(() => {
  loadPlatform()
  $fetch<{ data: { code: string, bdt: CatalogBdt[string] }[] }>('/api/v1/plans')
    .then(r => { catalog.value = Object.fromEntries(r.data.map(p => [p.code, p.bdt])) })
    .catch(() => {}) // keep the rate estimate
})
const rate = computed(() => platform.value?.bdt_per_usd || DEFAULT_BDT_PER_USD)
const bdt = (code: string, usd: number) => fmt(homepageBdt(code, usd, rate.value, catalog.value))
const usd = (n: number) => `$${fmt(n)}`
</script>

<template>
  <section id="plans" aria-labelledby="plans-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="plans-title" index="11" :eyebrow="t('plans.eyebrow')" :title="t('plans.title')">
        {{ t('plans.lede') }}
      </LandingSectionHeading>

      <ul class="mt-14 grid gap-4 md:grid-cols-3">
        <li
          v-for="p in PLANS"
          :key="p.code"
          class="card relative flex flex-col p-6 sm:p-7"
          :class="p.featured ? 'border-signal/40 bg-[linear-gradient(180deg,color-mix(in_oklab,var(--color-signal)_6%,var(--color-surface))_0%,var(--color-surface)_45%)]' : ''"
        >
          <div class="flex items-baseline justify-between gap-3">
            <h3 class="font-display text-2xl font-semibold text-fg">{{ p.name }}</h3>
          </div>
          <p class="mt-1.5 text-sm text-muted">{{ t(`plans.blurbs.${p.code}`) }}</p>

          <p class="mt-5 flex items-baseline gap-1.5">
            <span class="font-display text-4xl font-semibold tracking-tight text-fg">{{ usd(p.usdMonth) }}</span>
            <span class="text-sm text-muted">{{ t('plans.perMonth') }}</span>
          </p>
          <p class="mono mt-1 text-xs text-muted" data-testid="plan-price-note">
            <template v-if="p.usdMonth">{{ t('plans.approxBdt', { amount: bdt(p.code, p.usdMonth) }) }} · {{ t('plans.perYear', { price: usd(p.usdYear) }) }}</template>
            <template v-else>{{ t('plans.freeForever') }}</template>
          </p>

          <dl class="mono mt-6 divide-y divide-line border-y border-line text-[13px]">
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">{{ t('plans.requestsPerMonth') }}</dt>
              <dd class="text-lg text-fg">{{ fmt(p.requests) }}</dd>
            </div>
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">{{ t('plans.customDomains') }}</dt>
              <dd class="text-fg">{{ p.domains }}</dd>
            </div>
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">{{ t('plans.logRetention') }}</dt>
              <dd class="shrink-0" :class="p.logsDays ? 'text-fg' : 'text-muted'">{{ p.logsDays ? days(p.logsDays) : t('plans.none') }}</dd>
            </div>
          </dl>

          <NuxtLink
            v-if="p.code === 'free'"
            to="/register"
            class="btn-primary mt-7"
            :aria-label="t('plans.startFreeAria', { plan: p.name })"
          >
            {{ t('common.startFree') }}
          </NuxtLink>
          <NuxtLink
            v-else
            to="/register"
            class="mt-7"
            :class="p.featured ? 'btn-primary' : 'btn-ghost'"
            :aria-label="t('plans.chooseAria', { plan: p.name })"
          >
            {{ t('plans.choose', { plan: p.name }) }}
          </NuxtLink>
        </li>
      </ul>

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
