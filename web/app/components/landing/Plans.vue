<script setup lang="ts">
import { limitPolicySentence } from '~/data/landing/limits'
import { ENTERPRISE, PLANS, shortCount, shownPrice, type BillingPeriod, type CatalogPrices, type Currency, type PlanInfo } from '~/data/landing/plans'
import { periodsFor } from '~/utils/billing-periods'
import { supportLinks } from '~/utils/support'
import { signupLink } from '~/utils/plan-intent'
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

// Currency and billing toggles. The page is built in taka by the month; the visitor switches. Prices come from the
// list the page was built with, then from the price list once it loads (an admin's change wins), matching the
// plan picker and checkout. USD shows only when the admin offers it; taka periods and their discounts are the
// admin's (Settings → Billing), USD is monthly or yearly.
const { info: platform, load: loadPlatform } = usePlatform()
const currency = ref<Currency>('BDT')
const period = ref<BillingPeriod>('month')
const CURRENCIES = computed<Currency[]>(() => (platform.value?.billing?.usd ? ['BDT', 'USD'] : ['BDT']))
const takaPeriods = computed(() => platform.value?.billing?.periods)
const PERIODS = computed(() => periodsFor(currency.value, takaPeriods.value))
watch(CURRENCIES, list => { if (!list.includes(currency.value)) currency.value = 'BDT' })
watch(PERIODS, list => { if (!list.some(x => x.interval === period.value)) period.value = 'month' })
const periodName = (b: BillingPeriod) => t({ month: 'plans.monthly', quarter: 'plans.quarter', half: 'plans.half', year: 'plans.yearly' }[b])
const catalog = ref<CatalogPrices>()
type CatalogPlan = { code: string, bdt: CatalogPrices[string]['bdt'], prices: Record<BillingPeriod, { amount_cents: number } | null> }
const dollars = (price: { amount_cents: number } | null) => (price ? price.amount_cents / 100 : null)
onMounted(() => {
  loadPlatform()
  $fetch<{ data: CatalogPlan[] }>('/api/v1/plans')
    .then(r => {
      catalog.value = Object.fromEntries(r.data.map(p => [p.code, { bdt: p.bdt, usd: { month: dollars(p.prices.month), year: dollars(p.prices.year) } }]))
    })
    .catch(() => {}) // keep the list prices
})
const price = (p: PlanInfo) => shownPrice(p, currency.value, period.value, catalog.value, takaPeriods.value)
// Enterprise: support email first, then WhatsApp; the docs' help page until the platform loads.
const contact = computed(() => {
  const links = supportLinks(platform.value?.company)
  return links.email ?? links.whatsapp ?? '/docs'
})
</script>

