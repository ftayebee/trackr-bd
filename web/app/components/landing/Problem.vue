<script setup lang="ts">
import { ShieldOff, Truck, Unplug } from 'lucide-vue-next'
import { docsPath } from '~/data/docs/steps'
import { SOURCES } from '~/data/landing/sources'

// Never hydrated (see pages/index.vue): plain anchors only, no state.
const { t } = useI18n()
const localePath = useLocalePath()

const LINK = 'text-signal underline underline-offset-4 transition-colors hover:text-fg hover:decoration-2'

// `link` is where the fix is explained; the first card cites its source beside the problem instead.
const cards = [
  { key: 'easyprivacy', icon: ShieldOff, link: null },
  { key: 'pixel', icon: Unplug, link: { href: localePath(docsPath('meta')), label: t('problem.cards.pixel.link') } },
  { key: 'cod', icon: Truck, link: { href: '#wordpress', label: t('wordpress.eyebrow') } },
]
</script>

<template>
  <section id="problem" aria-labelledby="problem-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="problem-title" index="01" :eyebrow="t('problem.eyebrow')" :title="t('problem.title')" />
      <ul class="mt-14 grid gap-4 lg:grid-cols-3">
        <!-- On wide screens the cards share their rows, so the fixes line up. -->
        <li
          v-for="card in cards"
          :key="card.key"
          class="card flex flex-col p-6 transition-colors duration-200 hover:border-line-2 hover:bg-surface-2 sm:p-8 lg:row-span-4 lg:grid lg:grid-rows-subgrid lg:gap-0"
        >
          <span class="grid h-10 w-10 place-items-center rounded-lg bg-signal/10 text-signal">
            <component :is="card.icon" :size="20" aria-hidden="true" />
          </span>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">{{ t(`problem.cards.${card.key}.title`) }}</h3>
          <div class="mt-2 mb-6">
            <p class="text-sm leading-relaxed text-muted">{{ t(`problem.cards.${card.key}.body`) }}</p>
            <p v-if="card.key === 'easyprivacy'" class="mono mt-3 text-xs">
              <a
                :href="SOURCES.easyprivacy.url"
                target="_blank"
                rel="noopener"
                :aria-label="t('problem.sourceAria', { n: 1, label: t('sources.easyprivacy') })"
                :class="LINK"
              >[1] {{ t('sources.easyprivacy') }}</a>
            </p>
          </div>
          <div class="border-t border-line pt-5" data-testid="problem-fix">
            <p class="mono text-xs text-signal">{{ t('problem.fixLabel') }}</p>
            <p class="mt-2 text-sm leading-relaxed text-fg">{{ t(`problem.cards.${card.key}.fix`) }}</p>
            <p v-if="card.link" class="mono mt-4 text-xs"><a :href="card.link.href" :class="LINK">{{ card.link.label }}</a></p>
          </div>
        </li>
      </ul>
    </div>
  </section>
</template>
