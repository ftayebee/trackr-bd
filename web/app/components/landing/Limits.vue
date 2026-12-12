<script setup lang="ts">
import { COMPETITOR_LIMITS, LIMIT_POLICY, limitPolicySentence } from '~/data/landing/limits'

// The bar runs 0 to blockAt so the block marker sits at the right end.
const scale = LIMIT_POLICY.blockAt
const pct = (value: number) => `${(value / scale) * 100}%`
const markers = [
  ...LIMIT_POLICY.warnAt.map(v => ({ value: v, label: `${v}%`, tone: 'warn' as const })),
  { value: LIMIT_POLICY.blockAt, label: `${LIMIT_POLICY.blockAt}%`, tone: 'bad' as const },
]
const used = 84 // example data
</script>

<template>
  <section id="limits" aria-labelledby="limits-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="limits-title" index="05" eyebrow="Limits" title="Honest by default">
        {{ limitPolicySentence() }}
        <span class="mono ml-1 inline-block rounded-full border border-server/40 bg-server/10 px-2 py-0.5 align-middle text-[11px] tracking-wide text-server">{{ LIMIT_POLICY.status }}</span>
      </LandingSectionHeading>

      <div class="mt-14 grid gap-4 lg:grid-cols-3">
        <article class="card p-6 sm:p-8 lg:col-span-2">
          <h3 class="font-display text-xl font-semibold text-fg">Where the lines are</h3>
          <div class="mt-8" aria-hidden="true">
            <div class="mono flex justify-between text-[11px] text-muted">
              <span>requests this month · example data</span>
              <span class="text-fg">{{ used }}% of plan</span>
            </div>
            <div class="relative mt-2 h-2.5 rounded-full bg-surface-2">
              <div class="absolute inset-y-0 left-0 rounded-full bg-gradient-to-r from-signal-dim via-signal to-warn" :style="{ width: pct(used) }" />
              <span
                v-for="m in markers"
                :key="m.value"
                class="absolute -inset-y-1.5 w-px"
                :class="m.tone === 'warn' ? 'bg-warn' : 'bg-bad'"
                :style="{ left: pct(m.value) }"
              />
            </div>
            <div class="mono relative mt-2 h-4 text-[11px]">
              <span
                v-for="m in markers"
                :key="m.value"
                class="absolute -translate-x-1/2"
                :class="m.tone === 'warn' ? 'text-warn' : 'text-bad'"
                :style="{ left: pct(m.value) }"
              >{{ m.label }}</span>
            </div>
            <p class="mono mt-3 text-[11px] leading-relaxed text-muted">
              <span class="text-warn">{{ LIMIT_POLICY.warnAt.join('%, ') }}% warn</span> ·
              <span class="text-bad">{{ LIMIT_POLICY.blockAt }}% soft block</span>, paid plans get {{ LIMIT_POLICY.paidGraceDays }} days' grace first
            </p>
          </div>
          <p class="sr-only">Markers on the usage bar: warnings at {{ LIMIT_POLICY.warnAt.join('% and ') }}%, soft block at {{ LIMIT_POLICY.blockAt }}%, with {{ LIMIT_POLICY.paidGraceDays }} days' grace first on paid plans.</p>
        </article>

        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">What others do when you go over</h3>
          <ul class="mt-5 space-y-4 text-sm">
            <li v-for="c in COMPETITOR_LIMITS" :key="c.name">
              <p class="text-fg">{{ c.name }}</p>
              <p class="mt-0.5 leading-relaxed text-muted">
                {{ c.behaviour }}.
                <a :href="c.source" target="_blank" rel="noopener noreferrer" class="text-server underline underline-offset-2 hover:decoration-2">Source<span class="sr-only"> for {{ c.name }}</span></a>
              </p>
            </li>
          </ul>
        </article>

        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">Verify your domain first</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Add and verify your subdomain before your GTM config exists. DNS can propagate while you build tags, not after.
          </p>
          <p class="mono mt-6 text-[12.5px]">
            <span class="text-ok">data.example.com</span> <span class="text-muted">· verified · config pending · example data</span>
          </p>
        </article>

        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">A working URL from the start</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Every container gets a built-in HTTPS endpoint when you create it, so you can test before any DNS change.
          </p>
          <p class="mono mt-6 break-all text-[12.5px]">
            <span class="text-muted">https://</span><span class="text-server">{id}</span><span class="text-fg">.eu.trk.example.com</span>
          </p>
        </article>
      </div>
    </div>
  </section>
</template>
