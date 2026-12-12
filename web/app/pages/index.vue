<script setup lang="ts">
import { FAQ } from '~/data/landing/faq'

definePageMeta({ layout: 'marketing' })

const title = 'Trackr: server-side GTM hosting on your own domain'
const description
  = 'Managed server-side Google Tag Manager on a first-party subdomain. Honest limits that never delete your data, DNS diagnostics that show what each resolver sees, and a built-in URL from the moment you create a container.'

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
         final, and their JS is never downloaded or run. -->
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
