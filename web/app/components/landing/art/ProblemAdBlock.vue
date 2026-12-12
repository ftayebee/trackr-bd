<script setup lang="ts">
const { t } = useI18n()
</script>

<!-- Decorative: a hit from the browser to a third-party tracker host stops at a filter-list shield. -->
<template>
  <svg viewBox="0 0 300 120" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-adblock-grid" width="12" height="12" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.8" class="fill-line-2" />
      </pattern>
      <radialGradient id="art-adblock-glow">
        <stop offset="0" style="stop-color: var(--color-bad)" stop-opacity="0.32" />
        <stop offset="1" style="stop-color: var(--color-bad)" stop-opacity="0" />
      </radialGradient>
    </defs>
    <rect width="300" height="120" fill="url(#art-adblock-grid)" />

    <!-- browser -->
    <g transform="translate(18 34)">
      <rect width="66" height="52" rx="5" class="fill-surface stroke-signal/60" />
      <path d="M0 13h66" class="stroke-signal/40" />
      <circle cx="7" cy="6.5" r="1.6" class="fill-signal/70" />
      <circle cx="13" cy="6.5" r="1.6" class="fill-signal/40" />
      <rect x="9" y="22" width="34" height="4" rx="2" class="fill-line-2" />
      <rect x="9" y="31" width="48" height="4" rx="2" class="fill-line-2" />
      <rect x="9" y="40" width="26" height="4" rx="2" class="fill-line-2" />
    </g>

    <!-- the hit, up to the shield -->
    <path d="M86 60h60" class="stroke-signal" stroke-width="2" stroke-linecap="round" />
    <circle cx="112" cy="60" r="2.6" class="fill-signal" />
    <text x="88" y="49" font-size="8" class="fill-muted font-mono">{{ t('art.adblockHit') }}</text>

    <!-- shield: a filter list -->
    <circle cx="168" cy="60" r="34" fill="url(#art-adblock-glow)" />
    <path d="M168 36l19 6.5v15c0 12.5-8.2 21-19 25.5-10.8-4.5-19-13-19-25.5v-15z" class="fill-bad/10 stroke-bad" stroke-width="1.6" stroke-linejoin="round" />
    <path d="M160 52h16M160 59h16M160 66h10" class="stroke-bad" stroke-width="1.6" stroke-linecap="round" />

    <!-- what never arrives -->
    <path d="M190 60h8" class="stroke-line-2" stroke-width="1.5" stroke-dasharray="3 4" stroke-linecap="round" />
    <rect x="200" y="47" width="92" height="26" rx="13" class="fill-surface stroke-line-2" />
    <text x="246" y="63.2" font-size="8.6" text-anchor="middle" class="fill-muted font-mono">tracker.example</text>
    <path d="M207 60h78" class="stroke-bad/80" stroke-width="1.2" />
  </svg>
</template>
