<script setup lang="ts">
import { HERO_RECORD } from '~/data/landing/hero'
import { siWordpress } from 'simple-icons'

const { t } = useI18n()
// The built-in Free limit in the built page, then the price list's once it loads (an admin's change shows).
const { freeRequests, load } = usePlanCatalog()

const { paused, reducedMotion, initMotion, toggleMotion } = useHeroMotion()
onMounted(() => {
  initMotion()
  load()
})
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
      <a
        href="/downloads/trackr-bd.zip"
        download
        class="mt-5 inline-flex items-center gap-2.5 rounded-full border border-line bg-surface py-1.5 pl-1.5 pr-4 text-sm text-muted transition-colors hover:border-line-2 hover:text-fg"
        data-testid="hero-plugin-download"
      >
        <span class="grid h-7 w-7 place-items-center rounded-full bg-ink-2 text-fg">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path :d="siWordpress.path" /></svg>
        </span>
        <span><span class="font-medium text-fg">{{ t('hero.plugin') }}</span> · {{ t('hero.pluginDownload') }}</span>
        <svg viewBox="0 0 20 20" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 3.5v9m-4-4 4 4 4-4M4 16.5h12" /></svg>
      </a>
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
    <div class="mx-auto -mt-6 max-w-6xl px-5 sm:px-8">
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

    <!-- the dashboard: a cropped preview, faded at the bottom (the tour below has the whole picture) -->
    <div class="relative mx-auto mt-14 max-w-6xl px-5 pb-16 sm:mt-20 sm:px-8 sm:pb-24" data-testid="hero-shot">
      <div class="pointer-events-none absolute inset-x-0 -top-16 bottom-16 -z-10 bg-[radial-gradient(closest-side,color-mix(in_oklab,var(--color-signal)_24%,transparent),transparent)]" aria-hidden="true" />
      <div class="[mask-image:linear-gradient(to_bottom,#000_72%,transparent)]">
        <LandingBrowserFrame url="trackr.bd/app">
          <div class="aspect-[1440/840] overflow-hidden">
            <NuxtPicture
              src="/screens/dashboard.png"
              format="avif,webp"
              width="1440"
              height="1118"
              sizes="sm:100vw lg:1100px"
              loading="lazy"
              :alt="t('hero.shotAlt')"
              class="block"
              :img-attrs="{ class: 'block h-auto w-full' }"
            />
          </div>
        </LandingBrowserFrame>
      </div>
      <p class="mono mt-3 text-center text-xs text-muted">{{ t('hero.shotCaption') }} <span>· {{ t('common.exampleData') }}</span></p>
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
