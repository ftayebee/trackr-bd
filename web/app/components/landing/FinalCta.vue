<template>
  <section id="start" aria-labelledby="cta-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <div class="relative isolate overflow-hidden rounded-[22px] border border-line-2 bg-ink-2 px-6 py-14 sm:px-12 sm:py-20">
        <!-- lime in, cyan out: the same idea as the hero, in two gradients -->
        <div class="pointer-events-none absolute -left-24 top-1/2 -z-10 h-72 w-72 -translate-y-1/2 rounded-full bg-signal/10 blur-3xl" aria-hidden="true" />
        <div class="pointer-events-none absolute -right-24 top-1/2 -z-10 h-72 w-72 -translate-y-1/2 rounded-full bg-server/10 blur-3xl" aria-hidden="true" />

        <p class="mono text-xs text-muted">
          <span class="text-signal">browser</span>
          <span aria-hidden="true"> ─── </span>
          <span class="text-fg">data.shop.com</span>
          <span aria-hidden="true"> ─── </span>
          <span class="text-server">vendors</span>
        </p>
        <h2 id="cta-title" class="mt-5 max-w-3xl font-display text-4xl font-semibold leading-[1.05] tracking-[-0.025em] text-fg sm:text-6xl">
          Point one CNAME.<br>
          <span class="text-muted">Keep your signal first-party.</span>
        </h2>
        <p class="mt-5 max-w-xl text-base text-muted">
          Create a container on Free and get a working URL right away. Add your domain whenever you're ready.
        </p>
        <div class="mt-8 flex flex-wrap gap-3">
          <NuxtLink to="/register" class="btn-primary px-5 py-3 text-[15px]">Start free</NuxtLink>
          <NuxtLink to="/login" class="btn-ghost px-5 py-3 text-[15px]">Sign in</NuxtLink>
        </div>
      </div>
    </div>
  </section>
</template>
