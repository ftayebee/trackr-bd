<script setup lang="ts">
// Every page writes its full title, brand included ("Containers · Admin · Trackr"), so the
// site-name suffix @nuxtjs/seo adds by default would double it ("… · Trackr | Trackr").
useHead({ titleTemplate: '%s' })
</script>

<template>
  <NuxtLayout>
    <NuxtPage />
  </NuxtLayout>
  <UiToasts />
</template>