<template>
  <section id="plans" aria-labelledby="plans-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="plans-title" index="11" :eyebrow="t('plans.eyebrow')" :title="t('plans.title')">
        {{ t('plans.lede') }}
      </LandingSectionHeading>

      <div class="mt-12 flex flex-wrap items-center justify-center gap-3" data-testid="plan-toggles">
        <div v-if="CURRENCIES.length > 1" class="inline-flex rounded-full border border-line bg-surface p-1 text-sm" role="radiogroup" :aria-label="t('plans.currency')">
          <button
            v-for="c in CURRENCIES" :key="c" type="button" role="radio" :aria-checked="currency === c"
            class="mono rounded-full px-4 py-1.5 transition-colors" :class="currency === c ? 'bg-accent font-semibold text-on-accent' : 'text-muted hover:text-fg'"
            @click="currency = c"
          >
            {{ c === 'BDT' ? '৳ BDT' : '$ USD' }}
          </button>
        </div>
        <div class="inline-flex flex-wrap justify-center rounded-3xl border border-line bg-surface p-1 text-sm sm:rounded-full" role="radiogroup" :aria-label="t('plans.billing')">
          <button
            v-for="b in PERIODS" :key="b.interval" type="button" role="radio" :aria-checked="period === b.interval"
            class="rounded-full px-4 py-1.5 transition-colors" :class="period === b.interval ? 'bg-accent font-semibold text-on-accent' : 'text-muted hover:text-fg'"
            @click="period = b.interval"
          >
            {{ periodName(b.interval) }}
            <span v-if="b.discount" class="mono ml-1 text-[11px]" :class="period === b.interval ? '' : 'text-signal'" data-testid="plan-saving">−{{ b.discount }}%</span>
          </button>
        </div>
      </div>

      <ul class="mt-8 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        <li
          v-for="p in PLANS"
          :key="p.code"
          class="card relative flex flex-col p-6 sm:p-7"
          :class="p.featured ? 'border-signal/40 bg-[linear-gradient(180deg,color-mix(in_oklab,var(--color-signal)_6%,var(--color-surface))_0%,var(--color-surface)_45%)]' : ''"
        >
          <div class="flex items-baseline justify-between gap-3">
            <h3 class="font-display text-2xl font-semibold text-fg">{{ p.name }}</h3>
            <span v-if="p.featured" class="mono rounded-full bg-signal px-2.5 py-0.5 text-[11px] font-semibold text-ink" data-testid="plan-most-popular">
              {{ t('plans.mostPopular') }}
            </span>
          </div>
          <p class="mt-1.5 text-sm text-muted">{{ t(`plans.blurbs.${p.code}`) }}</p>

          <p class="mt-5 flex items-baseline gap-1.5">
            <span class="font-display text-4xl font-semibold tracking-tight text-fg" data-testid="plan-price">{{ price(p).perMonth }}</span>
            <span class="text-sm text-muted">{{ t('plans.perMonth') }}</span>
          </p>
          <p class="mono mt-1 text-xs text-muted" data-testid="plan-price-note">
            <template v-if="!p.bdtMonth">{{ t('plans.freeForever') }}</template>
            <template v-else-if="price(p).billed && price(p).months === 12">{{ t('plans.billedYearly', { price: price(p).billed }) }}</template>
            <template v-else-if="price(p).billed">{{ t('plans.billedEvery', { price: price(p).billed, months: price(p).months }) }}</template>
            <template v-else>{{ t('plans.billedMonthly') }}</template>
          </p>

          <dl class="mono mt-6 divide-y divide-line border-y border-line text-[13px]">
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">{{ t('plans.requestsPerMonth') }}</dt>
              <dd class="text-right">
                <span class="text-lg text-fg">{{ fmt(p.requests) }}</span>
                <span v-if="price(p).per1k" class="block text-xs text-muted" data-testid="plan-per-1k">{{ t('plans.perThousand', { amount: price(p).per1k }) }}</span>
              </dd>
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
            :to="signupLink(p.code, period, currency)"
            class="mt-7"
            :class="p.featured ? 'btn-primary' : 'btn-ghost'"
            :aria-label="t('plans.chooseAria', { plan: p.name })"
          >
            {{ t('plans.choose', { plan: p.name }) }}
          </NuxtLink>
        </li>
      </ul>

      <div class="card mt-4 flex flex-col gap-4 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-7" data-testid="plan-enterprise">
        <div>
          <h3 class="font-display text-2xl font-semibold text-fg">
            {{ t('plans.enterprise.title') }}
            <span class="mono ml-2 text-sm font-normal text-muted">{{ t('plans.enterprise.from', { amount: fmt(ENTERPRISE.fromBdt) }) }}</span>
          </h3>
          <p class="mt-1.5 text-sm text-muted">{{ t('plans.enterprise.body', { requests: shortCount(ENTERPRISE.requests) }) }}</p>
        </div>
        <a :href="contact" class="btn-ghost shrink-0" :aria-label="t('plans.enterprise.ctaAria')">{{ t('plans.enterprise.cta') }}</a>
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
