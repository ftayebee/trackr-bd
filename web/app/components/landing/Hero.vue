<script setup lang="ts">
import { HERO_RECORD } from '~/data/landing/hero'
import { PLANS, shortCount } from '~/data/landing/plans'

const { t } = useI18n()
const freeRequests = shortCount(PLANS.find(p => p.code === 'free')!.requests)

const { paused, reducedMotion, initMotion, toggleMotion } = useHeroMotion()
onMounted(initMotion)
</script>

<template>
  <section id="top" aria-labelledby="hero-title" class="relative isolate overflow-hidden">
    <!-- backdrop: faint grid + two soft glows -->
    <div class="hero-grid pointer-events-none absolute inset-0 -z-10" aria-hidden="true" />
    <div
      class="pointer-events-none absolute -top-40 left-1/2 -z-10 h-[520px] w-[900px] -translate-x-1/2 bg-[radial-gradient(closest-side,color-mix(in_oklab,var(--color-accent)_14%,transparent),transparent)]"
      aria-hidden="true"
    />

    <div class="mx-auto max-w-6xl px-5 pt-14 sm:px-8 sm:pt-20 lg:pt-24">
      <p class="mono inline-flex items-center gap-2 rounded-full border border-line-2 bg-surface/60 px-3 py-1 text-xs text-muted">
        <span class="relative flex size-2" aria-hidden="true">
          <span v-if="!paused" class="absolute inline-flex size-full rounded-full bg-signal opacity-60 motion-safe:animate-ping" />
          <span class="relative inline-flex size-2 rounded-full bg-signal" />
        </span>
        {{ t('hero.badge') }}
      </p>

      <h1
        id="hero-title"
        class="mt-6 max-w-4xl font-display text-[2.35rem] font-semibold leading-[1.05] tracking-[-0.025em] text-fg sm:text-6xl lg:text-7xl lg:[&:lang(bn)]:text-[4rem]"
      >
        {{ t('hero.titleLead') }}
        <span class="block text-muted">{{ t('hero.titleTail') }}</span>
      </h1>

      <p class="mt-6 max-w-2xl text-base leading-relaxed text-muted sm:text-lg">
        {{ t('hero.lede') }}
      </p>

      <div class="mt-8 flex flex-wrap items-start gap-x-4 gap-y-1">
        <LandingDomainForm id-prefix="hero" />
        <a href="#journey" class="btn-ghost px-5 py-3 text-[15px]">{{ t('hero.seeHow') }}</a>
      </div>
      <p class="mono mt-1 text-xs text-muted">{{ t('hero.fine', { requests: freeRequests }) }}</p>
    </div>

    <div class="relative">
      <LandingHeroScene class="-mt-2 h-[340px] w-full sm:mt-0 sm:h-[420px] lg:h-[500px]" />
      <!-- WCAG 2.2.2: moving content that starts on its own needs a pause control. Not shown for reduced motion, where nothing moves. -->
      <button
        v-if="!reducedMotion"
        type="button"
        class="mono absolute bottom-6 right-5 z-10 inline-flex items-center gap-2 rounded-full border border-line-2 bg-surface/80 px-3 py-1.5 text-[11px] text-muted transition hover:text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-signal sm:right-8"
        :aria-pressed="paused"
        @click="toggleMotion"
      >
        <svg viewBox="0 0 12 12" width="10" height="10" fill="currentColor" aria-hidden="true">
          <path v-if="paused" d="M2 1.5v9l8-4.5z" />
          <path v-else d="M2.5 1.5h2.6v9H2.5zM6.9 1.5h2.6v9H6.9z" />
        </svg>
        {{ t('hero.pause') }}
      </button>
    </div>

    <!-- the DNS record the whole thing hinges on -->
    <div class="mx-auto -mt-6 max-w-6xl px-5 pb-16 sm:px-8 sm:pb-24">
      <dl class="mono grid gap-px overflow-hidden rounded-xl border border-line bg-line text-xs grid-cols-2 sm:grid-cols-[1.3fr_0.6fr_1.4fr_1fr] sm:text-[13px]">
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">{{ t('hero.record.host') }}</dt>
          <dd class="mt-1 text-fg">{{ HERO_RECORD.host }}</dd>
        </div>
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">{{ t('hero.record.type') }}</dt>
          <dd class="mt-1 text-fg">{{ HERO_RECORD.type }}</dd>
        </div>
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">{{ t('hero.record.target') }}</dt>
          <dd class="mt-1 text-server">{{ HERO_RECORD.target }}</dd>
        </div>
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">{{ t('hero.record.result') }}</dt>
          <dd class="mt-1 text-signal">{{ t('hero.record.resultValue') }}</dd>
        </div>
      </dl>
    </div>
  </section>
</template>

<style scoped>
.hero-grid {
  background-image:
    linear-gradient(to right, color-mix(in oklab, var(--color-line) 55%, transparent) 1px, transparent 1px),
    linear-gradient(to bottom, color-mix(in oklab, var(--color-line) 55%, transparent) 1px, transparent 1px);
  background-size: 56px 56px;
  -webkit-mask-image: radial-gradient(ellipse 70% 55% at 50% 0%, #000 30%, transparent 100%);
  mask-image: radial-gradient(ellipse 70% 55% at 50% 0%, #000 30%, transparent 100%);
}
</style>
