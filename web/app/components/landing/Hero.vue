<template>
  <section aria-labelledby="hero-title" class="relative isolate overflow-hidden">
    <!-- backdrop: faint grid + two soft glows -->
    <div class="hero-grid pointer-events-none absolute inset-0 -z-10" aria-hidden="true" />
    <div
      class="pointer-events-none absolute -top-40 left-1/2 -z-10 h-[520px] w-[900px] -translate-x-1/2 rounded-full bg-server/[0.06] blur-3xl"
      aria-hidden="true"
    />

    <div class="mx-auto max-w-6xl px-5 pt-14 sm:px-8 sm:pt-20 lg:pt-24">
      <p class="mono inline-flex items-center gap-2 rounded-full border border-line-2 bg-surface/60 px-3 py-1 text-xs text-muted">
        <span class="relative flex size-2" aria-hidden="true">
          <span class="absolute inline-flex size-full rounded-full bg-signal opacity-60 motion-safe:animate-ping" />
          <span class="relative inline-flex size-2 rounded-full bg-signal" />
        </span>
        Server-side GTM hosting · pre-launch
      </p>

      <h1
        id="hero-title"
        class="mt-6 max-w-4xl font-display text-[2.35rem] font-semibold leading-[1.05] tracking-[-0.025em] text-fg sm:text-6xl lg:text-7xl"
      >
        Your tags, on your domain.
        <span class="block text-muted">Delivered server-side.</span>
      </h1>

      <p class="mt-6 max-w-2xl text-base leading-relaxed text-muted sm:text-lg">
        Hosted server-side Google Tag Manager on a first-party subdomain. Hits land on
        <span class="mono text-fg">data.shop.com</span>, and your container forwards them to GA4, Meta CAPI, TikTok and Google Ads.
        You get first-party cookies that survive Safari ITP, fewer events lost to ad blockers, and less JavaScript in the browser.
      </p>

      <div class="mt-8 flex flex-wrap items-center gap-3">
        <NuxtLink to="/register" class="btn-primary px-5 py-3 text-[15px]">
          Start free
          <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true"><path d="M2 7h10M8 3l4 4-4 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </NuxtLink>
        <NuxtLink to="/login" class="btn-ghost px-5 py-3 text-[15px]">Sign in</NuxtLink>
        <p class="mono w-full text-xs text-muted sm:ml-2 sm:w-auto">Free: 10k requests/mo · auto-upgrade off by default</p>
      </div>
    </div>

    <LandingHeroScene class="-mt-2 h-[340px] w-full sm:mt-0 sm:h-[420px] lg:h-[500px]" />

    <!-- the DNS record the whole thing hinges on -->
    <div class="mx-auto -mt-6 max-w-6xl px-5 pb-16 sm:px-8 sm:pb-24">
      <dl class="mono grid gap-px overflow-hidden rounded-xl border border-line bg-line text-xs grid-cols-2 sm:grid-cols-[1.3fr_0.6fr_1.4fr_1fr] sm:text-[13px]">
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">Host</dt>
          <dd class="mt-1 text-fg">data.shop.com</dd>
        </div>
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">Type</dt>
          <dd class="mt-1 text-fg">CNAME</dd>
        </div>
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">Target</dt>
          <dd class="mt-1 text-server">eu.trk.example.io</dd>
        </div>
        <div class="bg-ink-2 px-4 py-3">
          <dt class="text-[10px] uppercase tracking-[0.12em] text-muted">Result</dt>
          <dd class="mt-1 text-signal">first-party cookies</dd>
        </div>
      </dl>
    </div>
  </section>
</template>

<style scoped>
.hero-grid {
  background-image:
    linear-gradient(to right, color-mix(in oklab, var(--color-line) 55%, transparent) 1px, transparent 1px),
    linear-gradient(to bottom, color-mix(in oklab, var(--color-line) 55%, transparent) 1px, transparent 1px);
  background-size: 56px 56px;
  -webkit-mask-image: radial-gradient(ellipse 70% 55% at 50% 0%, #000 30%, transparent 100%);
  mask-image: radial-gradient(ellipse 70% 55% at 50% 0%, #000 30%, transparent 100%);
}
</style>
