<script setup lang="ts">
// Decorative: a stack of client-side vendor tags pressing down on the page, which loads slowly.
const { t } = useI18n()
const blocks = [
  { label: t('art.weightTags.ads'), w: 104, tone: 'stroke-muted/70' },
  { label: t('art.weightTags.tiktok'), w: 128, tone: 'stroke-server/70' },
  { label: t('art.weightTags.meta'), w: 152, tone: 'stroke-signal/70' },
  { label: t('art.weightTags.ga4'), w: 176, tone: 'stroke-warn/70' },
]
</script>

<template>
  <svg viewBox="0 0 300 120" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-weight-grid" width="12" height="12" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.8" class="fill-line-2" />
      </pattern>
    </defs>
    <rect width="300" height="120" fill="url(#art-weight-grid)" />

    <!-- the stack of tags -->
    <g v-for="(b, i) in blocks" :key="b.label" :transform="`translate(${150 - b.w / 2} ${20 + i * 16})`">
      <rect :width="b.w" height="13" rx="3" class="fill-surface-2" :class="b.tone" />
      <text x="8" y="9.6" font-size="8.5" class="fill-fg font-mono">{{ b.label }}</text>
      <text :x="b.w - 8" y="9.6" font-size="8.5" text-anchor="end" class="fill-muted font-mono">js</text>
    </g>

    <!-- weight arrows -->
    <path d="M40 26v40m-4-5 4 5 4-5M260 26v40m-4-5 4 5 4-5" class="stroke-warn/80" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />

    <!-- the page, bowed under the load -->
    <path d="M30 78Q150 88 270 78V110a4 4 0 0 1-4 4H34a4 4 0 0 1-4-4Z" class="fill-surface stroke-line-2" stroke-width="1.2" />
    <text x="44" y="104" font-size="9" class="fill-muted font-mono">{{ t('art.weightLoad') }}</text>
    <rect x="104" y="98" width="150" height="5" rx="2.5" class="fill-line" />
    <rect x="104" y="98" width="46" height="5" rx="2.5" class="fill-warn" />
  </svg>
</template>
