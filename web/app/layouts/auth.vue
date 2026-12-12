<script setup lang="ts">
import { Globe, LockKeyhole, Server, ShieldCheck } from 'lucide-vue-next'
</script>

<template>
  <div class="grid min-h-dvh bg-ink lg:grid-cols-[1.1fr_1fr]">
    <!-- Brand panel -->
    <section class="relative hidden overflow-hidden bg-brand-950 lg:flex lg:flex-col lg:justify-between lg:p-12">
      <div class="absolute inset-0 bg-[radial-gradient(circle_at_20%_20%,rgb(39_187_169/.35),transparent_45%),radial-gradient(circle_at_80%_70%,rgb(87_215_196/.18),transparent_40%)]" />
      <div class="grain absolute inset-0" />
      <div class="float absolute right-[14%] top-[16%] grid size-24 place-items-center rounded-3xl bg-gradient-to-br from-white/90 to-brand-200 shadow-2xl ring-1 ring-white/20"><Server class="size-11 text-brand-700" :stroke-width="2" /></div>
      <div class="float absolute right-[10%] top-[60%] grid size-14 place-items-center rounded-2xl bg-gradient-to-br from-sky-200/90 to-white/80 opacity-80 blur-[1px] [animation-delay:-2s]"><Globe class="size-7 text-sky-700" /></div>
      <div class="float absolute bottom-[12%] right-[28%] size-20 rounded-full bg-white/10 ring-1 ring-white/20 backdrop-blur-md [animation-delay:-4s]" />
      <div class="float absolute left-[56%] top-[34%] size-6 rounded-full bg-brand-300/70 [animation-delay:-1s]" />

      <NuxtLink to="/" class="relative flex items-center gap-3">
        <span class="grid size-11 place-items-center rounded-2xl bg-gradient-to-br from-brand-300 to-brand-600 shadow-[0_10px_30px_-6px_rgb(39_187_169/.7)]">
          <AppLogo class="size-7" bare />
        </span>
        <span class="font-display text-xl font-extrabold text-white">Trackr</span>
      </NuxtLink>

      <div class="relative max-w-lg">
        <h1 class="font-display text-5xl font-extrabold leading-[1.05] tracking-tight text-white">
          <span class="block">Your tags.</span>
          <span class="block">Your domain.</span>
          <span class="block bg-gradient-to-r from-brand-200 to-brand-400 bg-clip-text text-transparent">Server-side.</span>
        </h1>
        <p class="mt-5 text-[15px] leading-relaxed text-brand-100/70">
          Hosted server-side Google Tag Manager on a first-party subdomain, with DNS checks that tell you exactly what is wrong.
        </p>
        <div class="mt-8 flex flex-wrap gap-2">
          <span v-for="c in ['First-party domains', 'GA4 & Meta CAPI', 'Automatic HTTPS', 'Honest limits']" :key="c" class="rounded-full border border-white/10 bg-white/5 px-3 py-1.5 text-xs font-medium text-brand-100 backdrop-blur-md">{{ c }}</span>
        </div>
      </div>

      <p class="relative text-xs text-brand-200/50">© {{ new Date().getFullYear() }} Trackr</p>
    </section>

    <!-- Form -->
    <section class="relative flex items-center justify-center px-6 py-12">
      <div class="absolute right-4 top-4"><UiThemeSwitch /></div>
      <div class="auth-form w-full max-w-sm">
        <NuxtLink to="/" class="mb-8 inline-grid size-11 place-items-center rounded-2xl bg-gradient-to-br from-brand-400 to-brand-700 lg:hidden">
          <AppLogo class="size-7" bare />
        </NuxtLink>
        <slot />
        <p class="mt-8 flex items-center gap-2 text-xs text-muted">
          <ShieldCheck class="size-4 text-signal" />Encrypted session<LockKeyhole class="ml-2 size-3.5 text-faint" />Two-factor available
        </p>
      </div>
    </section>
  </div>
</template>

<style scoped>
/* The auth pages wrap their form in a card; on this layout the form sits on the page instead. */
.auth-form :deep(> .card) { background: transparent; border: 0; box-shadow: none; padding: 0; }
.auth-form :deep(> .card > h1:first-child) { font-family: var(--font-display); font-size: 1.875rem; line-height: 2.25rem; font-weight: 800; letter-spacing: -0.025em; }
.auth-form :deep(.input) { height: 3rem; font-size: 15px; }
.auth-form :deep(.btn-primary) { height: 3rem; font-size: 15px; }
.float { animation: float 8s ease-in-out infinite; }
@keyframes float { 0%, 100% { transform: translateY(0) } 50% { transform: translateY(-14px) } }
@media (prefers-reduced-motion: reduce) { .float { animation: none; } }
</style>
