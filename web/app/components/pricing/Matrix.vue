<script setup lang="ts">
import { shownPrice, type BillingPeriod, type CatalogPrices, type Currency, type PlanInfo } from '~/data/landing/plans'
import { featureKeys, featureLabel } from '~/data/pricing/features'
import type { PeriodInfo } from '~/utils/billing-periods'
import { signupLink } from '~/utils/plan-intent'

const props = defineProps<{
  plans: PlanInfo[]
  currency: Currency
  period: BillingPeriod
  catalog?: CatalogPrices
  periods?: PeriodInfo[]
}>()

const { t, te } = useI18n()
const nf = new Intl.NumberFormat('en-US')
const days = (n: number) => t(n === 1 ? 'plans.dayOne' : 'plans.dayMany', { n })
const price = (p: PlanInfo) => shownPrice(p, props.currency, props.period, props.catalog, props.periods)
const takaOnly = (p: PlanInfo) => props.currency === 'USD' && p.usd === false
const features = computed(() => featureKeys(props.plans))
// Only rows that tell plans apart, or that some plan has.
const listed = computed(() => features.value.filter(k => props.plans.some(p => p.features?.includes(k))))
</script>

<template>
  <div class="relative overflow-x-auto rounded-2xl border border-line" role="region" aria-labelledby="matrix-title" tabindex="0" data-testid="plan-matrix">
    <table class="w-full border-collapse text-left text-sm" :style="{ minWidth: `${200 + plans.length * 130}px` }">
      <thead>
        <tr>
          <th scope="col" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-4 font-medium text-muted">{{ t('pricing.matrix.plan') }}</th>
          <th v-for="p in plans" :key="p.code" scope="col" class="px-4 py-4 align-bottom" :class="p.featured ? 'bg-signal/5' : ''">
            <span class="block font-display text-base font-semibold text-fg">{{ p.name }}</span>
            <span v-if="p.featured" class="mono mt-1 inline-block rounded-full bg-signal px-2 py-0.5 text-[10px] font-semibold text-ink">{{ t('plans.mostPopular') }}</span>
          </th>
        </tr>
      </thead>
      <tbody class="mono text-[13px] [&_td]:whitespace-nowrap">
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ t('pricing.matrix.price') }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3" :class="p.featured ? 'bg-signal/5' : ''">
            <template v-if="takaOnly(p)"><span class="text-muted">{{ t('pricing.takaOnly') }}</span></template>
            <template v-else>
              <span class="text-base text-fg">{{ price(p).perMonth }}</span> <span class="text-muted">{{ t('plans.perMonth') }}</span>
              <span v-if="price(p).billed" class="block text-[11px] text-muted">{{ price(p).billed }} / {{ price(p).months }} {{ t('pricing.matrix.months') }}</span>
            </template>
          </td>
        </tr>
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ t('pricing.matrix.requests') }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3 text-fg" :class="p.featured ? 'bg-signal/5' : ''">{{ nf.format(p.requests) }}</td>
        </tr>
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ t('pricing.matrix.per1k') }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3 text-muted" :class="p.featured ? 'bg-signal/5' : ''">{{ (!takaOnly(p) && price(p).per1k) || '—' }}</td>
        </tr>
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ t('pricing.matrix.domains') }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3 text-fg" :class="p.featured ? 'bg-signal/5' : ''">{{ p.domains }}</td>
        </tr>
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ t('pricing.matrix.logs') }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3" :class="[p.logsDays ? 'text-fg' : 'text-muted', p.featured ? 'bg-signal/5' : '']">{{ p.logsDays ? days(p.logsDays) : '—' }}</td>
        </tr>
        <tr v-if="plans.some(p => p.replicas)" class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">
            {{ t('pricing.matrix.instances') }}
            <span class="block text-[11px] font-normal text-muted">{{ t('pricing.matrix.instancesHint') }}</span>
          </th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3 text-fg" :class="p.featured ? 'bg-signal/5' : ''">{{ p.replicas ?? 1 }}</td>
        </tr>
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ t('pricing.matrix.builtInUrl') }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3 text-signal" :class="p.featured ? 'bg-signal/5' : ''"><span aria-hidden="true">✓</span><span class="sr-only">{{ t('pricing.yes') }}</span></td>
        </tr>
        <tr v-for="f in listed" :key="f" class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-3 font-sans font-medium text-fg">{{ featureLabel(t, te, f) }}</th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-3" :class="p.featured ? 'bg-signal/5' : ''">
            <template v-if="p.features?.includes(f)"><span class="text-signal" aria-hidden="true">✓</span><span class="sr-only">{{ t('pricing.yes') }}</span></template>
            <template v-else><span class="text-muted" aria-hidden="true">—</span><span class="sr-only">{{ t('pricing.no') }}</span></template>
          </td>
        </tr>
        <tr class="border-t border-line">
          <th scope="row" class="sticky left-0 z-10 min-w-44 bg-ink px-5 py-4"><span class="sr-only">{{ t('pricing.matrix.choose') }}</span></th>
          <td v-for="p in plans" :key="p.code" class="px-4 py-4 font-sans" :class="p.featured ? 'bg-signal/5' : ''">
            <NuxtLink
              :to="p.code === 'free' ? '/register' : signupLink(p.code, period, takaOnly(p) ? 'BDT' : currency)"
              class="whitespace-nowrap px-3 py-1.5 text-xs" :class="p.featured ? 'btn-primary' : 'btn-ghost'"
              :aria-label="t('plans.chooseAria', { plan: p.name })"
            >
              {{ p.code === 'free' ? t('common.startFree') : t('plans.choose', { plan: p.name }) }}
            </NuxtLink>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
