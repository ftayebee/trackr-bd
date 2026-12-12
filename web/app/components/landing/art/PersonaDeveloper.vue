<script setup lang="ts">
// Decorative: a config view of a container (Google's image, encrypted config, a rotatable key) beside a locked container.
const { t } = useI18n()
const lines: { parts: { t: string, c: string }[] }[] = [
  { parts: [{ t: t('art.developer.image'), c: 'fill-muted' }] },
  { parts: [{ t: 'image: ', c: 'fill-server' }, { t: 'gtm-cloud-image', c: 'fill-fg' }] },
  { parts: [{ t: t('art.developer.encrypted'), c: 'fill-muted' }] },
  { parts: [{ t: 'config: ', c: 'fill-server' }, { t: '••••••••••••', c: 'fill-fg' }] },
  { parts: [{ t: t('art.developer.shownOnce'), c: 'fill-muted' }] },
  { parts: [{ t: 'api_key: ', c: 'fill-server' }, { t: '••••3f9a', c: 'fill-fg' }] },
  { parts: [{ t: 'two_factor: ', c: 'fill-server' }, { t: t('art.developer.optional'), c: 'fill-signal' }] },
]
</script>

<template>
  <svg viewBox="0 0 400 260" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-dev-grid" width="16" height="16" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.9" class="fill-line-2" />
      </pattern>
      <radialGradient id="art-dev-core">
        <stop offset="0" style="stop-color: var(--color-accent)" stop-opacity="0.36" />
        <stop offset="1" style="stop-color: var(--color-accent)" stop-opacity="0" />
      </radialGradient>
    </defs>
    <rect width="400" height="260" fill="url(#art-dev-grid)" />

    <!-- config window -->
    <g transform="translate(16 22)">
      <rect width="262" height="216" rx="8" class="fill-ink stroke-line-2" />
      <path d="M0 22h262" class="stroke-line-2" />
      <circle cx="11" cy="11" r="2.2" class="fill-line-2" /><circle cx="19" cy="11" r="2.2" class="fill-line-2" /><circle cx="27" cy="11" r="2.2" class="fill-line-2" />
      <text x="131" y="14.5" font-size="9" text-anchor="middle" class="fill-muted font-mono">{{ t('art.developer.window') }}</text>
      <g font-size="10.5" class="font-mono">
        <g v-for="(l, i) in lines" :key="i">
          <text x="12" :y="48 + i * 22" text-anchor="start" class="fill-muted">{{ i + 1 }}</text>
          <text x="30" :y="48 + i * 22" xml:space="preserve"><tspan v-for="p in l.parts" :key="p.t" :class="p.c">{{ p.t }}</tspan></text>
        </g>
      </g>
      <rect x="29" y="193" width="2" height="13" class="fill-signal" />
    </g>

    <!-- the container, locked -->
    <circle cx="338" cy="104" r="52" fill="url(#art-dev-core)" />
    <path d="M338 74l28 16v32l-28 16-28-16v-32z" class="fill-surface stroke-server" stroke-width="1.6" stroke-linejoin="round" />
    <path d="M310 90l28 16 28-16M338 106v32" class="stroke-server/60" stroke-linejoin="round" />
    <path d="M278 104h24" class="stroke-server/60" stroke-dasharray="3 4" stroke-linecap="round" />

    <g transform="translate(324 164)">
      <path d="M7 14v-5a7 7 0 0 1 14 0v5" class="stroke-signal" stroke-width="1.8" stroke-linecap="round" />
      <rect x="2" y="14" width="24" height="19" rx="4" class="fill-signal/15 stroke-signal" stroke-width="1.6" />
      <circle cx="14" cy="22.5" r="2.2" class="fill-signal" />
      <path d="M14 24.5v3" class="stroke-signal" stroke-width="1.8" stroke-linecap="round" />
    </g>
    <text x="338" y="216" font-size="9.5" text-anchor="middle" class="fill-muted font-mono">{{ t('art.developer.lock') }}</text>
  </svg>
</template>
