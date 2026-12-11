<script setup lang="ts">
interface Plan {
  name: string
  blurb: string
  requests: string
  domains: string
  logs?: string
  featured?: boolean
}

// Limits only. Prices are not decided yet, so none are shown.
const plans: Plan[] = [
  { name: 'Free', blurb: 'One site, getting started.', requests: '10,000', domains: '1' },
  { name: 'Pro', blurb: 'Production traffic and debugging.', requests: '500,000', domains: '2', logs: '3 days', featured: true },
  { name: 'Business', blurb: 'Many sites, one workspace.', requests: '5,000,000', domains: '20' },
]

const shared = [
  'Auto-upgrade off by default',
  'Warnings at 80% and 100%',
  'Over the limit: soft block, never deleted',
  'Built-in URL for every container',
]
</script>

<template>
  <section id="plans" aria-labelledby="plans-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="plans-title" index="04" eyebrow="Plans" title="Limits first. Pricing announced at launch.">
        These are the planned limits. Prices aren't set yet; we'll announce them at launch.
      </LandingSectionHeading>

      <ul class="mt-14 grid gap-4 md:grid-cols-3">
        <li
          v-for="p in plans"
          :key="p.name"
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
              <dd class="text-lg text-fg">{{ p.requests }}</dd>
            </div>
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">custom domains</dt>
              <dd class="text-fg">{{ p.domains }}</dd>
            </div>
            <div class="flex items-baseline justify-between py-3">
              <dt class="text-muted">request logs</dt>
              <dd :class="p.logs ? 'text-fg' : 'text-muted'">{{ p.logs ?? 'to be announced' }}</dd>
            </div>
          </dl>

          <NuxtLink
            v-if="p.name === 'Free'"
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
