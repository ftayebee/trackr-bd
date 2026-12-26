<script setup lang="ts">
import { ChevronRight } from 'lucide-vue-next'
import { DOC_STEPS } from '~/data/docs/steps'
import { formatDocDate } from '~/utils/docs-nav'
import { gtmSnippet } from '~/utils/gtm-snippet'

definePageMeta({ layout: 'marketing' })
const { t, locale } = useI18n()
const localePath = useLocalePath()
const route = useRoute()
const step = DOC_STEPS.find(s => s.slug === route.params.slug)
if (!step) throw createError({ statusCode: 404, statusMessage: 'Page not found', fatal: true })

const n = DOC_STEPS.indexOf(step) + 1
const title = t(`docs.steps.${step.key}.title`)
useDocsHead(`/docs/${step.slug}`, `${title} · ${t('docs.title')} · Trackr BD`, t(`docs.steps.${step.key}.summary`))
// The install page shows the snippet with sample values (the app fills in the real ones).
const example = step.key === 'install' ? gtmSnippet('https://data.yoursite.com', 'GTM-XXXXXXX') : null
</script>

<template>
  <DocsLayout :current="step!.key">
    <header class="border-b border-line pb-6">
      <nav :aria-label="t('docs.breadcrumb')">
        <ol class="flex flex-wrap items-center gap-x-1.5 gap-y-1 text-sm text-muted">
          <li><NuxtLink :to="localePath('/docs')" class="transition-colors hover:text-signal motion-reduce:transition-none">{{ t('docs.home') }}</NuxtLink></li>
          <li class="flex items-center gap-1.5"><ChevronRight :size="14" class="shrink-0" aria-hidden="true" />{{ t(`docs.groups.${step!.group}`) }}</li>
          <li class="flex items-center gap-1.5 text-fg" aria-current="page"><ChevronRight :size="14" class="shrink-0 text-muted" aria-hidden="true" />{{ title }}</li>
        </ol>
      </nav>
      <p class="mt-6 text-sm font-medium text-signal">{{ t('docs.stepOf', { n, total: DOC_STEPS.length }) }}</p>
      <h1 class="mt-2 font-display text-3xl font-semibold tracking-tight sm:text-4xl">{{ title }}</h1>
      <p class="mt-3 text-lg text-muted">{{ t(`docs.steps.${step!.key}.summary`) }}</p>
      <p class="mt-4 text-sm text-muted"><time :datetime="step!.updated">{{ t('docs.updated', { date: formatDocDate(step!.updated, locale) }) }}</time></p>
    </header>
    <DocsBody :body="t(`docs.steps.${step!.key}.body`)" class="mt-6" />
    <div v-if="example" class="mt-6 space-y-4">
      <DocsCode :code="example.head" label="<head>" />
      <DocsCode :code="example.body" label="<body>" />
    </div>
  </DocsLayout>
</template>
