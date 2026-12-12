<script setup lang="ts">
import { INTEGRATIONS, PLATFORMS, type IntegrationItem } from '~/data/landing/integrations'

const { t } = useI18n()
const label = (item: IntegrationItem) => (item.labelKey ? t(item.labelKey) : item.name!)
</script>

<template>
  <section id="integrations" aria-labelledby="integrations-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="integrations-title" index="07" :eyebrow="t('integrations.eyebrow')" :title="t('integrations.title')" />
      <p class="mt-4 max-w-2xl text-muted">{{ t('integrations.lede') }}</p>

      <ul class="mt-10 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <li
          v-for="item in INTEGRATIONS"
          :key="label(item)"
          data-testid="integration"
          class="card group flex items-center gap-3 px-4 py-3 text-muted transition-colors hover:text-fg"
        >
          <svg v-if="item.icon" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" class="shrink-0"><path :d="item.icon.path" /></svg>
          <span class="text-sm font-medium">{{ label(item) }}</span>
        </li>
      </ul>

      <p class="mono mt-10 text-xs uppercase tracking-wide text-muted">{{ t('integrations.worksOn') }}</p>
      <ul class="mt-3 flex flex-wrap gap-3">
        <li
          v-for="p in PLATFORMS"
          :key="label(p)"
          class="card flex items-center gap-3 px-4 py-3 text-muted transition-colors hover:text-fg"
        >
          <svg v-if="p.icon" viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true" class="shrink-0"><path :d="p.icon.path" /></svg>
          <span class="text-sm font-medium">{{ label(p) }}</span>
        </li>
      </ul>

      <p class="mt-8 text-xs text-muted">{{ t('integrations.trademarks') }}</p>
    </div>
  </section>
</template>
