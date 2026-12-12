<script setup lang="ts">
if (!import.meta.dev && !useRuntimeConfig().public.testFixtures) throw createError({ statusCode: 404, fatal: true })

const tabs = [
  { id: 'one', label: 'Tab one' },
  { id: 'two', label: 'Tab two' },
  { id: 'three', label: 'Tab three' },
]
const active = ref('one')
</script>

<template>
  <main class="mx-auto max-w-2xl p-8">
    <LandingTabs v-model="active" :tabs="tabs" label="Fixture tabs">
      <template #one>Panel one</template>
      <template #two>Panel two</template>
      <template #three>Panel three</template>
    </LandingTabs>
  </main>
</template>
