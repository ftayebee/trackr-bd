<script setup lang="ts">
import { HERO_RECORD } from '~/data/landing/hero'

const { t } = useI18n()
</script>

<!-- Decorative: a store checkout sends the confirmed purchase to the store's own server endpoint, which forwards it to GA4 and Meta. -->
<template>
  <svg viewBox="0 0 400 260" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-store-grid" width="16" height="16" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.9" class="fill-line-2" />
      </pattern>
      <radialGradient id="art-store-core">
        <stop offset="0" style="stop-color: var(--color-accent)" stop-opacity="0.4" />
        <stop offset="1" style="stop-color: var(--color-accent)" stop-opacity="0" />
      </radialGradient>
    </defs>
    <rect width="400" height="260" fill="url(#art-store-grid)" />

    <!-- checkout window -->
    <g transform="translate(18 24)">
      <rect width="176" height="212" rx="8" class="fill-surface stroke-line-2" />
      <path d="M0 20h176" class="stroke-line-2" />
      <circle cx="10" cy="10" r="2" class="fill-line-2" /><circle cx="17" cy="10" r="2" class="fill-line-2" /><circle cx="24" cy="10" r="2" class="fill-line-2" />
      <text x="14" y="44" font-size="12" font-weight="600" class="fill-fg font-display">{{ t('art.store.checkout') }}</text>

      <g v-for="(y, i) in [58, 94]" :key="y" :transform="`translate(14 ${y})`">
        <rect width="26" height="26" rx="5" class="fill-surface-2 stroke-line-2" />
        <path v-if="i === 0" d="M7 18l6-9 6 9z" class="stroke-server/80" stroke-linejoin="round" />
        <circle v-else cx="13" cy="13" r="5.5" class="stroke-signal/80" />
        <rect x="36" y="6" :width="i === 0 ? 70 : 54" height="5" rx="2.5" class="fill-line-2" />
        <rect x="36" y="16" width="38" height="4" rx="2" class="fill-line" />
        <rect x="124" y="6" width="24" height="5" rx="2.5" class="fill-line-2" />
      </g>

      <path d="M14 136h148" class="stroke-line" />
      <text x="14" y="156" font-size="10" class="fill-muted font-sans">{{ t('art.store.total') }}</text>
      <rect x="120" y="149" width="42" height="7" rx="3.5" class="fill-muted/60" />

      <rect x="14" y="172" width="148" height="28" rx="6" class="fill-signal" />
      <text x="88" y="190" font-size="11" font-weight="600" text-anchor="middle" class="fill-ink font-sans">{{ t('art.store.placeOrder') }}</text>
    </g>

    <!-- purchase, sent server-side -->
    <path d="M180 210C206 210 200 130 235 130" class="stroke-signal" stroke-width="2" stroke-linecap="round" />
    <circle cx="180" cy="210" r="3" class="fill-signal" />
    <text x="200" y="228" font-size="9.5" class="fill-signal font-mono">purchase</text>

    <!-- the store's own server endpoint -->
    <circle cx="258" cy="130" r="44" fill="url(#art-store-core)" />
    <path d="M258 104l23 13v26l-23 13-23-13v-26z" class="fill-surface stroke-server" stroke-width="1.6" stroke-linejoin="round" />
    <path d="M235 117l23 13 23-13M258 130v26" class="stroke-server/60" stroke-linejoin="round" />
    <text x="262" y="182" font-size="9.5" text-anchor="middle" class="fill-muted font-mono">{{ HERO_RECORD.host }}</text>

    <!-- vendors -->
    <path d="M282 124C298 124 296 82 312 82M282 136C298 136 296 166 312 166" class="stroke-server" stroke-width="1.6" stroke-linecap="round" />
    <g v-for="v in [{ y: 69, name: 'GA4' }, { y: 153, name: 'Meta CAPI' }]" :key="v.name" :transform="`translate(312 ${v.y})`">
      <rect width="76" height="26" rx="13" class="fill-surface stroke-server/50" />
      <text x="38" y="16.5" font-size="10" text-anchor="middle" class="fill-fg font-mono">{{ v.name }}</text>
    </g>
  </svg>
</template>
