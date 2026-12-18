<script setup lang="ts">
import type { BillingPeriod, Currency } from '~/data/landing/plans'
import type { PeriodInfo } from '~/utils/billing-periods'

defineProps<{ currencies: Currency[], periods: PeriodInfo[], periodName: (b: BillingPeriod) => string }>()
const currency = defineModel<Currency>('currency', { required: true })
const period = defineModel<BillingPeriod>('period', { required: true })
const { t } = useI18n()
</script>

<template>
  <div class="flex flex-wrap items-center justify-center gap-3" data-testid="plan-toggles">
    <div v-if="currencies.length > 1" class="inline-flex rounded-full border border-line bg-surface p-1 text-sm" role="radiogroup" :aria-label="t('plans.currency')">
      <button
        v-for="c in currencies" :key="c" type="button" role="radio" :aria-checked="currency === c"
        class="mono rounded-full px-4 py-1.5 transition-colors" :class="currency === c ? 'bg-accent font-semibold text-on-accent' : 'text-muted hover:text-fg'"
        @click="currency = c"
      >
        {{ c === 'BDT' ? '৳ BDT' : '$ USD' }}
      </button>
    </div>
    <div class="inline-flex flex-wrap justify-center rounded-3xl border border-line bg-surface p-1 text-sm sm:rounded-full" role="radiogroup" :aria-label="t('plans.billing')">
      <button
        v-for="b in periods" :key="b.interval" type="button" role="radio" :aria-checked="period === b.interval"
        class="rounded-full px-4 py-1.5 transition-colors" :class="period === b.interval ? 'bg-accent font-semibold text-on-accent' : 'text-muted hover:text-fg'"
        @click="period = b.interval"
      >
        {{ periodName(b.interval) }}
        <span v-if="b.discount" class="mono ml-1 text-[11px]" :class="period === b.interval ? '' : 'text-signal'" data-testid="plan-saving">−{{ b.discount }}%</span>
      </button>
    </div>
  </div>
</template>
