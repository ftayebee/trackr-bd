<script setup lang="ts">
import { HERO_RECORD } from '~/data/landing/hero'

const { t } = useI18n()
const STATES = ['pending_dns', 'dns_ok', 'issuing', 'active'] as const
</script>

<template>
  <section id="how" aria-labelledby="how-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="how-title" index="03" :eyebrow="t('how.eyebrow')" :title="t('how.title')">
        {{ t('how.lede') }}
      </LandingSectionHeading>

      <ol class="mt-14 grid grid-cols-[minmax(0,1fr)] gap-px overflow-hidden rounded-[var(--radius-card)] border border-line bg-line lg:grid-cols-3">
        <!-- 1 -->
        <li class="flex flex-col bg-ink-2 p-6 sm:p-8">
          <div class="flex items-baseline justify-between gap-3">
            <span class="mono shrink-0 text-xs text-muted">{{ t('common.step', { n: 1 }) }}</span>
            <span class="mono text-xs text-ok">{{ t('how.steps.create.time') }}</span>
          </div>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">{{ t('how.steps.create.title') }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            {{ t('how.steps.create.body') }}
          </p>
          <div class="mono mt-auto pt-6 text-[12.5px]">
            <div class="break-all rounded-lg border border-line bg-ink px-3 py-2.5">
              <span class="text-muted">https://</span><span class="text-server">k7m2q9</span><span class="text-fg">.eu.trk.example.com</span>
            </div>
          </div>
        </li>

        <!-- 2 -->
        <li class="flex flex-col bg-ink-2 p-6 sm:p-8">
          <div class="flex items-baseline justify-between gap-3">
            <span class="mono shrink-0 text-xs text-muted">{{ t('common.step', { n: 2 }) }}</span>
            <span class="mono text-right text-xs text-muted">{{ t('how.steps.cname.time') }}</span>
          </div>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">{{ t('how.steps.cname.title') }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            {{ t('how.steps.cname.body') }}
          </p>
          <div class="mono mt-auto pt-6 text-[12.5px]">
            <div class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg border border-line bg-ink px-3 py-2.5">
              <span class="text-muted">{{ t('how.record.host') }}</span><span class="text-fg">{{ HERO_RECORD.host }}</span>
              <span class="text-muted">{{ t('how.record.type') }}</span><span class="text-fg">{{ HERO_RECORD.type }}</span>
              <span class="text-muted">{{ t('how.record.value') }}</span><span class="text-server">{{ HERO_RECORD.target }}</span>
            </div>
            <ul data-testid="domain-states" :aria-label="t('how.statesAria')" class="mt-3 flex flex-wrap items-center gap-x-1.5 gap-y-1.5">
              <li v-for="(state, i) in STATES" :key="state" class="flex items-center gap-1.5">
                <UiStatusBadge :status="state" :label="t(`how.states.${state}`)" class="mono" />
                <span v-if="i < 3" class="text-muted" aria-hidden="true">→</span>
              </li>
            </ul>
          </div>
        </li>

        <!-- 3 -->
        <li class="flex flex-col bg-ink-2 p-6 sm:p-8">
          <div class="flex items-baseline justify-between gap-3">
            <span class="mono shrink-0 text-xs text-muted">{{ t('common.step', { n: 3 }) }}</span>
            <span class="mono text-xs text-muted">{{ t('how.steps.config.time') }}</span>
          </div>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">{{ t('how.steps.config.title') }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            {{ t('how.steps.config.body') }}
          </p>
          <div class="mono mt-auto pt-6 text-[12.5px]">
            <div class="flex items-center justify-between gap-3 rounded-lg border border-line bg-ink px-3 py-2.5">
              <span class="truncate text-fg">aWQ9R1RNLVhYWFhYWFgmZW52PTEmYXV0aD1...</span>
              <span class="shrink-0 rounded bg-ok/10 px-1.5 py-0.5 text-[11px] text-ok">{{ t('how.running') }}</span>
            </div>
          </div>
        </li>
      </ol>

      <div class="mx-auto mt-10 max-w-5xl">
        <LandingBrowserFrame url="app.trackr.bd/app/containers/…">
          <NuxtPicture
            src="/screens/container.png"
            format="avif,webp"
            width="1440"
            height="900"
            sizes="sm:100vw lg:1024px"
            loading="lazy"
            :alt="t('how.shotAlt')"
            class="block"
            :img-attrs="{ class: 'block h-auto w-full' }"
          />
        </LandingBrowserFrame>
        <p class="mono mt-3 text-xs text-muted">{{ t('how.shotCaption') }} <span class="text-muted">· {{ t('common.exampleData') }}</span></p>
      </div>
    </div>
  </section>
</template>
