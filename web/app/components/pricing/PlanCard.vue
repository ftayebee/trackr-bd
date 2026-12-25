<script setup lang="ts">
import { shownPrice, type BillingPeriod, type CatalogPrices, type Currency, type PlanInfo } from '~/data/landing/plans'
import { featureLabel } from '~/data/pricing/features'
import type { PeriodInfo } from '~/utils/billing-periods'
import { signupLink } from '~/utils/plan-intent'

const props = defineProps<{
  plan: PlanInfo
  currency: Currency
  period: BillingPeriod
  catalog?: CatalogPrices
  periods?: PeriodInfo[]
  /** List the plan's features under its limits (the pricing page). */
  showFeatures?: boolean
}>()

const { t, te } = useI18n()
const nf = new Intl.NumberFormat('en-US')
const days = (n: number) => t(n === 1 ? 'plans.dayOne' : 'plans.dayMany', { n })
const price = computed(() => shownPrice(props.plan, props.currency, props.period, props.catalog, props.periods))
// A plan with no USD price is sold in taka only.
const takaOnly = computed(() => props.currency === 'USD' && props.plan.usd === false)
const isFree = computed(() => !props.plan.bdtMonth && props.plan.code === 'free')
// Admin-added plans have no written blurb: say what they are for in numbers.
const blurb = computed(() => {
  const k = `plans.blurbs.${props.plan.code}`
  return te(k) ? t(k) : t('pricing.blurbFallback', { requests: nf.format(props.plan.requests), domains: props.plan.domains })
})
</script>

<template>
  <li
    class="card relative flex flex-col p-6 sm:p-7"
    :class="plan.featured ? 'border-signal/40 bg-[linear-gradient(180deg,color-mix(in_oklab,var(--color-signal)_6%,var(--color-surface))_0%,var(--color-surface)_45%)]' : ''"
    :data-plan="plan.code"
  >
    <div class="flex items-baseline justify-between gap-3">
      <h3 class="font-display text-2xl font-semibold text-fg">{{ plan.name }}</h3>
      <span v-if="plan.featured" class="mono rounded-full bg-signal px-2.5 py-0.5 text-[11px] font-semibold text-ink" data-testid="plan-most-popular">
        {{ t('plans.mostPopular') }}
      </span>
    </div>
    <p class="mt-1.5 text-sm text-muted">{{ blurb }}</p>

    <template v-if="takaOnly">
      <p class="mt-5 font-display text-2xl font-semibold text-muted" data-testid="plan-price">—</p>
      <p class="mono mt-1 text-xs text-muted">{{ t('pricing.takaOnly') }}</p>
    </template>
    <template v-else>
      <p class="mt-5 flex items-baseline gap-1.5">
        <span class="font-display text-4xl font-semibold tracking-tight text-fg" data-testid="plan-price">{{ price.perMonth }}</span>
        <span class="text-sm text-muted">{{ t('plans.perMonth') }}</span>
      </p>
      <p class="mono mt-1 text-xs text-muted" data-testid="plan-price-note">
        <template v-if="isFree">{{ t('plans.freeForever') }}</template>
        <template v-else-if="price.billed && price.months === 12">{{ t('plans.billedYearly', { price: price.billed }) }}</template>
        <template v-else-if="price.billed">{{ t('plans.billedEvery', { price: price.billed, months: price.months }) }}</template>
        <template v-else>{{ t('plans.billedMonthly') }}</template>
      </p>
    </template>

    <dl class="mono mt-6 divide-y divide-line border-y border-line text-[13px]">
      <div class="flex items-baseline justify-between py-3">
        <dt class="text-muted">{{ t('plans.requestsPerMonth') }}</dt>
        <dd class="text-right">
          <span class="text-lg text-fg">{{ nf.format(plan.requests) }}</span>
          <span v-if="price.per1k && !takaOnly" class="block text-xs text-muted" data-testid="plan-per-1k">{{ t('plans.perThousand', { amount: price.per1k }) }}</span>
        </dd>
      </div>
      <div v-if="plan.containers !== undefined" class="flex items-baseline justify-between py-3" data-testid="plan-containers">
        <dt class="text-muted">{{ t('plans.containers') }}</dt>
        <dd class="text-fg">{{ plan.containers === null ? t('plans.unlimited') : plan.containers }}</dd>
      </div>
      <div class="flex items-baseline justify-between py-3">
        <dt class="text-muted">{{ t('plans.customDomains') }}</dt>
        <dd class="text-fg">{{ plan.domains }}</dd>
      </div>
      <div class="flex items-baseline justify-between py-3">
        <dt class="text-muted">{{ t('plans.logRetention') }}</dt>
        <dd class="shrink-0" :class="plan.logsDays ? 'text-fg' : 'text-muted'">{{ plan.logsDays ? days(plan.logsDays) : t('plans.none') }}</dd>
      </div>
    </dl>

    <ul v-if="showFeatures && plan.features?.length" class="mt-5 space-y-2 text-sm" data-testid="plan-features">
      <li v-for="f in plan.features" :key="f" class="flex items-start gap-2 text-fg">
        <span class="mt-px text-signal" aria-hidden="true">✓</span>{{ featureLabel(t, te, f) }}
      </li>
    </ul>

    <div class="mt-auto pt-7">
      <NuxtLink
        v-if="isFree"
        to="/register"
        class="btn-primary w-full"
        :aria-label="t('plans.startFreeAria', { plan: plan.name })"
      >
        {{ t('common.startFree') }}
      </NuxtLink>
      <NuxtLink
        v-else
        :to="signupLink(plan.code, period, takaOnly ? 'BDT' : currency)"
        class="w-full"
        :class="plan.featured ? 'btn-primary' : 'btn-ghost'"
        :aria-label="t('plans.chooseAria', { plan: plan.name })"
      >
        {{ t('plans.choose', { plan: plan.name }) }}
      </NuxtLink>
    </div>
  </li>
</template>
