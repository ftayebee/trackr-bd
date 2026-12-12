<script setup lang="ts">
// The landing page is always light, so the logo is always the navy-wordmark version.
withDefaults(defineProps<{ height?: number, eager?: boolean }>(), { height: 34, eager: false })
</script>

<template>
  <AppBrandLogo tone="navy" :height="height" :eager="eager" />
</template>
