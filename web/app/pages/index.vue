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
    <main id="main">
      <LandingHero />
      <LandingProofStrip />
      <LandingProblem />
      <LandingJourney />
      <LandingHowItWorks />
      <LandingDnsShowcase />
      <LandingLimits />
      <LandingTour />
      <LandingIntegrations />
      <LandingPersonas />
      <LandingCompare />
      <LandingMigration />
      <LandingPlans />
      <LandingSecurity />
      <LandingFaq />
      <LandingFinalCta />
    </main>
    <LandingSiteFooter />
  </div>
</template>
