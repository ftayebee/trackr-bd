<script setup lang="ts">
// A plain link to this page in the other language: no client state, so it also works where nothing hydrates.
const { t, locale } = useI18n()
const switchLocalePath = useSwitchLocalePath()
const other = computed(() => (locale.value === 'bn' ? 'en' : 'bn'))
const href = computed(() => switchLocalePath(other.value) || (other.value === 'bn' ? '/bn' : '/'))
</script>

<template>
  <a
    :href="href"
    :hreflang="other"
    :lang="other"
    :aria-label="t('lang.switchAria')"
    data-testid="lang-switch"
  >{{ t('lang.switchLabel') }}</a>
</template>
