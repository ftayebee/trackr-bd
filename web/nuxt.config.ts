import tailwindcss from '@tailwindcss/vite'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@pinia/nuxt', '@nuxt/image', '@nuxtjs/seo'],

  site: { url: 'https://trackr.bd', name: 'Trackr' },
  schemaOrg: { reactive: false, identity: { type: 'Organization', name: 'Trackr', url: 'https://trackr.bd' } },
  // @nuxtjs/seo bundles modules the landing page does not need; skew protection ships a service worker.
  skewProtection: false,
  linkChecker: { enabled: false },
  aiReady: { enabled: false },
  // The OG PNG is prerendered at build time; zeroRuntime drops the runtime renderer (satori, sharp) from the server bundle.
  ogImage: { zeroRuntime: true, defaults: { width: 1200, height: 630 } },
  // Auth screens are kept out of the index with noindex (routeRules) and the sitemap, not Disallow: a blocked URL cannot show its noindex.
  robots: { disallow: ['/app', '/__tabs-fixture'] },
  sitemap: { exclude: ['/app/**', '/login', '/register', '/forgot-password', '/reset-password', '/two-factor', '/invitations/**', '/__tabs-fixture'] },
  // Images are prerendered into /_ipx at build time. ipxStatic serves only those files and registers no runtime image
  // transformer, so arbitrary resize/format requests cannot reach the server.
  image: { provider: 'ipxStatic' },
  css: ['~/assets/css/main.css'],
  vite: { plugins: [tailwindcss()] },

  app: {
    head: {
      htmlAttrs: { lang: 'en' },
      title: 'Trackr — server-side tracking, hosted',
      meta: [
        { name: 'description', content: 'Managed server-side Google Tag Manager hosting with first-party domains, honest limits and DNS that tells you what is wrong.' },
        { name: 'theme-color', content: '#07090d' },
      ],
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
    '/app/**': { ssr: false, robots: false },
    '/login': { ssr: false, robots: false },
    '/register': { ssr: false, robots: false },
    '/forgot-password': { ssr: false, robots: false },
    '/reset-password': { ssr: false, robots: false },
    '/two-factor': { ssr: false, robots: false },
    '/invitations/**': { ssr: false, robots: false },
    '/__tabs-fixture': { robots: false },
  },
})
