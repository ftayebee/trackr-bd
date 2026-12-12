import tailwindcss from '@tailwindcss/vite'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@pinia/nuxt', '@nuxt/image'],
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
    '/app/**': { ssr: false },
    '/login': { ssr: false },
    '/register': { ssr: false },
    '/forgot-password': { ssr: false },
    '/reset-password': { ssr: false },
    '/two-factor': { ssr: false },
    '/invitations/**': { ssr: false },
  },
})
