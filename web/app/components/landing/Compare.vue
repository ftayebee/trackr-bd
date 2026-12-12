<script setup lang="ts">
import { COMPARE } from '~/data/landing/compare'
</script>

<template>
  <section id="compare" aria-labelledby="compare-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="compare-title" index="09" eyebrow="Compare" title="How Trackr compares" />

      <div class="mt-14 overflow-x-auto rounded-2xl border border-line" role="region" aria-labelledby="compare-title" tabindex="0">
        <table class="w-full min-w-[760px] border-collapse text-left text-sm">
          <caption class="px-5 py-4 text-left text-[13px] text-muted">
            Checked on {{ COMPARE.checkedOn }}. Prices and limits change; follow the links to check.
          </caption>
          <thead>
            <tr class="border-t border-line">
              <th scope="col" class="sticky left-0 z-10 bg-ink px-5 py-3 font-medium text-muted">
                <span class="sr-only">Feature</span>
              </th>
              <th v-for="col in COMPARE.columns" :key="col" scope="col" class="px-5 py-3 font-display font-semibold text-fg">
                {{ col }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="row in COMPARE.rows" :key="row.label" class="border-t border-line align-top">
              <th scope="row" class="sticky left-0 z-10 w-44 bg-ink px-5 py-4 font-medium text-fg">{{ row.label }}</th>
              <td v-for="(cell, i) in row.cells" :key="i" class="px-5 py-4 leading-relaxed" :class="i === 0 ? 'text-fg' : 'text-muted'">
                {{ cell }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p class="mt-6 text-sm text-muted">
        Sources:
        <template v-for="(s, i) in COMPARE.sources" :key="s.name">
          <a :href="s.url" target="_blank" rel="noopener noreferrer" class="text-server underline underline-offset-2 hover:decoration-2">{{ s.name }}<span class="sr-only"> (opens in a new tab)</span></a><span v-if="i < COMPARE.sources.length - 1">, </span>
        </template>.
      </p>
    </div>
  </section>
</template>
