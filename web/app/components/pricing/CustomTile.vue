<script setup lang="ts">
import { shortCount } from '~/data/landing/plans'

/**
 * The last tile of the plan grid. It spans whatever is left of the last row, so the grid never shows an empty cell:
 * with 9 plans it is a full-width banner on 3 columns and one card on 2. Laid out by its own width (a container query).
 */
const props = defineProps<{ count: number, largest: number }>()
const { t } = useI18n()
const span = computed(() => {
  const sm = props.count % 2 === 0 ? 'sm:col-span-2' : 'sm:col-span-1'
  const lg = ({ 0: 'lg:col-span-3', 1: 'lg:col-span-2', 2: 'lg:col-span-1' } as const)[props.count % 3 as 0 | 1 | 2]
  return `${sm} ${lg}`
})
const points = computed(() => [
  t('pricing.tile.points.traffic', { requests: shortCount(props.largest) }),
  t('pricing.tile.points.domains'),
  t('pricing.tile.points.price'),
])
</script>

<template>
  <li class="@container card relative overflow-hidden p-6 sm:p-7" :class="span" data-testid="plan-custom-tile">
    <div class="pointer-events-none absolute -right-20 -top-20 h-56 w-56 rounded-full bg-[radial-gradient(closest-side,color-mix(in_oklab,var(--color-signal)_14%,transparent),transparent)]" aria-hidden="true" />
    <div class="relative flex h-full flex-col gap-6 @2xl:flex-row @2xl:items-center @2xl:justify-between">
      <div>
        <p class="mono text-[11px] uppercase tracking-[0.14em] text-signal">{{ t('pricing.tile.eyebrow') }}</p>
        <h3 class="mt-2 font-display text-2xl font-semibold text-fg">{{ t('pricing.tile.title') }}</h3>
        <p class="mt-1.5 max-w-xl text-sm text-muted">{{ t('pricing.tile.body') }}</p>
        <ul class="mt-5 grid gap-2 text-sm @2xl:grid-cols-3 @2xl:gap-x-6">
          <li v-for="p in points" :key="p" class="flex items-start gap-2 text-fg">
            <span class="mt-px text-signal" aria-hidden="true">✓</span>{{ p }}
          </li>
        </ul>
      </div>
      <a href="#custom-plan" class="btn-primary mt-auto shrink-0 @2xl:mt-0" data-testid="custom-plan-cta">{{ t('pricing.tile.cta') }}</a>
    </div>
  </li>
</template>
