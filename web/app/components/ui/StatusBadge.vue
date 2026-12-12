<script setup lang="ts">
// `label` overrides the built-in English label (the localised landing page passes its own); the tone is unchanged.
const props = defineProps<{ status: string, label?: string }>()

const map: Record<string, { label: string, tone: 'ok' | 'warn' | 'bad' | 'idle' | 'live' }> = {
  // containers
  awaiting_config: { label: 'Awaiting config', tone: 'warn' },
  provisioning: { label: 'Provisioning', tone: 'live' },
  running: { label: 'Running', tone: 'ok' },
  paused: { label: 'Paused', tone: 'warn' },
  disabled: { label: 'Disabled', tone: 'bad' },
  error: { label: 'Error', tone: 'bad' },
  // domains
  pending_dns: { label: 'Waiting for DNS', tone: 'live' },
  dns_mismatch: { label: 'Wrong DNS target', tone: 'bad' },
  proxied_detected: { label: 'Cloudflare proxy on', tone: 'bad' },
  caa_blocked: { label: 'Blocked by CAA', tone: 'bad' },
  dns_ok: { label: 'DNS verified', tone: 'ok' },
  issuing: { label: 'Issuing certificate', tone: 'live' },
  active: { label: 'Active', tone: 'ok' },
  acme_failed: { label: 'Certificate failed', tone: 'bad' },
  expired_unverified: { label: 'Not verified (72h)', tone: 'bad' },
}
const info = computed(() => map[props.status] ?? { label: props.status, tone: 'idle' as const })
const cls = {
  ok: 'bg-ok/10 text-ok ring-ok/25',
  warn: 'bg-warn/10 text-warn ring-warn/25',
  bad: 'bg-bad/10 text-bad ring-bad/25',
  live: 'bg-server/10 text-server ring-server/25',
  idle: 'bg-surface-2 text-muted ring-line-2',
}
</script>

<template>
  <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset" :class="cls[info.tone]">
    <span class="relative flex h-1.5 w-1.5">
      <span v-if="info.tone === 'live'" class="absolute inline-flex h-full w-full motion-safe:animate-ping rounded-full bg-current opacity-60" />
      <span class="relative inline-flex h-1.5 w-1.5 rounded-full bg-current" />
    </span>
    {{ label ?? info.label }}
  </span>
</template>
