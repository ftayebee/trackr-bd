<script setup lang="ts">
import { faqItems } from '~/data/landing/faq'

const { t } = useI18n()
const items = computed(() => faqItems(t))
</script>

<template>
  <section id="faq" aria-labelledby="faq-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="faq-title" index="14" :eyebrow="t('faq.eyebrow')" :title="t('faq.title')" />
      <div class="mt-14 max-w-3xl space-y-3">
        <details v-for="item in items" :key="item.id" class="card group p-5 sm:p-6">
          <summary class="flex cursor-pointer list-none items-start justify-between gap-4 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-signal [&::-webkit-details-marker]:hidden">
            <h3 class="font-display text-lg font-semibold leading-snug text-fg">{{ item.q }}</h3>
            <span class="mono mt-0.5 text-signal motion-safe:transition-transform group-open:rotate-45" aria-hidden="true">+</span>
          </summary>
          <p class="mt-3 text-sm leading-relaxed text-muted sm:text-base">{{ item.a }}</p>
        </details>
      </div>
    </div>
  </section>
</template>
