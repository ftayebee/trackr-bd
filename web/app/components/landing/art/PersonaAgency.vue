<script setup lang="ts">
// Decorative: one agency, a separate workspace per client site, each with its own role, and an audit trail.
const clients = [
  { host: 'client-a.example', role: 'owner' },
  { host: 'client-b.example', role: 'admin' },
  { host: 'client-c.example', role: 'developer' },
  { host: 'client-d.example', role: 'viewer' },
]
const top = (i: number) => 18 + i * 52
const { t } = useI18n()
</script>

<template>
  <svg viewBox="0 0 400 260" class="block h-auto w-full" aria-hidden="true" focusable="false" fill="none">
    <defs>
      <pattern id="art-agency-grid" width="16" height="16" patternUnits="userSpaceOnUse">
        <circle cx="1" cy="1" r="0.9" class="fill-line-2" />
      </pattern>
      <radialGradient id="art-agency-core">
        <stop offset="0" style="stop-color: var(--color-accent)" stop-opacity="0.32" />
        <stop offset="1" style="stop-color: var(--color-accent)" stop-opacity="0" />
      </radialGradient>
    </defs>
    <rect width="400" height="260" fill="url(#art-agency-grid)" />

    <!-- the agency -->
    <circle cx="66" cy="122" r="48" fill="url(#art-agency-core)" />
    <g class="stroke-signal" stroke-width="1.6" stroke-linejoin="round">
      <path d="M66 98l26 13-26 13-26-13z" class="fill-surface" />
      <path d="M40 121l26 13 26-13" />
      <path d="M40 131l26 13 26-13" class="stroke-signal/60" />
    </g>
    <text x="66" y="170" font-size="10" text-anchor="middle" class="fill-muted font-mono">{{ t('art.agency.yourAgency') }}</text>

    <!-- one workspace per client -->
    <path
      v-for="(c, i) in clients"
      :key="`l${c.host}`"
      :d="`M94 122C130 122 130 ${top(i) + 21} 164 ${top(i) + 21}`"
      class="stroke-signal/50"
      stroke-width="1.4"
    />
    <g v-for="(c, i) in clients" :key="c.host" :transform="`translate(164 ${top(i)})`">
      <rect width="222" height="42" rx="8" class="fill-surface stroke-line-2" />
      <rect x="12" y="12" width="22" height="18" rx="3" class="stroke-server/80" />
      <path d="M12 17.5h22" class="stroke-server/60" />
      <text x="44" y="19" font-size="10.5" class="fill-fg font-mono">{{ c.host }}</text>
      <text x="44" y="33" font-size="9" class="fill-muted font-sans">{{ t('art.agency.ownWorkspace') }}</text>
      <rect x="148" y="12" width="62" height="18" rx="9" class="stroke-line-2" />
      <text x="179" y="24.5" font-size="9" text-anchor="middle" class="fill-muted font-mono">{{ c.role }}</text>
    </g>

    <!-- audit log -->
    <text x="18" y="243" font-size="9" class="fill-muted font-mono">{{ t('art.agency.auditLog') }}</text>
    <path d="M76 240h310" class="stroke-line-2" />
    <circle v-for="x in [96, 132, 150, 208, 262, 296, 352]" :key="x" :cx="x" cy="240" r="2.6" class="fill-ink stroke-signal/80" stroke-width="1.2" />
  </svg>
</template>
