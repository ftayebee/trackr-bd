import tailwindcss from '@tailwindcss/vite'
import { DOC_STEPS } from './app/data/docs/steps'

// The setup guide's pages in both languages, prerendered as static HTML.
const docsRoutes = ['', '/bn'].flatMap(prefix => [`${prefix}/docs`, ...DOC_STEPS.map(s => `${prefix}/docs/${s.slug}`)])

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@pinia/nuxt', '@nuxt/image', '@nuxtjs/i18n', '@nuxtjs/seo'],

  site: { url: 'https://trackr.bd', name: 'Trackr' },
  schemaOrg: { reactive: false, identity: { type: 'Organization', name: 'Trackr', url: 'https://trackr.bd' } },
  // @nuxtjs/seo bundles modules the landing page does not need; skew protection ships a service worker.
  skewProtection: false,
  linkChecker: { enabled: false },
  // app.head pins lang="en" on purpose (see app.head); the landing page overrides it per locale.
  seo: { validateAppHead: false },
  aiReady: { enabled: false },
  // The OG PNG is prerendered at build time; zeroRuntime drops the runtime renderer (satori, sharp) from the server bundle.
  ogImage: { zeroRuntime: true, defaults: { width: 1200, height: 630 } },
  // Auth screens are kept out of the index with noindex (routeRules) and the sitemap, not Disallow: a blocked URL cannot show its noindex.
  // autoI18n off: only the landing page and /docs are localised, so there is no /bn/app to disallow.
  robots: { disallow: ['/app', '/admin', '/__tabs-fixture'], autoI18n: false },
  // One sitemap (not one per locale) listing /, /bn and the docs in both languages, each with its hreflang alternates.
  sitemap: { sitemaps: false, exclude: ['/app/**', '/admin', '/admin/**', '/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/two-factor', '/invitations/**', '/unsubscribe', '/__tabs-fixture'] },
  // Images are prerendered into /_ipx at build time. ipxStatic serves only those files and registers no runtime image
  // transformer, so arbitrary resize/format requests cannot reach the server.
  image: { provider: 'ipxStatic' },
  // The landing page is in English (/) and Bangla (/bn). Everything else stays English-only at its current URL: see the
  // pages:extend hook below. No browser-language redirect, so each URL always serves the same language (SEO, prerender).
  i18n: {
    baseUrl: 'https://trackr.bd',
    defaultLocale: 'en',
    strategy: 'prefix_except_default',
    detectBrowserLanguage: false,
    // Each locale's messages load lazily, so a page only ever downloads its own language.
    locales: [
      { code: 'en', language: 'en', name: 'English', file: 'en.json' },
      { code: 'bn', language: 'bn', name: 'বাংলা', file: 'bn.json' },
    ],
    // No global <i18n-t> component or v-t directive: the landing page only calls t().
    bundle: { fullInstall: false },
    experimental: { prerenderMessages: true },
  },
  hooks: {
    // Only the landing page, /pricing and the setup guide (/docs) are localised. Marking every other page `i18n: false` keeps
    // /login, /register, /app/** and the rest at their English-only URLs, with no /bn/... copies.
    'pages:extend'(pages) {
      const optOut = (list: typeof pages) => {
        for (const page of list) {
          if (page.path !== '/' && page.path !== '/pricing' && !page.path.startsWith('/docs')) page.meta = { ...page.meta, i18n: false }
          if (page.children?.length) optOut(page.children)
        }
      }
      optOut(pages)
    },
  },
  nitro: { prerender: { routes: [...docsRoutes, '/privacy', '/terms'] } },
  css: ['~/assets/css/main.css'],
  vite: { plugins: [tailwindcss()] },

  app: {
    head: {
      // Every page but the landing page is English-only; the landing page sets lang per locale (pages/index.vue).
      htmlAttrs: { lang: 'en' },
      title: 'Trackr — server-side tracking, hosted',
      meta: [
        { name: 'description', content: 'Managed server-side Google Tag Manager hosting with first-party domains, honest limits and DNS that tells you what is wrong.' },
        { name: 'theme-color', content: '#0b1530' },
      ],
      // The Trackr BD mark (scripts/brand-assets.mjs builds these from the master logo).
      link: [
        { rel: 'icon', href: '/favicon.ico', sizes: '16x16 32x32 48x48' },
        { rel: 'icon', type: 'image/png', sizes: '32x32', href: '/brand/favicon-32.png' },
        { rel: 'icon', type: 'image/png', sizes: '16x16', href: '/brand/favicon-16.png' },
        { rel: 'apple-touch-icon', sizes: '180x180', href: '/apple-touch-icon.png' },
      ],
      // Applies the console theme before first paint so there is no flash. Mirrors useTheme.ts.
      script: [{
        tagPriority: 'critical',
        innerHTML: `(function(){try{var p=location.pathname,c=['/app','/admin','/login','/register','/forgot-password','/reset-password','/verify-email','/two-factor','/invitations','/unsubscribe'].some(function(x){return p===x||p.indexOf(x+'/')===0});var t=localStorage.getItem('trackr-theme')||'system';if(t==='system')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';var e=document.documentElement.classList;if(c)e.add('console');e.add('theme-'+t)}catch(_){}})()`,
      }],
    },
  },

  // /pricing renders from the live price list, cached for a few minutes in production (in development the cache would
  // keep serving the page as it was before an edit).
  $production: {
    routeRules: {
      '/pricing': { swr: 300 },
      '/bn/pricing': { swr: 300 },
    },
  },

  runtimeConfig: {
    // Laravel control-plane API, proxied by server/middleware/api-proxy.ts. Override with NUXT_API_ORIGIN.
    apiOrigin: 'http://localhost:8710',
    public: { appName: 'Trackr', testFixtures: false },
  },

  routeRules: {
    // Marketing pages render on the server; the dashboard and auth screens are client-only.
    '/': { prerender: true },
    '/bn': { prerender: true },
    ...Object.fromEntries(docsRoutes.map(r => [r, { prerender: true }])),
    '/app/**': { ssr: false, robots: false },
    '/admin': { ssr: false, robots: false },
    '/admin/**': { ssr: false, robots: false },
    '/login': { ssr: false, robots: false },
    '/register': { ssr: false, robots: false },
    '/forgot-password': { ssr: false, robots: false },
    '/reset-password': { ssr: false, robots: false },
    '/verify-email': { ssr: false, robots: false },
    '/two-factor': { ssr: false, robots: false },
    '/invitations/**': { ssr: false, robots: false },
    '/unsubscribe': { ssr: false, robots: false },
    '/__tabs-fixture': { robots: false },
  },
})
