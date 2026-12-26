<script setup lang="ts">
// Informative: one DNS record, before and after a migration. The subdomain stays; only the CNAME value changes.
// Hosts match the "wrong target" scenario in data/landing/dns-scenarios.ts.
const HOST = 'data.example.com'
const OLD = 'usw.stape.io'
const NEW = 'global.trk.example.com'
const WILDCARD = '*.trk.example.com'
const { t } = useI18n()
const label = t('migrate.diagram.aria', { host: HOST, old: OLD, new: NEW, wildcard: WILDCARD })
</script>

<template>
  <div role="img" :aria-label="label" data-testid="migration-diagram" class="card relative overflow-hidden p-5 sm:p-8">
    <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_80%_50%,color-mix(in_oklab,var(--color-signal)_9%,transparent),transparent_60%)]" />
    <div class="relative mx-auto grid max-w-md items-center gap-3 lg:grid-cols-[minmax(0,1fr)_3rem_minmax(0,1.35fr)_3rem_minmax(0,1fr)] lg:gap-0 lg:max-w-none">
      <!-- before -->
      <div class="rounded-xl border border-line-2 bg-ink-2 p-4">
        <p class="mono text-[11px] uppercase tracking-[0.12em] text-muted">{{ t('migrate.diagram.before') }}</p>
        <div class="mt-3 flex items-center gap-3">
          <svg viewBox="0 0 32 32" class="h-8 w-8 shrink-0 text-muted" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
            <rect x="5" y="5" width="22" height="9" rx="2" /><rect x="5" y="18" width="22" height="9" rx="2" /><path d="M9 9.5h.01M9 22.5h.01" stroke-width="2.4" stroke-linecap="round" />
          </svg>
          <div class="min-w-0">
            <p class="mono break-all text-sm text-fg">{{ OLD }}</p>
            <p class="text-xs text-muted">{{ t('migrate.diagram.oldHost') }}</p>
          </div>
        </div>
      </div>

      <!-- connector: old link, cut -->
      <svg viewBox="0 0 48 24" class="mx-auto hidden h-6 w-12 lg:block" fill="none" aria-hidden="true">
        <path d="M2 12h44" class="stroke-line-2" stroke-width="1.5" stroke-dasharray="3 4" />
        <path d="M20 6l8 12M28 6l-8 12" class="stroke-bad" stroke-width="1.6" stroke-linecap="round" />
      </svg>
      <svg viewBox="0 0 24 32" class="mx-auto h-8 w-6 lg:hidden" fill="none" aria-hidden="true">
        <path d="M12 2v28" class="stroke-line-2" stroke-width="1.5" stroke-dasharray="3 4" />
        <path d="M6 12l12 8M18 12l-12 8" class="stroke-bad" stroke-width="1.6" stroke-linecap="round" />
      </svg>

      <!-- the record -->
      <div class="mono rounded-xl border border-line-2 bg-ink p-4 text-[12.5px] shadow-[0_0_40px_-12px_color-mix(in_oklab,var(--color-accent)_80%,transparent)]">
        <p class="text-[11px] uppercase tracking-[0.12em] text-muted">{{ t('migrate.diagram.record') }}</p>
        <dl class="mt-3 grid grid-cols-[auto_minmax(0,1fr)] items-baseline gap-x-4 gap-y-1.5">
          <dt class="text-muted">{{ t('migrate.diagram.host') }}</dt>
          <dd class="flex min-w-0 flex-wrap items-baseline gap-x-2"><span class="break-all text-fg">{{ HOST }}</span><span class="text-[11px] text-ok">{{ t('migrate.diagram.unchanged') }}</span></dd>
          <dt class="text-muted">{{ t('migrate.diagram.type') }}</dt>
          <dd class="text-fg">CNAME</dd>
          <dt class="text-muted">{{ t('migrate.diagram.value') }}</dt>
          <dd class="min-w-0">
            <span class="block break-all text-muted line-through decoration-bad">{{ OLD }}</span>
            <span class="flex items-center gap-1.5"><span class="text-signal">→</span><span class="break-all text-server">{{ NEW }}</span></span>
          </dd>
        </dl>
      </div>

      <!-- connector: new link -->
      <svg viewBox="0 0 48 24" class="mx-auto hidden h-6 w-12 lg:block" fill="none" aria-hidden="true">
        <path d="M2 12h40" class="stroke-signal" stroke-width="2" stroke-linecap="round" />
        <path d="M37 7l6 5-6 5" class="stroke-signal" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
      </svg>
      <svg viewBox="0 0 24 32" class="mx-auto h-8 w-6 lg:hidden" fill="none" aria-hidden="true">
        <path d="M12 2v26" class="stroke-signal" stroke-width="2" stroke-linecap="round" />
        <path d="M7 23l5 6 5-6" class="stroke-signal" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
      </svg>

      <!-- after -->
      <div class="rounded-xl border border-signal/40 bg-ink-2 p-4 shadow-[0_0_32px_-14px_var(--color-accent)]">
        <p class="mono text-[11px] uppercase tracking-[0.12em] text-signal">{{ t('migrate.diagram.after') }}</p>
        <div class="mt-3 flex items-center gap-3">
          <svg viewBox="0 0 32 32" class="h-8 w-8 shrink-0 text-signal" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" aria-hidden="true">
            <path d="M16 3l11 6v14l-11 6-11-6V9z" /><path d="M5 9l11 6 11-6M16 15v14" />
          </svg>
          <div class="min-w-0">
            <p class="mono break-all text-sm text-fg">{{ WILDCARD }}</p>
            <p class="text-xs text-muted">Trackr</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
