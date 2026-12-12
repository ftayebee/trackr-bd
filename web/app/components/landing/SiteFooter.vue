<script setup lang="ts">
const year = new Date().getFullYear()
</script>

<template>
  <footer class="border-t border-line">
    <div class="mx-auto flex max-w-6xl flex-col gap-10 px-5 py-12 sm:px-8 md:flex-row md:justify-between">
      <div class="max-w-sm">
        <LandingLogo />
        <p class="mt-4 text-sm leading-relaxed text-muted">
          Managed server-side Google Tag Manager hosting on your own first-party domain. Pre-launch. Plans and limits are final at launch.
        </p>
      </div>

      <div class="grid grid-cols-2 gap-10 text-sm sm:grid-cols-3 sm:gap-16">
        <nav aria-labelledby="footer-product">
          <h2 id="footer-product" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">Product</h2>
          <ul class="mt-4 space-y-2.5">
            <li><a href="#journey" class="text-fg/90 hover:text-fg">How a hit travels</a></li>
            <li><a href="#tour" class="text-fg/90 hover:text-fg">Product tour</a></li>
            <li><a href="#integrations" class="text-fg/90 hover:text-fg">Integrations</a></li>
            <li><a href="#plans" class="text-fg/90 hover:text-fg">Plans</a></li>
          </ul>
        </nav>
        <nav aria-labelledby="footer-compare">
          <h2 id="footer-compare" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">Compare</h2>
          <ul class="mt-4 space-y-2.5">
            <li><a href="#compare" class="text-fg/90 hover:text-fg">How Trackr compares</a></li>
            <li><a href="#migrate" class="text-fg/90 hover:text-fg">Migrate</a></li>
          </ul>
        </nav>
        <nav aria-labelledby="footer-account">
          <h2 id="footer-account" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">Account</h2>
          <ul class="mt-4 space-y-2.5">
            <li><NuxtLink to="/register" class="text-fg/90 hover:text-fg">Start free</NuxtLink></li>
            <li><NuxtLink to="/login" class="text-fg/90 hover:text-fg">Sign in</NuxtLink></li>
          </ul>
        </nav>
      </div>
    </div>
    <div class="border-t border-line">
      <div class="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-6 text-xs text-muted sm:flex-row sm:justify-between sm:px-8">
        <p>© {{ year }} Trackr (working name)</p>
        <p>Google Tag Manager is a trademark of Google LLC. Trackr is not affiliated with Google.</p>
      </div>
    </div>
  </footer>
</template>
