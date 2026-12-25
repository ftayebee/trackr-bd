<script setup lang="ts">
const { t } = useI18n()
const year = new Date().getFullYear()
const localePath = useLocalePath()
const route = useRoute()
// Section links scroll on the landing page and go back to it from other pages (the docs).
const home = computed(() => (route.path === localePath('/') ? '' : localePath('/')))

// Every link points at a section of this page or an existing route (the legal row links /privacy and /terms).
const columns = computed(() => [
  {
    id: 'product',
    title: t('footer.product'),
    links: [
      { href: `${home.value}#journey`, label: t('footer.links.journey') },
      { href: `${home.value}#tour`, label: t('footer.links.tour') },
      { href: `${home.value}#integrations`, label: t('footer.links.integrations') },
      { href: `${home.value}#plans`, label: t('footer.links.plans') },
      { to: localePath('/pricing'), label: t('footer.links.pricing') },
    ],
  },
  {
    id: 'compare',
    title: t('footer.compare'),
    links: [
      { href: `${home.value}#compare`, label: t('footer.links.compare') },
      { href: `${home.value}#migrate`, label: t('footer.links.migrate') },
    ],
  },
  {
    id: 'resources',
    title: t('footer.resources'),
    links: [
      { href: `${home.value}#security`, label: t('footer.links.security') },
      { href: `${home.value}#faq`, label: t('footer.links.faq') },
      { to: localePath('/docs'), label: t('footer.links.docs') },
      { href: '/downloads/trackr-bd.zip', label: t('footer.links.wpPlugin'), download: true },
      { href: '/downloads/trackr-webhook-client.tpl', label: t('footer.links.gtmTemplate'), download: true },
    ],
  },
  {
    id: 'account',
    title: t('footer.account'),
    links: [
      { to: '/register', label: t('common.startFree') },
      { to: '/login', label: t('common.signIn') },
    ],
  },
])
</script>

<template>
  <footer class="border-t border-line bg-ink-2">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <!-- brand + link columns -->
      <div class="grid gap-12 pb-14 pt-16 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,2fr)] lg:gap-16">
        <div class="max-w-sm">
          <LandingLogo :height="36" />
          <p class="mt-5 text-sm leading-relaxed text-muted">{{ t('footer.blurb') }}</p>
          <div class="mt-6 flex items-center gap-3">
            <span class="text-xs font-medium text-muted" aria-hidden="true">{{ t('lang.navLabel') }}</span>
            <LandingLangSwitch />
          </div>
        </div>

        <div class="grid grid-cols-2 gap-x-8 gap-y-10 sm:grid-cols-4">
          <nav v-for="col in columns" :key="col.id" :aria-labelledby="`footer-${col.id}`">
            <h2 :id="`footer-${col.id}`" class="text-[13px] font-semibold text-fg">{{ col.title }}</h2>
            <ul class="mt-4 space-y-3 text-sm">
              <li v-for="l in col.links" :key="l.label">
                <NuxtLink v-if="'to' in l" :to="l.to" class="footer-link">{{ l.label }}</NuxtLink>
                <a v-else :href="l.href" :download="'download' in l ? '' : undefined" class="footer-link">{{ l.label }}</a>
              </li>
            </ul>
          </nav>
        </div>
      </div>

      <!-- legal row -->
      <div class="flex flex-col gap-3 border-t border-line py-6 text-xs leading-relaxed text-muted md:flex-row md:items-center md:justify-between md:gap-8">
        <p class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-1">
          <span>{{ t('footer.copyright', { year }) }}</span>
          <NuxtLink to="/privacy" class="footer-link">{{ t('footer.links.privacy') }}</NuxtLink>
          <NuxtLink to="/terms" class="footer-link">{{ t('footer.links.terms') }}</NuxtLink>
        </p>
        <p class="md:text-center">{{ t('footer.trademark') }}</p>
        <a href="#top" class="footer-link inline-flex shrink-0 items-center gap-1.5 self-start md:self-auto">
          {{ t('footer.backToTop') }}
          <svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 13V3M4 7l4-4 4 4" /></svg>
        </a>
      </div>
    </div>
  </footer>
</template>

<style scoped>
.footer-link {
  color: var(--color-muted);
  border-radius: 4px;
  text-decoration-line: underline;
  text-decoration-color: transparent;
  text-underline-offset: 4px;
  text-decoration-thickness: 1.5px;
  transition: color .2s, text-decoration-color .2s;
}
.footer-link:hover { color: var(--color-fg); text-decoration-color: var(--color-signal); }
@media (prefers-reduced-motion: reduce) { .footer-link { transition: none; } }
</style>
