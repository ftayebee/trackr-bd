<script setup lang="ts">
const tabs = [
  { id: 'ecommerce', label: 'E-commerce' },
  { id: 'agencies', label: 'Agencies' },
  { id: 'developers', label: 'Developers' },
  { id: 'leadgen', label: 'Lead gen and SaaS' },
]

const panels: Record<string, { body: string, bullets: { text: string, atLaunch?: boolean }[] }> = {
  ecommerce: {
    body: 'Ad blockers and browser limits hide purchases from your pixels. Send them from a server on your own domain instead.',
    bullets: [
      { text: 'Meta Conversions API and GA4 purchase events through real GTM' },
      { text: 'For a Facebook-ad store with cash-on-delivery orders, send the purchase event from your backend when the order is confirmed.', atLaunch: true },
      { text: 'A custom subdomain with automatic TLS and DNS checks' },
    ],
  },
  agencies: {
    body: 'Keep each client in their own workspace, with the right access for each person. Changes are recorded in an audit log.',
    bullets: [
      { text: 'One workspace per client' },
      { text: 'Roles: owner, admin, developer, billing and viewer, plus invitations' },
      { text: 'An audit log of who changed what, and when' },
    ],
  },
  developers: {
    body: 'It is Google\'s official gtm-cloud-image, so your containers and templates work as they do anywhere else. Configuration stays encrypted.',
    bullets: [
      { text: 'GTM-native: any tag or template that runs on server-side GTM' },
      { text: 'A container API key shown once, which you can rotate' },
      { text: 'GTM config encrypted at rest, and optional 2FA on accounts' },
    ],
  },
  leadgen: {
    body: 'Form and sign-up conversions are lost when the browser drops the request. Send them server-side so the ad platforms still see them.',
    bullets: [
      { text: 'Form and sign-up conversions to GA4, Meta and Google Ads' },
      { text: 'First-party endpoint on your own subdomain' },
      { text: 'A built-in URL ready the moment you create a container' },
    ],
  },
}

const active = ref('ecommerce')
</script>

<template>
  <section id="who" aria-labelledby="who-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="who-title" index="08" eyebrow="Audience" title="Who it's for" />

      <div class="mt-12">
        <LandingTabs v-model="active" :tabs="tabs" label="Who it's for">
          <template v-for="t in tabs" :key="t.id" #[t.id]>
            <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,25rem)]">
              <article class="card p-6 sm:p-8">
                <h3 class="font-display text-xl font-semibold text-fg">{{ t.label }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">{{ panels[t.id]!.body }}</p>
                <ul class="mt-5 space-y-2 text-sm text-muted">
                  <li v-for="b in panels[t.id]!.bullets" :key="b.text" class="flex gap-2">
                    <span aria-hidden="true" class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-signal" />
                    <span>
                      {{ b.text }}
                      <span v-if="b.atLaunch" class="mono ml-1 inline-block rounded-full border border-server/40 bg-server/10 px-2 py-0.5 text-[11px] tracking-wide text-server">at launch</span>
                    </span>
                  </li>
                </ul>
              </article>
              <div class="art-defer w-full max-w-lg overflow-hidden rounded-[var(--radius-card)] border border-line bg-ink-2 [--art-h:260px] lg:max-w-none">
                <!-- Static art: never hydrated, so the tabs' hydration does not walk these SVGs. -->
                <LazyLandingArtPersonaStore v-if="t.id === 'ecommerce'" hydrate-never />
                <LazyLandingArtPersonaAgency v-else-if="t.id === 'agencies'" hydrate-never />
                <LazyLandingArtPersonaDeveloper v-else-if="t.id === 'developers'" hydrate-never />
                <LazyLandingArtPersonaLeadgen v-else hydrate-never />
              </div>
            </div>
          </template>
        </LandingTabs>
      </div>
    </div>
  </section>
</template>
