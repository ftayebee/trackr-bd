<script setup lang="ts">
import { LIMIT_POLICY, limitPolicySentence } from '~/data/landing/limits'
import { PLANS } from '~/data/landing/plans'
import { estimateMonthlyRequests, recommendPlan, sliderToVisitors } from '~/utils/landing/estimate'

const nf = new Intl.NumberFormat('en-US')
const fmt = (n: number) => nf.format(n)

const shared = [
  'Built-in URL for every container',
]

const STEPS = 100
const pos = ref(40) // fixed start so server and client render the same
const visitors = computed(() => sliderToVisitors(pos.value, STEPS))
const requests = computed(() => estimateMonthlyRequests(visitors.value))
const recommended = computed(() => {
  const code = recommendPlan(requests.value)
  return code === 'contact' ? 'Custom plan at launch' : PLANS.find(p => p.code === code)!.name
})
</script>

<template>
  <section id="plans" aria-labelledby="plans-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="plans-title" index="11" eyebrow="Plans" title="Limits first. Pricing announced at launch.">
        These are the planned limits. Prices aren't set yet; we'll announce them at launch.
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
            <span v-if="p.featured" class="mono text-[11px] uppercase tracking-[0.1em] text-signal">with logs</span>
          </div>
          <p class="mt-1.5 text-sm text-muted">{{ p.blurb }}</p>

          <dl class="mono mt-6 divide-y divide-line border-y border-line text-[13px]">
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">requests / month</dt>
              <dd class="text-lg text-fg">{{ fmt(p.requests) }}</dd>
            </div>
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">custom domains</dt>
              <dd class="text-fg">{{ p.domains }}</dd>
            </div>
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">request logs</dt>
              <dd :class="p.logsDays ? 'text-fg' : 'text-muted'">{{ p.logsDays ? `${p.logsDays} ${p.logsDays === 1 ? 'day' : 'days'}` : 'none' }}</dd>
            </div>
          </dl>

          <NuxtLink
            v-if="p.code === 'free'"
            to="/register"
            class="btn-primary mt-7"
            :aria-label="`Start free on the ${p.name} plan`"
          >
            Start free
          </NuxtLink>
          <p v-else class="mono mt-7 rounded-lg border border-dashed border-line-2 px-4 py-2.5 text-center text-xs text-muted">
            Pricing announced at launch
          </p>
        </li>
      </ul>

      <p class="mt-8 text-sm leading-relaxed text-muted">
        {{ limitPolicySentence() }}
        <span class="mono ml-1 inline-block rounded-full border border-server/40 bg-server/10 px-2 py-0.5 align-middle text-[11px] tracking-wide text-server">{{ LIMIT_POLICY.status }}</span>
      </p>

      <details class="card mt-6 p-5 text-sm">
        <summary class="cursor-pointer text-fg">What's a request?</summary>
        <p class="mt-3 leading-relaxed text-muted">
          Every hit your website sends to your server container counts as one request: a GA4 event, a Meta event, or a script loaded through your tracking domain. A typical page view sends 2 or more, so the estimate below assumes 2 per page.
        </p>
      </details>

      <div class="card mt-6 p-6 sm:p-7">
        <label for="plans-visitors" class="block text-sm text-fg">
          Monthly visitors <span class="mono ml-1" aria-hidden="true">{{ fmt(visitors) }}</span>
        </label>
        <input
          id="plans-visitors"
          v-model.number="pos"
          type="range"
          min="0"
          :max="STEPS"
          step="1"
          class="mt-4 w-full accent-signal"
          :aria-valuetext="`${fmt(visitors)} visitors per month`"
        >
        <div class="mono mt-1 flex justify-between text-[11px] text-muted" aria-hidden="true">
          <span>1,000</span>
          <span>2,000,000</span>
        </div>
        <output for="plans-visitors" aria-live="polite" class="mono mt-4 block text-lg text-fg">
          ≈ {{ fmt(requests) }} requests/month → {{ recommended }}
        </output>
        <p class="mono mt-1 text-xs text-muted">visitors × 3 pages × 2 requests</p>
      </div>

      <div class="mt-8 flex flex-col gap-4 rounded-[var(--radius-card)] border border-line bg-ink-2 px-6 py-5 md:flex-row md:items-center md:justify-between">
        <p class="text-sm text-fg">On every plan</p>
        <ul class="mono flex flex-wrap gap-x-6 gap-y-2 text-[12.5px] text-muted">
          <li v-for="s in shared" :key="s" class="flex items-center gap-2">
            <span class="text-signal" aria-hidden="true">✓</span>{{ s }}
          </li>
        </ul>
      </div>
    </div>
  </section>
</template>
