<script setup lang="ts">
const { t } = useI18n()
const tabs = computed(() => (['overview', 'containers', 'domains', 'team', 'activity', 'logs'] as const).map(id => ({ id, label: t(`tour.tabs.${id}`) })))

// The screenshots are of the English-only dashboard; their alt text and captions are per language.
const shots = computed(() => [
  { id: 'overview', url: 'trackr.bd/app', image: 'dashboard', height: 1000 },
  { id: 'containers', url: 'trackr.bd/app/containers/…' },
  { id: 'domains', url: 'trackr.bd/app/containers/…' },
  { id: 'team', url: 'trackr.bd/app/team' },
  { id: 'activity', url: 'trackr.bd/app/activity' },
].map(s => ({ ...s, alt: t(`tour.shots.${s.id}.alt`), caption: t(`tour.shots.${s.id}.caption`) })))

const active = ref('overview')
</script>

<template>
  <section id="tour" aria-labelledby="tour-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="tour-title" index="07" :eyebrow="t('tour.eyebrow')" :title="t('tour.title')" />

      <div class="mt-12">
        <LandingTabs v-model="active" :tabs="tabs" :label="t('tour.tabsLabel')">
          <template v-for="s in shots" :key="s.id" #[s.id]>
            <LandingBrowserFrame :url="s.url">
              <NuxtPicture
                :src="`/screens/${s.image ?? s.id}.png`"
                format="avif,webp"
                width="1440"
                :height="s.height ?? 900"
                sizes="sm:100vw lg:1100px"
                loading="lazy"
                :alt="s.alt"
                class="block"
                :img-attrs="{ class: 'block h-auto w-full' }"
              />
            </LandingBrowserFrame>
            <p class="mono mt-3 text-xs text-muted">{{ s.caption }} <span class="text-muted">· {{ t('common.exampleData') }}</span></p>
          </template>
          <template #logs>
            <article class="card max-w-2xl p-6 sm:p-8">
              <h3 class="font-display text-xl font-semibold text-fg">{{ t('tour.logs.title') }}</h3>
              <p class="mt-2 text-sm leading-relaxed text-muted">{{ t('tour.logs.body') }}</p>
            </article>
          </template>
        </LandingTabs>
      </div>
    </div>
  </section>
</template>
