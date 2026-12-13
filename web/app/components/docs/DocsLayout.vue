<script setup lang="ts">
import { DOC_STEPS } from '~/data/docs/steps'

/** The docs frame: site header, a step menu, the page, previous/next, site footer. */
const props = defineProps<{ current?: string }>()
const { t } = useI18n()
const localePath = useLocalePath()
const index = computed(() => DOC_STEPS.findIndex(s => s.key === props.current))
const prev = computed(() => index.value > 0 ? DOC_STEPS[index.value - 1] : null)
const next = computed(() => index.value >= 0 && index.value < DOC_STEPS.length - 1 ? DOC_STEPS[index.value + 1] : null)
</script>

<template>
  <div class="min-h-dvh bg-ink text-fg">
    <LandingSiteHeader />
    <div class="mx-auto grid max-w-6xl gap-10 px-5 py-10 sm:px-8 lg:grid-cols-[240px_minmax(0,1fr)] lg:py-14">
      <nav :aria-label="t('docs.menu')" class="lg:sticky lg:top-24 lg:self-start">
        <NuxtLink :to="localePath('/docs')" class="font-display text-sm font-semibold text-fg hover:text-signal">{{ t('docs.title') }}</NuxtLink>
        <ol class="mt-3 space-y-0.5 border-l border-line">
          <li v-for="(s, i) in DOC_STEPS" :key="s.key">
            <NuxtLink
              :to="localePath(`/docs/${s.slug}`)"
              class="-ml-px flex gap-2 border-l-2 py-1.5 pl-3 pr-2 text-sm transition-colors"
              :class="s.key === current ? 'border-signal font-medium text-fg' : 'border-transparent text-muted hover:border-line-2 hover:text-fg'"
              :aria-current="s.key === current ? 'page' : undefined"
            >
              <span class="w-4 shrink-0 tabular-nums text-faint">{{ i + 1 }}</span>
              <span>{{ t(`docs.steps.${s.key}.title`) }}</span>
            </NuxtLink>
          </li>
        </ol>
      </nav>

      <main id="main" class="min-w-0 max-w-3xl">
        <slot />

        <div v-if="current" class="mt-14 grid gap-3 border-t border-line pt-6 sm:grid-cols-2">
          <NuxtLink v-if="prev" :to="localePath(`/docs/${prev.slug}`)" class="card block p-4 transition hover:border-signal/50">
            <span class="text-xs text-faint">← {{ t('docs.prev') }}</span>
            <span class="mt-1 block text-sm font-medium">{{ t(`docs.steps.${prev.key}.title`) }}</span>
          </NuxtLink>
          <span v-else />
          <NuxtLink v-if="next" :to="localePath(`/docs/${next.slug}`)" class="card block p-4 text-right transition hover:border-signal/50">
            <span class="text-xs text-faint">{{ t('docs.next') }} →</span>
            <span class="mt-1 block text-sm font-medium">{{ t(`docs.steps.${next.key}.title`) }}</span>
          </NuxtLink>
        </div>
        <p class="mt-10 text-sm text-faint">{{ t('docs.help') }}</p>
      </main>
    </div>
    <LandingSiteFooter />
  </div>
</template>
