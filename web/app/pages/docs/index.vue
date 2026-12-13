<script setup lang="ts">
import { DOC_STEPS } from '~/data/docs/steps'

definePageMeta({ layout: 'marketing' })
const { t } = useI18n()
const localePath = useLocalePath()
useDocsHead('/docs', `${t('docs.title')} · Trackr BD`, t('docs.description'))
</script>

<template>
  <DocsLayout>
    <h1 class="font-display text-3xl font-semibold tracking-tight sm:text-4xl">{{ t('docs.title') }}</h1>
    <p class="mt-4 text-lg leading-relaxed text-muted">{{ t('docs.intro') }}</p>
    <ol class="mt-10 space-y-3">
      <li v-for="(s, i) in DOC_STEPS" :key="s.key">
        <NuxtLink :to="localePath(`/docs/${s.slug}`)" class="card flex gap-4 p-5 transition hover:border-signal/50">
          <span class="grid size-8 shrink-0 place-items-center rounded-full bg-accent text-sm font-bold text-on-accent">{{ i + 1 }}</span>
          <span class="min-w-0">
            <span class="block font-medium text-fg">{{ t(`docs.steps.${s.key}.title`) }}</span>
            <span class="mt-1 block text-sm text-muted">{{ t(`docs.steps.${s.key}.summary`) }}</span>
          </span>
        </NuxtLink>
      </li>
    </ol>
  </DocsLayout>
</template>
