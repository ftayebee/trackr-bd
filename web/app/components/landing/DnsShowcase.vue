<script setup lang="ts">
import { DNS_EXPECTED, DNS_SCENARIOS, type Tone } from '~/data/landing/dns-scenarios'

const { t } = useI18n()
const tabs = computed(() => DNS_SCENARIOS.map(s => ({ id: s.id, label: t(`dns.scenarios.${s.id}.label`) })))
const active = ref<string>(DNS_SCENARIOS[0]!.id)
const scenarioText = (id: string, part: 'check' | 'detail' | 'fix', params?: Record<string, unknown>) =>
  t(`dns.scenarios.${id}.${part}`, params ?? {})

const toneText: Record<Tone, string> = { ok: 'text-ok', warn: 'text-warn', bad: 'text-bad' }
const toneDot: Record<Tone, string> = { ok: 'bg-ok', warn: 'bg-warn', bad: 'bg-bad' }
const toneChip: Record<Tone, string> = {
  ok: 'border-ok/30 bg-ok/10 text-ok',
  warn: 'border-warn/30 bg-warn/10 text-warn',
  bad: 'border-bad/30 bg-bad/10 text-bad',
}
</script>

<template>
  <section id="dns" aria-labelledby="dns-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto grid max-w-6xl gap-12 px-5 sm:px-8 lg:grid-cols-[0.8fr_1.2fr] lg:items-start lg:gap-14">
      <div class="lg:sticky lg:top-28">
        <LandingSectionHeading id="dns-title" index="04" :eyebrow="t('dns.eyebrow')" :title="t('dns.title')">
          {{ t('dns.lede') }}
        </LandingSectionHeading>
        <ul class="mt-8 space-y-3 text-sm text-muted">
          <li class="flex gap-3">
            <span class="mono mt-0.5 text-server" aria-hidden="true">→</span>
            <span>{{ t('dns.points.resolvers') }}</span>
          </li>
          <li class="flex gap-3">
            <span class="mono mt-0.5 text-server" aria-hidden="true">→</span>
            <span>{{ t('dns.points.proxy') }}</span>
          </li>
          <li class="flex gap-3">
            <span class="mono mt-0.5 text-server" aria-hidden="true">→</span>
            <span>{{ t('dns.points.caa') }}</span>
          </li>
        </ul>
        <p class="mono mt-8 text-xs text-muted">{{ t('dns.note') }}</p>
      </div>

      <!-- Static mock of the domain panel, one scenario per tab -->
      <figure class="min-w-0">
        <div class="overflow-hidden rounded-[var(--radius-card)] border border-line-2 bg-surface shadow-[0_30px_80px_-30px_rgba(0,0,0,0.8)]">
          <!-- window chrome -->
          <div class="flex items-center gap-2 border-b border-line bg-ink-2 px-4 py-2.5" aria-hidden="true">
            <span class="size-2.5 rounded-full bg-line-2" />
            <span class="size-2.5 rounded-full bg-line-2" />
            <span class="size-2.5 rounded-full bg-line-2" />
            <span class="mono ml-3 truncate text-[11px] text-muted">{{ t('dns.chrome') }}</span>
          </div>

          <LandingTabs v-model="active" :tabs="tabs" :label="t('dns.tabsLabel')" class="px-5 pt-1">
            <template v-for="s in DNS_SCENARIOS" :key="s.id" #[s.id]>
              <div class="-mx-5 -mt-5">
                <!-- header -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
                  <div class="min-w-0">
                    <p class="mono truncate text-[15px] text-fg">{{ s.host }}</p>
                    <p class="mono mt-0.5 text-[11px] text-muted">{{ t('dns.lastChecked', { ago: 14, next: 46 }) }}</p>
                  </div>
                  <span class="mono inline-flex items-center gap-2 rounded-full border px-2.5 py-1 text-[11px]" :class="toneChip[s.check.tone]">
                    <span class="size-1.5 rounded-full" :class="toneDot[s.check.tone]" aria-hidden="true" />
                    {{ t('dns.issues') }}
                  </span>
                </div>

                <!-- resolvers -->
                <div class="border-b border-line px-5 py-4">
                  <p class="mono text-[10px] uppercase tracking-[0.14em] text-muted">{{ t('dns.resolversSee') }}</p>
                  <table class="mono mt-3 w-full text-left text-[12px]">
                    <caption class="sr-only">{{ t('dns.tableCaption', { host: s.host }) }}</caption>
                    <thead class="sr-only">
                      <tr><th scope="col">{{ t('dns.resolver') }}</th><th scope="col">{{ t('dns.answer') }}</th></tr>
                    </thead>
                    <tbody>
                      <tr v-for="r in s.resolvers" :key="r.name" class="border-t border-line/60 first:border-t-0">
                        <th scope="row" class="w-[8.5rem] py-2 pr-3 align-top font-normal">
                          <span class="text-fg">{{ r.name }}</span>
                          <span class="block text-[10.5px] text-muted">{{ r.ip }}</span>
                        </th>
                        <td class="break-all py-2 align-top" :class="toneText[r.tone]">{{ r.sees }}</td>
                      </tr>
                    </tbody>
                  </table>
                  <p class="mono mt-2 flex flex-wrap gap-x-3 border-t border-dashed border-line-2 pt-2.5 text-[12px]">
                    <span class="w-[8.5rem] text-muted">{{ t('dns.expected') }}</span>
                    <span class="text-server">{{ DNS_EXPECTED }}</span>
                  </p>
                </div>

                <!-- the check for this scenario -->
                <div class="grid grid-cols-[auto_1fr] gap-x-3 px-5 py-3.5">
                  <span class="mt-1.5 size-2 rounded-full" :class="toneDot[s.check.tone]" aria-hidden="true" />
                  <div class="min-w-0">
                    <p class="text-sm font-medium text-fg">{{ scenarioText(s.id, 'check') }}</p>
                    <p class="mono mt-1 break-words text-[12px] text-muted">{{ scenarioText(s.id, 'detail', s.check.params) }}</p>
                    <p class="mono mt-1.5 break-words text-[12px] text-fg">
                      <span class="text-signal">{{ t('dns.fix') }}</span> {{ scenarioText(s.id, 'fix', s.check.params) }}
                    </p>
                  </div>
                </div>
              </div>
            </template>
          </LandingTabs>

          <!-- footer -->
          <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-ink-2 px-5 py-3">
            <span class="mono text-[11px] text-muted">{{ t('dns.configNote') }}</span>
            <span class="mono rounded-md border border-line-2 px-2.5 py-1 text-[11px] text-fg" aria-hidden="true">{{ t('dns.recheck') }}</span>
          </div>
        </div>
        <figcaption class="mono mt-3 text-xs text-muted">
          {{ t('dns.figcaption') }}
        </figcaption>
      </figure>
    </div>
  </section>
</template>
