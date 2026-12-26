<script setup lang="ts">
import { faqItems } from '~/data/landing/faq'
import interLatin from '@fontsource-variable/inter/files/inter-latin-wght-normal.woff2?url'
import spaceGroteskLatin from '@fontsource-variable/space-grotesk/files/space-grotesk-latin-wght-normal.woff2?url'
import notoBengali from '@fontsource-variable/noto-sans-bengali/files/noto-sans-bengali-bengali-wght-normal.woff2?url'

definePageMeta({ layout: 'marketing' })

const { t, locale } = useI18n()
const site = useSiteConfig()
const bn = locale.value === 'bn'

const title = t('meta.title')
const description = t('meta.description')

// Absolute URLs of this page in each language. `/` is English and also the x-default.
const origin = site.url.replace(/\/$/, '')
const urls = { en: `${origin}/`, bn: `${origin}/bn` }

// The title is a complete sentence already; skip the site-name suffix.
useHead({
  titleTemplate: '%s',
  htmlAttrs: { lang: locale.value },
  link: [
    { key: 'canonical', rel: 'canonical', href: bn ? urls.bn : urls.en },
    { key: 'hreflang-en', rel: 'alternate', hreflang: 'en', href: urls.en },
    { key: 'hreflang-bn', rel: 'alternate', hreflang: 'bn', href: urls.bn },
    { key: 'hreflang-x-default', rel: 'alternate', hreflang: 'x-default', href: urls.en },
  ],
})

useSeoMeta({
  title,
  description,
  ogTitle: title,
  ogDescription: description,
  ogType: 'website',
  ogUrl: bn ? urls.bn : urls.en,
  ogLocale: bn ? 'bn_BD' : 'en_US',
  ogLocaleAlternate: bn ? 'en_US' : 'bn_BD',
  twitterCard: 'summary_large_image',
  // The landing page is light (see main.css), unlike the app.head default.
  themeColor: '#f7f9fa',
  twitterTitle: title,
  twitterDescription: description,
})

// Preload the fonts the hero is set in, so text does not reflow when they swap in. Latin everywhere; the Bengali
// face only on /bn (it is never requested on /).
useHead({
  link: [interLatin, spaceGroteskLatin, ...(bn ? [notoBengali] : [])]
    .map(href => ({ rel: 'preload', as: 'font', type: 'font/woff2', href, crossorigin: 'anonymous' as const })),
})

// Satori cannot shape Bengali, so every language shares the English card (the template has Latin text only).
defineOgImage('Landing', {}, { alt: t('meta.ogImageAlt') })

const faq = faqItems(t)
useSchemaOrg([
  defineWebSite({ name: 'Trackr', description, inLanguage: locale.value }),
  defineSoftwareApp({ name: 'Trackr', applicationCategory: 'BusinessApplication', operatingSystem: 'Web' }),
  defineWebPage({ '@type': 'FAQPage', inLanguage: locale.value }),
  ...faq.map(f => defineQuestion({ name: f.q, acceptedAnswer: f.a, inLanguage: locale.value })),
])
</script>

<template>
  <div class="min-h-dvh bg-ink text-fg">
    <a
      href="#main"
      class="sr-only z-50 rounded-lg bg-accent px-4 py-2 text-sm font-medium text-on-accent focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
    >
      {{ t('meta.skipToContent') }}
    </a>
    <LandingSiteHeader />
    <!-- Sections with no client-side behaviour are never hydrated: their server-rendered HTML is
         final, and their JS is never downloaded or run. Every `hydrate-never` section below must
         stay non-interactive: no state, no event handlers, no NuxtLink (use plain anchors). -->
    <main id="main">
      <LandingHero />
      <LazyLandingProofStrip hydrate-never />
      <LazyLandingProblem hydrate-never />
      <LazyLandingJourney hydrate-never />
      <LazyLandingHowItWorks hydrate-never />
      <LazyLandingWordPress hydrate-never />
      <LandingDnsShowcase />
      <LazyLandingLimits hydrate-never />
      <LandingTour />
      <LazyLandingIntegrations hydrate-never />
      <LandingPersonas />
      <!-- Hydrated when scrolled into view: Trackr's column follows the live price list. -->
      <LazyLandingCompare hydrate-on-visible />
      <LazyLandingMigration hydrate-never />
      <LandingPlans />
      <LazyLandingSecurity hydrate-never />
      <LazyLandingFaq hydrate-never />
      <LandingFinalCta />
    </main>
    <LandingSiteFooter />
  </div>
</template>
