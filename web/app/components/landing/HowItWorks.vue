<template>
  <section id="how" aria-labelledby="how-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="how-title" index="03" eyebrow="How it works" title="Three steps. The first one already gives you a URL.">
        No servers to size and no Cloud Run to babysit. Steps 2 and 3 do not depend on each other, so DNS can propagate while you set up GTM.
      </LandingSectionHeading>

      <ol class="mt-14 grid grid-cols-[minmax(0,1fr)] gap-px overflow-hidden rounded-[var(--radius-card)] border border-line bg-line lg:grid-cols-3">
        <!-- 1 -->
        <li class="flex flex-col bg-ink-2 p-6 sm:p-8">
          <div class="flex items-baseline justify-between gap-3">
            <span class="mono shrink-0 text-xs text-muted">step 1</span>
            <span class="mono text-xs text-ok">about 1 min</span>
          </div>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">Create a container</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Pick a region and name it. It gets a working built-in URL straight away, before you touch DNS.
          </p>
          <div class="mono mt-auto pt-6 text-[12.5px]">
            <div class="break-all rounded-lg border border-line bg-ink px-3 py-2.5">
              <span class="text-muted">https://</span><span class="text-server">k7m2q9</span><span class="text-fg">.eu.trk.example.com</span>
            </div>
          </div>
        </li>

        <!-- 2 -->
        <li class="flex flex-col bg-ink-2 p-6 sm:p-8">
          <div class="flex items-baseline justify-between gap-3">
            <span class="mono shrink-0 text-xs text-muted">step 2</span>
            <span class="mono text-right text-xs text-muted">about 2 min + DNS propagation</span>
          </div>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">Point a CNAME</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Add one record on a subdomain you own. We verify it and issue the certificate, even if your GTM config doesn't exist yet.
          </p>
          <div class="mono mt-auto pt-6 text-[12.5px]">
            <div class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-lg border border-line bg-ink px-3 py-2.5">
              <span class="text-muted">host</span><span class="text-fg">data.example.com</span>
              <span class="text-muted">type</span><span class="text-fg">CNAME</span>
              <span class="text-muted">value</span><span class="text-server">eu.trk.example.com</span>
            </div>
            <ul data-testid="domain-states" aria-label="Domain states, in order" class="mt-3 flex flex-wrap items-center gap-x-1.5 gap-y-1.5">
              <li v-for="(state, i) in ['pending_dns', 'dns_ok', 'issuing', 'active']" :key="state" class="flex items-center gap-1.5">
                <UiStatusBadge :status="state" class="mono" />
                <span v-if="i < 3" class="text-muted" aria-hidden="true">→</span>
              </li>
            </ul>
          </div>
        </li>

        <!-- 3 -->
        <li class="flex flex-col bg-ink-2 p-6 sm:p-8">
          <div class="flex items-baseline justify-between gap-3">
            <span class="mono shrink-0 text-xs text-muted">step 3</span>
            <span class="mono text-xs text-muted">about 2 min</span>
          </div>
          <h3 class="mt-5 font-display text-xl font-semibold text-fg">Paste your GTM config</h3>
          <p class="mt-2 text-sm leading-relaxed text-muted">
            Copy the container config string from your server container in Google Tag Manager. We run the tagging server for you.
          </p>
          <div class="mono mt-auto pt-6 text-[12.5px]">
            <div class="flex items-center justify-between gap-3 rounded-lg border border-line bg-ink px-3 py-2.5">
              <span class="truncate text-fg">aWQ9R1RNLVhYWFhYWFgmZW52PTEmYXV0aD1...</span>
              <span class="shrink-0 rounded bg-ok/10 px-1.5 py-0.5 text-[11px] text-ok">running</span>
            </div>
          </div>
        </li>
      </ol>

      <div class="mx-auto mt-10 max-w-5xl">
        <LandingBrowserFrame url="app.trackr.bd/app/containers/…">
          <NuxtPicture
            src="/screens/container.png"
            format="avif,webp"
            width="1440"
            height="900"
            sizes="sm:100vw lg:1024px"
            loading="lazy"
            alt="Container page for Example Store (web) after all three steps: container created with its built-in URL, the first-party domain data.example.com active, and the GTM config GTM-WEB12345 running, with the server container URL to paste into GTM."
            class="block"
            :img-attrs="{ class: 'block h-auto w-full' }"
          />
        </LandingBrowserFrame>
        <p class="mono mt-3 text-xs text-muted">All three steps done: the container page ticks each one off. <span class="text-muted">· example data</span></p>
      </div>
    </div>
  </section>
</template>
