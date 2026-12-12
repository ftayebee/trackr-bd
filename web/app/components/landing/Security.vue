<script setup lang="ts">
import { REGIONS, regionLabel } from '~/data/landing/regions'

const roles = [
  { name: 'owner', note: 'the workspace itself' },
  { name: 'admin', note: 'members and settings' },
  { name: 'developer', note: 'containers and domains' },
  { name: 'billing', note: 'plans and invoices' },
  { name: 'viewer', note: 'read-only' },
]

const items = [
  { title: 'Two-factor sign-in', body: 'Add a second factor to any account.' },
  { title: 'Audit log', body: 'See who changed what, and when.' },
  { title: 'GTM config encrypted at rest', body: 'Your container configuration is stored encrypted.' },
  { title: 'One isolated container per customer', body: 'Your traffic never shares a container with anyone else.' },
  { title: 'Automatic TLS', body: 'Certificates are issued and renewed for your domain.' },
]

const regions = REGIONS.map(regionLabel)
</script>

<template>
  <section id="security" aria-labelledby="security-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="security-title" index="12" eyebrow="Security" title="Security you can check" />

      <div class="mt-14 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <article v-for="i in items" :key="i.title" class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">{{ i.title }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">{{ i.body }}</p>
        </article>

        <article class="card p-6 sm:p-8">
          <h3 class="font-display text-xl font-semibold text-fg">Five roles</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">Give your agency developer access without giving them your invoices.</p>
          <ul class="mt-5 space-y-1.5">
            <li v-for="r in roles" :key="r.name" class="mono flex items-baseline justify-between gap-3 text-[12px]">
              <span class="rounded border border-line-2 px-1.5 py-0.5 text-fg">{{ r.name }}</span>
              <span class="truncate text-right text-muted">{{ r.note }}</span>
            </li>
          </ul>
        </article>

        <article class="card grid items-center gap-8 p-6 sm:col-span-2 sm:p-8 lg:col-span-3 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
          <div>
            <h3 class="flex flex-wrap items-center gap-3 font-display text-xl font-semibold text-fg">
              Region chosen per container
              <span class="mono rounded-full border border-server/40 bg-server/10 px-2 py-0.5 text-[11px] font-normal tracking-wide text-server">at launch</span>
            </h3>
            <ul class="mono mt-5 flex flex-wrap gap-2 text-[12px]">
              <li v-for="r in regions" :key="r" class="flex items-center gap-2 rounded-lg border border-line-2 px-3 py-1.5 text-fg">
                <span aria-hidden="true" class="h-1.5 w-1.5 rounded-full bg-signal shadow-[0_0_6px_var(--color-signal)]" />{{ r }}
              </li>
            </ul>
          </div>
          <div class="art-defer [--art-h:220px]">
            <LandingArtRegionMap />
          </div>
        </article>
      </div>
    </div>
  </section>
</template>
