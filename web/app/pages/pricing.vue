<script setup lang="ts">
import { limitPolicySentence } from '~/data/landing/limits'
import { shortCount } from '~/data/landing/plans'
import { FALLBACK_BDT_PER_USD } from '~/data/pricing/stape'
import { DEFAULT_PERIODS } from '~/utils/billing-periods'
import { supportLinks } from '~/utils/support'
import { REQUESTS_PER_PAGE } from '~/utils/landing/estimate'

definePageMeta({ layout: 'marketing' })

const { t, locale } = useI18n()
const site = useSiteConfig()
const bn = locale.value === 'bn'

// Every plan on sale, rendered on the server from the price list (the page is cached briefly, see routeRules), then
// fetched again in the browser so an admin's change shows at once.
const { plans, catalog, load } = usePlanCatalog()
await useAsyncData('pricing-plans', load)
const { platform, loadPlatform, currency, period, currencies, takaPeriods, periods, periodName } = usePriceToggles()
onMounted(() => {
  loadPlatform()
  load()
})

const bdtPerUsd = computed(() => platform.value?.bdt_per_usd || FALLBACK_BDT_PER_USD)
const largest = computed(() => Math.max(...plans.value.map(p => p.requests)))
const contact = computed(() => {
  const links = supportLinks(platform.value?.company)
  return links.email ?? links.whatsapp ?? '/docs'
})

const faq = computed(() => [
  { q: t('plans.requestQuestion'), a: t('plans.requestAnswer', { perPage: REQUESTS_PER_PAGE }) },
  { q: t('pricing.faq.perContainerQ'), a: t('pricing.faq.perContainerA') },
  { q: t('pricing.faq.overQ'), a: limitPolicySentence(t) },
  { q: t('pricing.faq.payQ'), a: t('pricing.faq.payA') },
  { q: t('pricing.faq.changeQ'), a: t('pricing.faq.changeA') },
  { q: t('pricing.faq.stapeQ'), a: t('pricing.faq.stapeA') },
])

const title = t('pricing.meta.title')
const description = t('pricing.meta.description')
const origin = site.url.replace(/\/$/, '')
const urls = { en: `${origin}/pricing`, bn: `${origin}/bn/pricing` }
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
  themeColor: '#f7f9fa',
  twitterCard: 'summary_large_image',
})
useSchemaOrg([
  defineWebPage({ '@type': 'FAQPage', inLanguage: locale.value }),
  ...faq.value.map(f => defineQuestion({ name: f.q, acceptedAnswer: f.a, inLanguage: locale.value })),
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
    <main id="main">
      <section aria-labelledby="pricing-title" class="pt-14 pb-16 sm:pt-20 sm:pb-20">
        <div class="mx-auto max-w-6xl px-5 sm:px-8">
          <div class="mx-auto max-w-3xl text-center">
            <p class="mono text-xs uppercase tracking-[0.14em] text-signal">{{ t('pricing.eyebrow') }}</p>
            <h1 id="pricing-title" class="mt-4 font-display text-4xl font-semibold leading-tight tracking-[-0.02em] text-fg sm:text-5xl">
              {{ t('pricing.title') }}
            </h1>
            <p class="mt-5 text-base leading-relaxed text-muted sm:text-lg">{{ t('pricing.lede', { n: plans.length }) }}</p>
          </div>

          <PricingToggles v-model:currency="currency" v-model:period="period" class="mt-10" :currencies="currencies" :periods="periods" :period-name="periodName" />

          <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid="pricing-cards">
            <PricingPlanCard
              v-for="p in plans" :key="p.code" :plan="p" :currency="currency" :period="period"
              :catalog="catalog" :periods="takaPeriods" show-features
            />
            <PricingCustomTile :count="plans.length" :largest="largest" />
          </ul>

          <p class="mono mt-8 flex items-center justify-center gap-2 text-center text-[12.5px] text-muted">
            <span class="text-signal" aria-hidden="true">✓</span>{{ t('plans.builtIn') }}
          </p>
        </div>
      </section>

      <section id="compare-plans" aria-labelledby="matrix-title" class="scroll-mt-20 border-t border-line py-20 sm:py-24">
        <div id="matrix" class="scroll-mt-20 mx-auto max-w-6xl px-5 sm:px-8">
          <LandingSectionHeading id="matrix-title" index="01" :eyebrow="t('pricing.matrix.eyebrow')" :title="t('pricing.matrix.title')">
            {{ t('pricing.matrix.lede') }}
          </LandingSectionHeading>
          <PricingMatrix class="mt-10" :plans="plans" :currency="currency" :period="period" :catalog="catalog" :periods="takaPeriods" />
        </div>
      </section>

      <section id="vs-stape" aria-labelledby="vs-title" class="scroll-mt-20 border-t border-line py-20 sm:py-24">
        <div class="mx-auto max-w-6xl px-5 sm:px-8">
          <LandingSectionHeading id="vs-title" index="02" :eyebrow="t('pricing.vs.eyebrow')" :title="t('pricing.vs.title')">
            {{ t('pricing.vs.lede') }}
          </LandingSectionHeading>
          <PricingVsStape class="mt-10" :plans="plans" :bdt-per-usd="bdtPerUsd" :periods="takaPeriods ?? DEFAULT_PERIODS" :usd="!!platform?.billing?.usd" />
        </div>
      </section>

      <section id="custom-plan" aria-labelledby="custom-plan-title" class="scroll-mt-20 border-t border-line py-20 sm:py-24">
        <div class="mx-auto grid max-w-6xl gap-10 px-5 sm:px-8 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
          <div>
            <LandingSectionHeading id="custom-plan-title" index="03" :eyebrow="t('pricing.form.eyebrow')" :title="t('pricing.form.title')">
              {{ t('pricing.custom.body', { requests: shortCount(largest) }) }}
            </LandingSectionHeading>
            <ol class="mt-8 space-y-4 text-sm">
              <li v-for="(s, i) in ['one', 'two', 'three']" :key="s" class="flex gap-3">
                <span class="mono grid h-6 w-6 shrink-0 place-items-center rounded-full bg-signal/15 text-[11px] font-semibold text-signal">{{ i + 1 }}</span>
                <span class="leading-relaxed text-muted">{{ t(`pricing.form.steps.${s}`) }}</span>
              </li>
            </ol>
            <p class="mt-8 text-sm text-muted">
              {{ t('pricing.form.orEmail') }} <a :href="contact" class="text-server underline underline-offset-2">{{ platform?.company?.support_email ?? 'support@trackr.bd' }}</a>
            </p>
          </div>
          <PricingCustomRequestForm />
        </div>
      </section>

      <section id="pricing-faq" aria-labelledby="pricing-faq-title" class="scroll-mt-20 border-t border-line py-20 sm:py-24">
        <div class="mx-auto max-w-3xl px-5 sm:px-8">
          <h2 id="pricing-faq-title" class="font-display text-3xl font-semibold tracking-[-0.02em] text-fg">{{ t('pricing.faq.title') }}</h2>
          <div class="mt-8 space-y-3">
            <details v-for="f in faq" :key="f.q" class="card p-5 text-sm">
              <summary class="cursor-pointer font-medium text-fg">{{ f.q }}</summary>
              <p class="mt-3 leading-relaxed text-muted">{{ f.a }}</p>
            </details>
          </div>
        </div>
      </section>

      <LandingFinalCta />
    </main>
    <LandingSiteFooter />
  </div>
</template>
