<script setup lang="ts">
const { t } = useI18n()
const IDS = ['ecommerce', 'agencies', 'developers', 'leadgen'] as const
// Bullets marked atLaunch describe something that is not live yet.
const AT_LAUNCH: Partial<Record<(typeof IDS)[number], string[]>> = { ecommerce: ['b2'] }

const tabs = computed(() => IDS.map(id => ({ id, label: t(`personas.panels.${id}.label`) })))
const panels = computed(() => Object.fromEntries(IDS.map(id => [id, {
  body: t(`personas.panels.${id}.body`),
  bullets: (['b1', 'b2', 'b3'] as const).map(b => ({ text: t(`personas.panels.${id}.${b}`), atLaunch: AT_LAUNCH[id]?.includes(b) ?? false })),
}])) as Record<string, { body: string, bullets: { text: string, atLaunch: boolean }[] }>)

const active = ref('ecommerce')
</script>

<template>
  <section id="who" aria-labelledby="who-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="who-title" index="08" :eyebrow="t('personas.eyebrow')" :title="t('personas.title')" />

      <div class="mt-12">
        <LandingTabs v-model="active" :tabs="tabs" :label="t('personas.tabsLabel')">
          <template v-for="tab in tabs" :key="tab.id" #[tab.id]>
            <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,25rem)]">
              <article class="card p-6 sm:p-8">
                <h3 class="font-display text-xl font-semibold text-fg">{{ tab.label }}</h3>
                <p class="mt-2 text-sm leading-relaxed text-muted">{{ panels[tab.id]!.body }}</p>
                <ul class="mt-5 space-y-2 text-sm text-muted">
                  <li v-for="b in panels[tab.id]!.bullets" :key="b.text" class="flex gap-2">
                    <span aria-hidden="true" class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-signal" />
                    <span>
                      {{ b.text }}
                      <span v-if="b.atLaunch" class="mono ml-1 inline-block rounded-full border border-server/40 bg-server/10 px-2 py-0.5 text-[11px] tracking-wide text-server">{{ t('common.atLaunch') }}</span>
                    </span>
                  </li>
                </ul>
              </article>
              <div class="art-defer w-full max-w-lg overflow-hidden rounded-[var(--radius-card)] border border-line bg-ink-2 [--art-h:260px] lg:max-w-none">
                <!-- Static art: never hydrated, so the tabs' hydration does not walk these SVGs. -->
                <LazyLandingArtPersonaStore v-if="tab.id === 'ecommerce'" hydrate-never />
                <LazyLandingArtPersonaAgency v-else-if="tab.id === 'agencies'" hydrate-never />
                <LazyLandingArtPersonaDeveloper v-else-if="tab.id === 'developers'" hydrate-never />
                <LazyLandingArtPersonaLeadgen v-else hydrate-never />
              </div>
            </div>
          </template>
        </LandingTabs>
      </div>
    </div>
  </section>
</template>
