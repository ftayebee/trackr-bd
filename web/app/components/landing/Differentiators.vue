<script setup lang="ts">
const roles = [
  { name: 'owner', note: 'the workspace itself' },
  { name: 'admin', note: 'members and settings' },
  { name: 'developer', note: 'containers and domains' },
  { name: 'billing', note: 'plans and invoices' },
  { name: 'viewer', note: 'read-only' },
]
</script>

<template>
  <section id="why" aria-labelledby="why-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="why-title" index="02" eyebrow="Why Trackr" title="Hosting that tells you the truth.">
        Server-side tagging fails quietly: a CNAME that points at the wrong place, a limit you didn't see coming.
        We built Trackr to say what's happening, early and in plain words.
      </LandingSectionHeading>

      <div class="mt-14 grid gap-4 lg:grid-cols-3">
        <!-- Honest limits -->
        <article class="card flex flex-col p-6 sm:p-8 lg:col-span-2">
          <h3 class="font-display text-xl font-semibold text-fg">Honest limits</h3>
          <p class="mt-2 max-w-xl text-sm leading-relaxed text-muted">
            Auto-upgrade is <strong class="font-medium text-fg">off</strong> by default. We warn you at 80% and at 100% of your monthly requests.
            Going over soft-blocks the container. It is never destroyed: config, domains and settings stay, and you decide whether to upgrade.
          </p>

          <div class="mt-8" aria-hidden="true">
            <div class="mono flex justify-between text-[11px] text-muted">
              <span>requests this month</span>
              <span><span class="text-fg">8,412</span> / 10,000</span>
            </div>
            <div class="relative mt-2 h-2.5 rounded-full bg-surface-2">
              <div class="absolute inset-y-0 left-0 w-[84%] rounded-full bg-gradient-to-r from-signal-dim via-signal to-warn" />
              <span class="absolute -inset-y-1.5 left-[80%] w-px bg-warn" />
              <span class="absolute -inset-y-1.5 right-0 w-px bg-bad" />
            </div>
            <div class="mono relative mt-2 h-4 text-[11px]">
              <span class="absolute left-[80%] -translate-x-1/2 text-warn">80%</span>
              <span class="absolute right-0 text-bad">100%</span>
            </div>
          </div>
          <ul class="mono mt-6 grid gap-2 text-[12.5px] sm:grid-cols-3">
            <li class="rounded-lg border border-line bg-ink-2 px-3 py-2"><span class="text-muted">auto_upgrade</span> <span class="text-fg">false</span></li>
            <li class="rounded-lg border border-warn/30 bg-warn/5 px-3 py-2 text-warn">80% → warning</li>
            <li class="rounded-lg border border-bad/30 bg-bad/5 px-3 py-2 text-bad">100% → soft block</li>
          </ul>
        </article>

        <!-- DNS diagnostics -->
        <article class="card flex flex-col p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">DNS that tells you what's wrong</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Instead of "Verifying" for up to 72 hours, you see what Cloudflare's and Google's resolvers actually return,
            and the exact fix.
          </p>
          <ul class="mono mt-6 space-y-2 text-[12.5px]">
            <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-bad" aria-hidden="true" /> wrong CNAME target</li>
            <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-warn" aria-hidden="true" /> record proxied by Cloudflare</li>
            <li class="flex items-center gap-2"><span class="size-1.5 rounded-full bg-bad" aria-hidden="true" /> CAA record blocks the certificate</li>
          </ul>
          <a href="#dns" class="mt-auto inline-flex items-center gap-1.5 pt-6 text-sm text-server hover:underline">
            See the domain panel <span aria-hidden="true">↓</span>
          </a>
        </article>

        <!-- Verify first -->
        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">Verify your domain first</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Add and verify your subdomain before your GTM config exists. DNS can propagate while you build tags, not after.
          </p>
          <p class="mono mt-6 text-[12.5px]">
            <span class="text-ok">data.shop.com</span> <span class="text-muted">· verified · config pending</span>
          </p>
        </article>

        <!-- Built-in URL -->
        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">A working URL from the start</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Every container gets a built-in HTTPS endpoint when you create it, so you can test before any DNS change.
          </p>
          <p class="mono mt-6 break-all text-[12.5px]">
            <span class="text-muted">https://</span><span class="text-server">{id}</span><span class="text-fg">.eu.trk.example.io</span>
          </p>
        </article>

        <!-- Roles -->
        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">Real team roles</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">Give your agency developer access without giving them your invoices.</p>
          <ul class="mt-5 space-y-1.5">
            <li v-for="r in roles" :key="r.name" class="mono flex items-baseline justify-between gap-3 text-[12px]">
              <span class="rounded border border-line-2 px-1.5 py-0.5 text-fg">{{ r.name }}</span>
              <span class="truncate text-right text-muted">{{ r.note }}</span>
            </li>
          </ul>
        </article>

        <!-- Alerts (roadmap) -->
        <article class="card flex flex-col gap-5 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8 lg:col-span-3">
          <div>
            <h3 class="flex flex-wrap items-center gap-3 font-display text-xl font-semibold text-fg">
              Alerts where your team already is
              <span class="mono rounded-full border border-server/40 bg-server/10 px-2 py-0.5 text-[11px] font-normal tracking-wide text-server">soon</span>
            </h3>
            <p class="mt-2 max-w-2xl text-sm leading-relaxed text-muted">
              Limit warnings and domain problems on Slack and signed webhooks, not only in an inbox. On the roadmap, not live yet.
            </p>
          </div>
          <ul class="mono flex flex-wrap gap-2 text-[12px]" aria-label="Planned alert channels">
            <li class="rounded-lg border border-line-2 px-3 py-1.5 text-fg">email</li>
            <li class="rounded-lg border border-dashed border-line-2 px-3 py-1.5 text-muted">slack · soon</li>
            <li class="rounded-lg border border-dashed border-line-2 px-3 py-1.5 text-muted">webhook · soon</li>
          </ul>
        </article>
      </div>
    </div>
  </section>
</template>
