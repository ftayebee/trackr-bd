<script setup lang="ts">
import { compareCellText, compareTable } from '~/data/landing/compare'
import { PLANS } from '~/data/landing/plans'

const { t } = useI18n()
const localePath = useLocalePath()
// Trackr's column from the built-in plans in the built page, then from the price list once it loads. This section
// hydrates late (when scrolled to), when the list may have loaded already: it hydrates with the built page's figures
// and switches once mounted, so the HTML it hydrates always matches.
const { plans, load } = usePlanCatalog()
const mounted = ref(false)
const COMPARE = computed(() => compareTable(mounted.value ? plans.value : PLANS))
onMounted(() => {
  mounted.value = true
  load()
})
</script>

<template>
  <section id="compare" aria-labelledby="compare-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="compare-title" index="10" :eyebrow="t('compare.eyebrow')" :title="t('compare.title')" />

      <div class="mt-14 relative overflow-x-auto rounded-2xl border border-line" role="region" aria-labelledby="compare-title" tabindex="0">
        <table class="w-full min-w-[760px] border-collapse text-left text-sm">
          <caption class="px-5 py-4 text-left text-[13px] text-muted">
            {{ t('compare.caption', { date: COMPARE.checkedOn }) }}
          </caption>
          <thead>
            <tr class="border-t border-line">
              <th scope="col" class="sticky left-0 z-10 bg-ink px-5 py-3 font-medium text-muted">
                <span class="sr-only">{{ t('compare.feature') }}</span>
              </th>
              <th v-for="col in COMPARE.columns" :key="col" scope="col" class="px-5 py-3 font-display font-semibold text-fg">
                {{ col }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in COMPARE.rows" :key="row.id" class="border-t border-line align-top">
              <th scope="row" class="sticky left-0 z-10 w-44 bg-ink px-5 py-4 font-medium text-fg">{{ t(`compare.rows.${row.id}`) }}</th>
              <td v-for="(cell, i) in row.cells" :key="i" class="px-5 py-4 leading-relaxed" :class="i === 0 ? 'text-fg' : 'text-muted'">
                {{ compareCellText(t, cell) }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p class="mt-6 text-sm text-muted">
        {{ t('compare.sources') }}
        <template v-for="(s, i) in COMPARE.sources" :key="s.id">
          <a :href="s.url" target="_blank" rel="noopener noreferrer" class="text-server underline underline-offset-2 hover:decoration-2">{{ t(`compare.sourceNames.${s.key}`, { name: s.name }) }}<span class="sr-only"> {{ t('common.opensInNewTab') }}</span></a><span v-if="i < COMPARE.sources.length - 1">, </span>
        </template>.
      </p>
      <p class="mt-4">
        <a :href="`${localePath('/pricing')}#vs-stape`" class="text-sm font-medium text-server underline underline-offset-4 hover:decoration-2" data-testid="vs-stape-link">{{ t('compare.fullStape') }} →</a>
      </p>
    </div>
  </section>
</template>
