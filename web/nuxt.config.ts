import tailwindcss from '@tailwindcss/vite'

export default defineNuxtConfig({
  compatibilityDate: '2025-07-15',
  devtools: { enabled: true },
  modules: ['@pinia/nuxt'],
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
      // Applies the console theme before first paint so there is no flash. Mirrors useTheme.ts.
      script: [{
        tagPriority: 'critical',
        innerHTML: `(function(){try{var p=location.pathname,c=['/app','/admin','/login','/register','/forgot-password','/reset-password','/two-factor','/invitations'].some(function(x){return p===x||p.indexOf(x+'/')===0});var t=localStorage.getItem('trackr-theme')||'system';if(t==='system')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';var e=document.documentElement.classList;if(c)e.add('console');e.add('theme-'+t)}catch(_){}})()`,
      }],
    },
  },

  runtimeConfig: {
    // Laravel control-plane API, proxied by server/middleware/api-proxy.ts. Override with NUXT_API_ORIGIN.
    apiOrigin: 'http://localhost:8710',
    public: { appName: 'Trackr' },
  },

  routeRules: {
    // Marketing pages render on the server; the dashboard and auth screens are client-only.
    '/app/**': { ssr: false },
    '/admin': { ssr: false },
    '/admin/**': { ssr: false },
    '/login': { ssr: false },
    '/register': { ssr: false },
    '/forgot-password': { ssr: false },
    '/reset-password': { ssr: false },
    '/two-factor': { ssr: false },
    '/invitations/**': { ssr: false },
  },
})
