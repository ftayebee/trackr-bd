<script setup lang="ts">
import { ArrowRight } from 'lucide-vue-next'
import { DOC_STEPS, docsPath } from '~/data/docs/steps'
import { groupSteps } from '~/utils/docs-nav'

definePageMeta({ layout: 'marketing' })
const { t } = useI18n()
const localePath = useLocalePath()
const groups = groupSteps(DOC_STEPS)
useDocsHead('/docs', `${t('docs.title')} · Trackr BD`, t('docs.description'))
</script>

<template>
  <DocsLayout>
    <h1 class="font-display text-3xl font-semibold tracking-tight sm:text-4xl">{{ t('docs.title') }}</h1>
    <p class="mt-4 max-w-[38rem] text-lg leading-relaxed text-muted">{{ t('docs.intro') }}</p>
    <NuxtLink :to="localePath(docsPath(DOC_STEPS[0].key))" class="btn-primary mt-6" data-testid="docs-start">
      {{ t('docs.start') }}<ArrowRight :size="16" aria-hidden="true" />
    </NuxtLink>

    <section v-for="g in groups" :key="g.group" class="mt-12" :aria-labelledby="`docs-group-${g.group}`">
      <h2 :id="`docs-group-${g.group}`" class="font-display text-xl font-semibold">{{ t(`docs.groups.${g.group}`) }}</h2>
      <ul class="mt-4 grid gap-4 sm:grid-cols-2">
        <li v-for="s in g.steps" :key="s.key">
          <NuxtLink :to="localePath(`/docs/${s.slug}`)" class="card flex h-full gap-4 p-5 transition hover:border-signal/50 hover:shadow-[var(--shadow-soft)] motion-reduce:transition-none">
            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-sm font-bold text-on-accent">{{ DOC_STEPS.indexOf(s) + 1 }}</span>
            <span class="min-w-0">
              <span class="block font-medium text-fg">{{ t(`docs.steps.${s.key}.title`) }}</span>
              <span class="mt-1 block text-sm text-muted">{{ t(`docs.steps.${s.key}.summary`) }}</span>
            </span>
          </NuxtLink>
        </li>
      </ul>
    </section>
  </DocsLayout>
</template>
