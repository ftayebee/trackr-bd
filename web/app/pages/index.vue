<script setup lang="ts">
import { FAQ } from '~/data/landing/faq'
import interLatin from '@fontsource-variable/inter/files/inter-latin-wght-normal.woff2?url'
import spaceGroteskLatin from '@fontsource-variable/space-grotesk/files/space-grotesk-latin-wght-normal.woff2?url'

definePageMeta({ layout: 'marketing' })

const title = 'Trackr: server-side GTM hosting on your own domain'
const description
  = 'Managed server-side Google Tag Manager on a first-party subdomain. Honest limits that never delete your data, DNS diagnostics that show what each resolver sees, and a built-in URL from the moment you create a container.'

// The title is a complete sentence already; skip the site-name suffix.
useHead({ titleTemplate: '%s' })

useSeoMeta({
  title,
  description,
  ogTitle: title,
  ogDescription: description,
  ogType: 'website',
  twitterCard: 'summary_large_image',
  twitterTitle: title,
  twitterDescription: description,
})

// Preload the two latin variable fonts the hero is set in, so text does not reflow when they swap in.
useHead({
  link: [interLatin, spaceGroteskLatin].map(href => ({ rel: 'preload', as: 'font', type: 'font/woff2', href, crossorigin: 'anonymous' as const })),
})

defineOgImage('Landing', {}, { alt: 'Trackr: your tags, on your domain, delivered server-side.' })

useSchemaOrg([
  defineWebSite({ name: 'Trackr', description }),
  defineSoftwareApp({ name: 'Trackr', applicationCategory: 'BusinessApplication', operatingSystem: 'Web' }),
  defineWebPage({ '@type': 'FAQPage' }),
  ...FAQ.map(f => defineQuestion({ name: f.q, acceptedAnswer: f.a })),
])
</script>

<template>
  <div class="min-h-dvh bg-ink text-fg">
    <a
      href="#main"
      class="sr-only z-50 rounded-lg bg-signal px-4 py-2 text-sm font-medium text-ink focus:not-sr-only focus:fixed focus:left-4 focus:top-4"
    >
      Skip to content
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
      <LandingDnsShowcase />
      <LazyLandingLimits hydrate-never />
      <LandingTour />
      <LazyLandingIntegrations hydrate-never />
      <LandingPersonas />
      <LazyLandingCompare hydrate-never />
      <LazyLandingMigration hydrate-never />
      <LandingPlans />
      <LazyLandingSecurity hydrate-never />
      <LazyLandingFaq hydrate-never />
      <LandingFinalCta />
    </main>
    <LandingSiteFooter />
  </div>
</template>
