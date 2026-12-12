<script setup lang="ts">
const steps = [
  'Create a container and paste the same GTM server config',
  'Point your existing tracking subdomain\'s CNAME to Trackr',
  'Check in GTM Preview. Your tracking URL doesn\'t change.',
]
</script>

<template>
  <section id="migrate" aria-labelledby="migrate-title" class="scroll-mt-20 border-t border-line py-20 sm:py-28">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <LandingSectionHeading id="migrate-title" index="10" eyebrow="Migrate" title="Already on Stape, TAGGRS or PixelFly?" />
      <ol class="mt-14 grid gap-4 md:grid-cols-3">
        <li v-for="(step, i) in steps" :key="step" class="card p-6 sm:p-8">
          <p class="mono text-xs text-muted">step {{ i + 1 }}</p>
          <p class="mt-2 font-display text-lg font-semibold leading-snug text-fg">{{ step }}</p>
        </li>
      </ol>
      <LandingArtMigrationDiagram class="art-defer mt-4 [--art-h:200px]" />
    </div>
  </section>
</template>
