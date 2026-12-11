<script setup lang="ts">
type Tone = 'ok' | 'warn' | 'bad'

const resolvers: { name: string; ip: string; sees: string; tone: Tone; note: string }[] = [
  { name: 'Cloudflare', ip: '1.1.1.1', sees: 'CNAME → usw.stape.io', tone: 'bad', note: 'old answer, cached' },
  { name: 'Google', ip: '8.8.8.8', sees: 'A → 104.21.48.17, 172.67.190.4', tone: 'warn', note: 'Cloudflare edge IPs' },
]

const checks: { label: string; tone: Tone; status: string; detail: string; fix?: string }[] = [
  {
    label: 'CNAME target',
    tone: 'bad',
    status: 'mismatch',
    detail: 'Cloudflare sees usw.stape.io, expected eu.trk.example.io.',
    fix: 'Already changed it? This is a cached answer; it expires in 212 s.',
  },
  {
    label: 'Proxy',
    tone: 'warn',
    status: 'proxied',
    detail: 'Google sees Cloudflare edge IPs instead of a CNAME (orange cloud).',
    fix: 'Set the record to "DNS only" so traffic and the certificate reach us.',
  },
  {
    label: 'CAA',
    tone: 'bad',
    status: 'blocks issuance',
    detail: 'shop.com  CAA  0 issue "digicert.com"',
    fix: 'Add  0 issue "letsencrypt.org"  next to it.',
  },
  {
    label: 'Certificate',
    tone: 'warn',
    status: 'waiting',
    detail: 'Issues automatically once the three checks above pass.',
  },
]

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
        <LandingSectionHeading id="dns-title" index="03" eyebrow="DNS diagnostics" title="Not &ldquo;Verifying&rdquo;. Here's what's wrong.">
          We query public resolvers directly and compare what each one sees with what we expect. When they disagree,
          you see which one, what it returned, and the record to change.
        </LandingSectionHeading>
        <ul class="mt-8 space-y-3 text-sm text-muted">
          <li class="flex gap-3">
            <span class="mono mt-0.5 text-server" aria-hidden="true">→</span>
            <span>Per-resolver answers, so you can tell propagation lag from a wrong record.</span>
          </li>
          <li class="flex gap-3">
            <span class="mono mt-0.5 text-server" aria-hidden="true">→</span>
            <span>Cloudflare proxying detected from the answer, before it breaks the certificate.</span>
          </li>
          <li class="flex gap-3">
            <span class="mono mt-0.5 text-server" aria-hidden="true">→</span>
            <span>CAA records checked up front, with the exact line to add.</span>
          </li>
        </ul>
        <p class="mono mt-8 text-xs text-muted">Example panel. Illustrative data.</p>
      </div>

      <!-- Static mock of the domain panel -->
      <figure class="min-w-0">
        <div class="overflow-hidden rounded-[var(--radius-card)] border border-line-2 bg-surface shadow-[0_30px_80px_-30px_rgba(0,0,0,0.8)]">
          <!-- window chrome -->
          <div class="flex items-center gap-2 border-b border-line bg-ink-2 px-4 py-2.5" aria-hidden="true">
            <span class="size-2.5 rounded-full bg-line-2" />
            <span class="size-2.5 rounded-full bg-line-2" />
            <span class="size-2.5 rounded-full bg-line-2" />
            <span class="mono ml-3 truncate text-[11px] text-muted">app / containers / k7m2q9 / domains</span>
          </div>

          <!-- header -->
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div class="min-w-0">
              <p class="mono truncate text-[15px] text-fg">data.shop.com</p>
              <p class="mono mt-0.5 text-[11px] text-muted">last checked 14 s ago · next check in 46 s</p>
            </div>
            <span class="mono inline-flex items-center gap-2 rounded-full border px-2.5 py-1 text-[11px]" :class="toneChip.bad">
              <span class="size-1.5 rounded-full bg-bad" aria-hidden="true" />
              3 issues
            </span>
          </div>

          <!-- resolvers -->
          <div class="border-b border-line px-5 py-4">
            <p class="mono text-[10px] uppercase tracking-[0.14em] text-muted">What resolvers see</p>
            <table class="mono mt-3 w-full text-left text-[12px]">
              <caption class="sr-only">Answers from public DNS resolvers for data.shop.com</caption>
              <thead class="sr-only">
                <tr><th scope="col">Resolver</th><th scope="col">Answer</th><th scope="col">Status</th></tr>
              </thead>
              <tbody>
                <tr v-for="r in resolvers" :key="r.name" class="border-t border-line/60 first:border-t-0">
                  <th scope="row" class="w-[8.5rem] py-2 pr-3 align-top font-normal">
                    <span class="text-fg">{{ r.name }}</span>
                    <span class="block text-[10.5px] text-muted">{{ r.ip }}</span>
                  </th>
                  <td class="break-all py-2 pr-3 align-top" :class="toneText[r.tone]">{{ r.sees }}</td>
                  <td class="hidden py-2 text-right align-top text-[11px] text-muted sm:table-cell">{{ r.note }}</td>
                </tr>
              </tbody>
            </table>
            <p class="mono mt-2 flex flex-wrap gap-x-3 border-t border-dashed border-line-2 pt-2.5 text-[12px]">
              <span class="w-[8.5rem] text-muted">expected</span>
              <span class="text-server">CNAME → eu.trk.example.io</span>
            </p>
          </div>

          <!-- checks -->
          <ul class="divide-y divide-line/70">
            <li v-for="c in checks" :key="c.label" class="grid grid-cols-[auto_1fr] gap-x-3 px-5 py-3.5">
              <span class="mt-1.5 size-2 rounded-full" :class="toneDot[c.tone]" aria-hidden="true" />
              <div class="min-w-0">
                <p class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                  <span class="text-sm font-medium text-fg">{{ c.label }}</span>
                  <span class="mono text-[11px]" :class="toneText[c.tone]">{{ c.status }}</span>
                </p>
                <p class="mono mt-1 break-words text-[12px] text-muted">{{ c.detail }}</p>
                <p v-if="c.fix" class="mono mt-1.5 break-words text-[12px] text-fg">
                  <span class="text-signal">fix</span> {{ c.fix }}
                </p>
              </div>
            </li>
          </ul>

          <!-- footer -->
          <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-ink-2 px-5 py-3">
            <span class="mono text-[11px] text-muted">Container config: not added yet. That's fine.</span>
            <span class="mono rounded-md border border-line-2 px-2.5 py-1 text-[11px] text-fg" aria-hidden="true">Re-check now</span>
          </div>
        </div>
        <figcaption class="sr-only">
          Mock of the Trackr domain panel for data.shop.com. Cloudflare's resolver still returns the old CNAME target usw.stape.io
          instead of the expected eu.trk.example.io. Google's resolver returns Cloudflare edge IPs, which means the record is proxied.
          A CAA record that only allows digicert.com blocks the certificate. Each issue shows the fix.
        </figcaption>
      </figure>
    </div>
  </section>
</template>
