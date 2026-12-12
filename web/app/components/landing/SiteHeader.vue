<script setup lang="ts">
const { t, locale } = useI18n()
// Phones: "Sign in" (also in the footer and the final CTA) gives way first, earlier in the longer Bangla header.
const signInFrom = computed(() => (locale.value === 'bn' ? 'min-[400px]:inline-flex' : 'min-[360px]:inline-flex'))
const localePath = useLocalePath()
const links = computed(() => [
  { href: '#journey', label: t('header.nav.journey') },
  { href: '#tour', label: t('header.nav.tour') },
  { href: '#compare', label: t('header.nav.compare') },
  { href: '#plans', label: t('header.nav.plans') },
])
</script>

<template>
  <header class="sticky top-0 z-40 border-b border-line/70 bg-ink/75 backdrop-blur-md supports-[backdrop-filter]:bg-ink/60">
    <div class="mx-auto flex h-16 max-w-6xl items-center gap-3 px-5 sm:gap-6 sm:px-8">
      <NuxtLink :to="localePath('/')" class="shrink-0" :aria-label="t('header.home')">
        <LandingLogo />
      </NuxtLink>

      <nav :aria-label="t('header.sections')" class="hidden md:block">
        <ul class="flex items-center gap-1">
          <li v-for="l in links" :key="l.href">
            <a :href="l.href" class="rounded-md px-3 py-2 text-sm text-muted transition hover:text-fg">{{ l.label }}</a>
          </li>
        </ul>
      </nav>

      <div class="ml-auto flex items-center gap-1 sm:gap-2">
        <LandingLangSwitch class="btn px-2 text-muted hover:text-fg sm:px-3" />
        <NuxtLink to="/login" class="btn hidden px-3 text-muted hover:text-fg" :class="signInFrom">{{ t('common.signIn') }}</NuxtLink>
        <NuxtLink to="/register" class="btn-primary px-3.5 py-2">{{ t('common.startFree') }}</NuxtLink>
      </div>
    </div>
  </header>
</template>
