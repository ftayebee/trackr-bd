<script setup lang="ts">
import { BellRing, Globe, ReceiptText, ScrollText, SearchCheck, ShieldCheck } from 'lucide-vue-next'
import { siWordpress } from 'simple-icons'

// Never hydrated (see pages/index.vue): plain anchors only, no state.
const { t } = useI18n()
const localePath = useLocalePath()

const pluginPoints = ['connect', 'subdomain', 'dataLayer', 'webhooks', 'cod', 'bangladesh'] as const

// Only what Trackr does today: each of these is built and live.
const features = [
  { key: 'https', icon: Globe },
  { key: 'dns', icon: SearchCheck },
  { key: 'logs', icon: ScrollText },
  { key: 'alerts', icon: BellRing },
  { key: 'team', icon: ShieldCheck },
  { key: 'billing', icon: ReceiptText },
] as const
</script>

<template>
  <section id="wordpress" aria-labelledby="wordpress-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="wordpress-title" index="04" :eyebrow="t('wordpress.eyebrow')" :title="t('wordpress.title')" />

      <div class="mt-12 grid grid-cols-[minmax(0,1fr)] items-center gap-10 lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:gap-14">
        <div>
          <div class="flex items-center gap-3 text-fg">
            <span class="grid h-11 w-11 place-items-center rounded-xl border border-line bg-surface">
              <svg viewBox="0 0 24 24" width="24" height="24" fill="currentColor" aria-hidden="true"><path :d="siWordpress.path" /></svg>
            </span>
            <p class="text-sm leading-snug">
              <span class="block font-display text-base font-semibold">{{ t('wordpress.pluginName') }}</span>
              <span class="text-muted">{{ t('wordpress.pluginMeta') }}</span>
            </p>
          </div>

          <p class="mt-6 text-base leading-relaxed text-muted sm:text-lg">{{ t('wordpress.lede') }}</p>

          <ul class="mt-6 space-y-3" data-testid="wordpress-points">
            <li v-for="p in pluginPoints" :key="p" class="flex gap-3 text-sm leading-relaxed">
              <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="mt-0.5 shrink-0 text-signal"><path d="m4.5 10.5 3.5 3.5 7.5-8" /></svg>
              <span><span class="font-medium text-fg">{{ t(`wordpress.points.${p}.title`) }}</span> <span class="text-muted">{{ t(`wordpress.points.${p}.body`) }}</span></span>
            </li>
          </ul>

          <div class="mt-8 flex flex-wrap gap-3">
            <a href="/downloads/trackr-bd.zip" download class="btn-primary" data-testid="wordpress-download">{{ t('wordpress.download') }}</a>
            <a href="/downloads/trackr-webhook-client.tpl" download class="btn-ghost" data-testid="template-download">{{ t('wordpress.template') }}</a>
            <a :href="localePath('/docs/install-on-your-site')" class="btn-ghost">{{ t('wordpress.guide') }} →</a>
          </div>
          <p class="mt-3 text-sm text-muted">{{ t('wordpress.templateNote') }}</p>
        </div>

        <div>
          <LandingBrowserFrame url="shop.example.com/wp-admin/options-general.php?page=trackr-bd">
            <NuxtPicture
              src="/screens/wp-plugin.png"
              format="avif,webp"
              width="1280"
              height="902"
              sizes="sm:100vw lg:640px"
              loading="lazy"
              :alt="t('wordpress.screenshotAlt')"
              class="block"
              :img-attrs="{ class: 'block h-auto w-full' }"
            />
          </LandingBrowserFrame>
          <p class="mono mt-3 text-xs text-muted">{{ t('wordpress.caption') }} <span>· {{ t('common.exampleData') }}</span></p>
        </div>
      </div>

      <div class="mt-20 sm:mt-24">
        <h3 class="font-display text-2xl font-semibold tracking-[-0.01em] text-fg sm:text-[1.75rem]">{{ t('wordpress.featuresTitle') }}</h3>
        <p class="mt-3 max-w-2xl text-muted">{{ t('wordpress.featuresLede') }}</p>
        <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid="feature-grid">
          <li v-for="f in features" :key="f.key" class="card p-6">
            <span class="grid h-10 w-10 place-items-center rounded-lg bg-signal/10 text-signal">
              <component :is="f.icon" :size="20" aria-hidden="true" />
            </span>
            <h4 class="mt-4 font-display text-base font-semibold text-fg">{{ t(`wordpress.features.${f.key}.title`) }}</h4>
            <p class="mt-2 text-sm leading-relaxed text-muted">{{ t(`wordpress.features.${f.key}.body`) }}</p>
          </li>
        </ul>
      </div>
    </div>
  </section>
</template>
