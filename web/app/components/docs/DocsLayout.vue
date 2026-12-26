<script setup lang="ts">
import { DOC_STEPS } from '~/data/docs/steps'
import { headingsOf } from '~/utils/docs-nav'

/** The docs frame: site header, the docs menu, the page, "On this page", previous/next, site footer. */
const props = defineProps<{ current?: string }>()
const { t } = useI18n()
const localePath = useLocalePath()
const index = computed(() => DOC_STEPS.findIndex(s => s.key === props.current))
const prev = computed(() => index.value > 0 ? DOC_STEPS[index.value - 1] : null)
const next = computed(() => index.value >= 0 && index.value < DOC_STEPS.length - 1 ? DOC_STEPS[index.value + 1] : null)
const headings = computed(() => props.current ? headingsOf(t(`docs.steps.${props.current}.body`)) : [])
</script>

<template>
  <div class="min-h-dvh bg-ink text-fg">
    <LandingSiteHeader />
    <!-- A step keeps the right column even when it has too few sections to list, so the text does not move between steps. -->
    <div
      class="mx-auto grid max-w-[84rem] grid-cols-[minmax(0,1fr)] gap-x-12 gap-y-8 px-5 py-6 sm:px-8 lg:grid-cols-[260px_minmax(0,1fr)] lg:py-12"
      :class="current && 'xl:grid-cols-[260px_minmax(0,1fr)_220px]'"
    >
      <!-- The padding leaves room for focus outlines, which the menu's own scroll would cut off. -->
      <div class="lg:sticky lg:top-20 lg:-m-1 lg:max-h-[calc(100dvh-6rem)] lg:self-start lg:overflow-y-auto lg:overscroll-contain lg:p-1">
        <DocsSidebar :current="current" />
      </div>

      <main id="main" class="w-full min-w-0" :class="current ? 'mx-auto max-w-[38rem]' : 'max-w-4xl'">
        <slot />

        <div v-if="current" class="mt-14 grid gap-3 border-t border-line pt-6 sm:grid-cols-2">
          <NuxtLink v-if="prev" :to="localePath(`/docs/${prev.slug}`)" class="card block p-4 transition hover:border-signal/50">
            <span class="text-xs text-muted">← {{ t('docs.prev') }}</span>
            <span class="mt-1 block text-sm font-medium">{{ t(`docs.steps.${prev.key}.title`) }}</span>
          </NuxtLink>
          <span v-else class="max-sm:hidden" />
          <NuxtLink v-if="next" :to="localePath(`/docs/${next.slug}`)" class="card block p-4 text-right transition hover:border-signal/50">
            <span class="text-xs text-muted">{{ t('docs.next') }} →</span>
            <span class="mt-1 block text-sm font-medium">{{ t(`docs.steps.${next.key}.title`) }}</span>
          </NuxtLink>
        </div>
        <p class="mt-10 text-sm text-muted">{{ t('docs.help') }}</p>
      </main>

      <DocsToc v-if="headings.length > 1" :headings="headings" class="sticky top-20 hidden max-h-[calc(100dvh-6rem)] self-start overflow-y-auto p-1 xl:block" />
    </div>
    <LandingSiteFooter />
  </div>
</template>
