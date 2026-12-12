<script setup lang="ts">
import { SOURCES } from '~/data/landing/sources'
import type { SourceKey } from '~/data/landing/sources'

const cards: { title: string; body: string; source: SourceKey }[] = [
  {
    title: 'Ad blockers',
    body: 'Ad blockers can use lists like EasyPrivacy, which remove tracking scripts, web bugs and information collectors. Hits from those can be missing from your analytics.',
    source: 'easyprivacy',
  },
  {
    title: 'Safari cookie limits',
    body: 'Safari caps cookies set by JavaScript at 7 days. A returning buyer can look like a new visitor.',
    source: 'itp',
  },
  {
    title: 'Page weight',
    body: 'Every client-side tag adds JavaScript the page has to load. More tags mean a slower page.',
    source: 'thirdPartyJs',
  },
]
</script>

<template>
  <section id="problem" aria-labelledby="problem-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="problem-title" index="01" eyebrow="The problem" title="Why browser tracking misses sales" />
      <ul class="mt-14 grid gap-4 lg:grid-cols-3">
        <li v-for="(card, i) in cards" :key="card.source" class="card flex flex-col p-6 sm:grid sm:grid-cols-[minmax(0,16rem)_minmax(0,1fr)] sm:content-start sm:gap-x-8 sm:p-8 lg:flex">
          <div class="art-defer mb-6 self-start overflow-hidden rounded-lg border border-line bg-ink-2 [--art-h:120px] sm:row-span-3 sm:mb-0 lg:mb-6 lg:self-auto">
            <LandingArtProblemAdBlock v-if="card.source === 'easyprivacy'" />
            <LandingArtProblemCookie v-else-if="card.source === 'itp'" />
            <LandingArtProblemWeight v-else />
          </div>
          <h3 class="font-display text-xl font-semibold text-fg">{{ card.title }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">{{ card.body }}</p>
          <p class="mono mt-auto pt-6 text-xs">
            <a
              :href="SOURCES[card.source].url"
              target="_blank"
              rel="noopener"
              :aria-label="`Source ${i + 1}: ${SOURCES[card.source].label} (opens in a new tab)`"
              class="text-signal underline underline-offset-4"
            >[{{ i + 1 }}] {{ SOURCES[card.source].label }}</a>
          </p>
        </li>
      </ul>
    </div>
  </section>
</template>
