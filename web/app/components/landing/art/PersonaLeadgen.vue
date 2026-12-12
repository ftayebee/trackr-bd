<script setup lang="ts">
const { t } = useI18n()
const fields = [t('art.leadgen.fields.name'), t('art.leadgen.fields.email'), t('art.leadgen.fields.company')]
</script>

<!-- Decorative: a sign-up form. The browser's own request is dropped; the server-side route reaches GA4, Meta and Google Ads. -->
<template>
  <svg viewBox="0 0 400 260" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-lead-grid" width="16" height="16" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.9" class="fill-line-2" />
      </pattern>
      <radialGradient id="art-lead-core">
        <stop offset="0" style="stop-color: var(--color-accent)" stop-opacity="0.4" />
        <stop offset="1" style="stop-color: var(--color-accent)" stop-opacity="0" />
      </radialGradient>
    </defs>
    <rect width="400" height="260" fill="url(#art-lead-grid)" />

    <!-- the form -->
    <g transform="translate(18 30)">
      <rect width="170" height="200" rx="8" class="fill-surface stroke-line-2" />
      <text x="14" y="30" font-size="12" font-weight="600" class="fill-fg font-display">{{ t('art.leadgen.title') }}</text>
      <g v-for="(f, i) in fields" :key="f" :transform="`translate(14 ${46 + i * 38})`">
        <rect width="142" height="28" rx="5" class="fill-ink stroke-line-2" />
        <text x="10" y="17.5" font-size="10" class="fill-muted font-sans">{{ f }}</text>
      </g>
      <rect x="14" y="160" width="142" height="26" rx="6" class="fill-signal" />
      <text x="85" y="177" font-size="11" font-weight="600" text-anchor="middle" class="fill-ink font-sans">{{ t('art.leadgen.submit') }}</text>
    </g>

    <!-- the browser request, dropped -->
    <path d="M188 52h52" class="stroke-bad/70" stroke-width="1.5" stroke-dasharray="3 4" stroke-linecap="round" />
    <g transform="translate(248 44)">
      <circle cx="8" cy="8" r="9" class="fill-bad/10 stroke-bad" stroke-width="1.3" />
      <path d="M4.5 4.5l7 7M11.5 4.5l-7 7" class="stroke-bad" stroke-width="1.5" stroke-linecap="round" />
    </g>
    <text x="272" y="56" font-size="9.5" class="fill-muted font-mono">{{ t('art.leadgen.dropped') }}</text>

    <!-- the conversion, server-side -->
    <path d="M174 203C214 203 206 150 226 150" class="stroke-signal" stroke-width="2" stroke-linecap="round" />
    <circle cx="174" cy="203" r="3" class="fill-signal" />
    <text x="200" y="226" font-size="9.5" class="fill-signal font-mono">sign_up</text>

    <circle cx="250" cy="150" r="42" fill="url(#art-lead-core)" />
    <path d="M250 126l22 12.5v25L250 176l-22-12.5v-25z" class="fill-surface stroke-server" stroke-width="1.6" stroke-linejoin="round" />
    <path d="M228 138.5l22 12.5 22-12.5M250 151v25" class="stroke-server/60" stroke-linejoin="round" />

    <path d="M273 146C292 146 290 104 308 104M273 151h35M273 156C292 156 290 198 308 198" class="stroke-server" stroke-width="1.6" stroke-linecap="round" />
    <g v-for="v in [{ y: 91, name: 'GA4' }, { y: 138, name: 'Meta' }, { y: 185, name: 'Google Ads' }]" :key="v.name" :transform="`translate(308 ${v.y})`">
      <rect width="80" height="26" rx="13" class="fill-surface stroke-server/50" />
      <text x="40" y="16.5" font-size="10" text-anchor="middle" class="fill-fg font-mono">{{ v.name }}</text>
    </g>
  </svg>
</template>
