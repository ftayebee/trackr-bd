<script setup lang="ts">
const { t } = useI18n()
const year = new Date().getFullYear()
</script>

<template>
  <footer class="border-t border-line">
    <div class="mx-auto flex max-w-6xl flex-col gap-10 px-5 py-12 sm:px-8 md:flex-row md:justify-between">
      <div class="max-w-sm">
        <LandingLogo />
        <p class="mt-4 text-sm leading-relaxed text-muted">
          {{ t('footer.blurb') }}
        </p>
      </div>

      <div class="grid grid-cols-2 gap-10 text-sm sm:grid-cols-4 sm:gap-12">
        <nav aria-labelledby="footer-product">
          <h2 id="footer-product" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">{{ t('footer.product') }}</h2>
          <ul class="mt-4 space-y-2.5">
            <li><a href="#journey" class="text-fg/90 hover:text-fg">{{ t('footer.links.journey') }}</a></li>
            <li><a href="#tour" class="text-fg/90 hover:text-fg">{{ t('footer.links.tour') }}</a></li>
            <li><a href="#integrations" class="text-fg/90 hover:text-fg">{{ t('footer.links.integrations') }}</a></li>
            <li><a href="#plans" class="text-fg/90 hover:text-fg">{{ t('footer.links.plans') }}</a></li>
          </ul>
        </nav>
        <nav aria-labelledby="footer-compare">
          <h2 id="footer-compare" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">{{ t('footer.compare') }}</h2>
          <ul class="mt-4 space-y-2.5">
            <li><a href="#compare" class="text-fg/90 hover:text-fg">{{ t('footer.links.compare') }}</a></li>
            <li><a href="#migrate" class="text-fg/90 hover:text-fg">{{ t('footer.links.migrate') }}</a></li>
          </ul>
        </nav>
        <nav aria-labelledby="footer-account">
          <h2 id="footer-account" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">{{ t('footer.account') }}</h2>
          <ul class="mt-4 space-y-2.5">
            <li><NuxtLink to="/register" class="text-fg/90 hover:text-fg">{{ t('common.startFree') }}</NuxtLink></li>
            <li><NuxtLink to="/login" class="text-fg/90 hover:text-fg">{{ t('common.signIn') }}</NuxtLink></li>
          </ul>
        </nav>
        <nav aria-labelledby="footer-language">
          <h2 id="footer-language" class="mono text-[11px] uppercase tracking-[0.14em] text-muted">{{ t('lang.navLabel') }}</h2>
          <ul class="mt-4 space-y-2.5">
            <li><LandingLangSwitch class="text-fg/90 underline-offset-4 hover:text-fg hover:underline" /></li>
          </ul>
        </nav>
      </div>
    </div>
    <div class="border-t border-line">
      <div class="mx-auto flex max-w-6xl flex-col gap-2 px-5 py-6 text-xs text-muted sm:flex-row sm:justify-between sm:px-8">
        <p>{{ t('footer.copyright', { year }) }}</p>
        <p>{{ t('footer.trademark') }}</p>
      </div>
    </div>
  </footer>
</template>
