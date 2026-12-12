<script setup lang="ts">
const steps = [
  { name: 'Browser', body: 'A page view is sent to data.example.com, your own subdomain.', glyph: 'browser' },
  { name: 'Your domain', body: 'Your CNAME points at Trackr, and the TLS certificate is issued automatically.', glyph: 'domain' },
  { name: 'Gateway', body: 'Routes each request by host to your container.', glyph: 'gateway' },
  { name: 'Your sGTM container', body: 'Google\'s server-side GTM, isolated per customer, runs your clients and tags.', glyph: 'container' },
  { name: 'Vendors', body: 'Your tags forward the event to GA4, Meta CAPI, TikTok, Google Ads or any HTTP API.', glyph: 'vendors' },
]
</script>

<template>
  <section id="journey" aria-labelledby="journey-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="journey-title" index="02" eyebrow="The path" title="Where a hit goes" />
      <ol class="mt-14 flex flex-col gap-8 border-l border-line-2 pl-6 lg:grid lg:grid-cols-5 lg:gap-4 lg:border-l-0 lg:border-t lg:pl-0 lg:pt-8">
        <li v-for="(step, i) in steps" :key="step.name" class="relative">
          <span class="absolute -left-[31px] top-1 h-2.5 w-2.5 rounded-full bg-signal lg:-top-[37px] lg:left-0" aria-hidden="true" />
          <svg class="h-8 w-8 text-signal" viewBox="0 0 32 32" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" width="32" height="32">
            <template v-if="step.glyph === 'browser'">
              <rect x="3" y="6" width="26" height="20" rx="3" /><path d="M3 12h26M8 9h.01M12 9h.01" />
            </template>
            <template v-else-if="step.glyph === 'domain'">
              <circle cx="16" cy="16" r="12" /><path d="M4 16h24M16 4c4 4 4 20 0 24M16 4c-4 4-4 20 0 24" />
            </template>
            <template v-else-if="step.glyph === 'gateway'">
              <path d="M4 16h8M20 8h8M20 24h8M12 16l8-8M12 16l8 8" /><circle cx="12" cy="16" r="2" />
            </template>
            <template v-else-if="step.glyph === 'container'">
              <path d="M16 3l11 6v14l-11 6-11-6V9z" /><path d="M5 9l11 6 11-6M16 15v14" />
            </template>
            <template v-else>
              <circle cx="7" cy="16" r="3" /><circle cx="25" cy="7" r="3" /><circle cx="25" cy="16" r="3" /><circle cx="25" cy="25" r="3" /><path d="M10 16h12M10 15l12-7M10 17l12 7" />
            </template>
          </svg>
          <p class="mono mt-3 text-xs text-muted">step {{ i + 1 }}</p>
          <h3 class="mt-1 font-display text-lg font-semibold text-fg">{{ step.name }}</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">{{ step.body }}</p>
        </li>
      </ol>
    </div>
  </section>
</template>
