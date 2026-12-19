<script setup lang="ts">
const { t } = useI18n()
const steps = computed(() => (['create', 'cname', 'check'] as const).map(id => t(`migrate.steps.${id}`)))
</script>

<template>
  <section id="migrate" aria-labelledby="migrate-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="migrate-title" index="11" :eyebrow="t('migrate.eyebrow')" :title="t('migrate.title')" />
      <ol class="mt-14 grid gap-4 md:grid-cols-3">
        <li v-for="(step, i) in steps" :key="step" class="card p-6 sm:p-8">
          <p class="mono text-xs text-muted">{{ t('common.step', { n: i + 1 }) }}</p>
          <p class="mt-2 font-display text-lg font-semibold leading-snug text-fg">{{ step }}</p>
        </li>
      </ol>
      <LandingArtMigrationDiagram class="art-defer mt-4 [--art-h:200px]" />
    </div>
  </section>
</template>
