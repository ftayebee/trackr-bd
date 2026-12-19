<script setup lang="ts">
import { DESTINATION_LOGOS, PLATFORM_LOGOS } from '~/data/landing/logos'

const { t } = useI18n()
</script>

<template>
  <section id="proof" aria-labelledby="proof-title" class="scroll-mt-20 border-t border-line py-10 sm:py-12">
    <div class="mx-auto max-w-6xl px-5 sm:px-8">
      <h2 id="proof-title" class="sr-only">{{ t('proof.title') }}</h2>
      <p class="mono text-center text-xs uppercase tracking-[0.14em] text-muted">{{ t('proof.caption') }}</p>
    </div>
    <div class="mt-7 space-y-5 [mask-image:linear-gradient(to_right,transparent,#000_8%,#000_92%,transparent)]">
      <LandingLogoMarquee :logos="DESTINATION_LOGOS" :label="t('proof.destinations')" :duration="50" />
      <LandingLogoMarquee :logos="PLATFORM_LOGOS" :label="t('proof.platforms')" reverse :duration="55" />
    </div>
    <p class="mx-auto mt-6 max-w-6xl px-5 text-center text-[11px] text-faint sm:px-8">{{ t('integrations.trademarks') }}</p>
  </section>
</template>
