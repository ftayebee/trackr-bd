<script setup lang="ts">
defineProps<{
  index: string
  eyebrow: string
  id: string
  title: string
}>()
</script>

<template>
  <div class="max-w-3xl">
    <p class="mono flex items-center gap-3 text-xs uppercase tracking-[0.14em] text-muted">
      <span class="text-signal">{{ index }}</span>
      <span class="h-px w-8 bg-line-2" aria-hidden="true" />
      {{ eyebrow }}
    </p>
    <h2 :id="id" class="mt-4 font-display text-3xl font-semibold leading-tight tracking-[-0.02em] text-fg sm:text-[2.6rem]">
      {{ title }}
    </h2>
    <div v-if="$slots.default" class="mt-4 text-base leading-relaxed text-muted sm:text-lg">
      <slot />
    </div>
  </div>
</template>
