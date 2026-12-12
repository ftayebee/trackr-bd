<script setup lang="ts">
import { HERO_RECORD } from '~/data/landing/hero'

const { t } = useI18n()
</script>

<template>
  <section id="start" aria-labelledby="cta-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <div class="relative isolate overflow-hidden rounded-[22px] border border-line-2 bg-ink-2 px-6 py-14 sm:px-12 sm:py-20">
        <!-- lime in, cyan out: the same idea as the hero, in two gradients -->
        <div class="pointer-events-none absolute -left-24 top-1/2 -z-10 h-72 w-72 -translate-y-1/2 bg-[radial-gradient(closest-side,color-mix(in_oklab,var(--color-signal)_10%,transparent),transparent)]" aria-hidden="true" />
        <div class="pointer-events-none absolute -right-24 top-1/2 -z-10 h-72 w-72 -translate-y-1/2 bg-[radial-gradient(closest-side,color-mix(in_oklab,var(--color-server)_10%,transparent),transparent)]" aria-hidden="true" />

        <p class="mono text-xs text-muted">
          <span class="text-signal">{{ t('cta.browser') }}</span>
          <span aria-hidden="true"> ─── </span>
          <span class="text-fg">{{ HERO_RECORD.host }}</span>
          <span aria-hidden="true"> ─── </span>
          <span class="text-server">{{ t('cta.vendors') }}</span>
        </p>
        <h2 id="cta-title" class="mt-5 max-w-3xl font-display text-4xl font-semibold leading-[1.05] tracking-[-0.025em] text-fg sm:text-6xl">
          {{ t('cta.titleLead') }}<br>
          <span class="text-muted">{{ t('cta.titleTail') }}</span>
        </h2>
        <p class="mt-5 max-w-xl text-base text-muted">
          {{ t('cta.body') }}
        </p>
        <div class="mt-8 flex flex-col gap-x-3 sm:flex-row sm:items-start">
          <LandingDomainForm id-prefix="final" />
          <NuxtLink to="/login" class="btn-ghost px-5 py-3 text-[15px] self-start">{{ t('common.signIn') }}</NuxtLink>
        </div>
      </div>
    </div>
  </section>
</template>
