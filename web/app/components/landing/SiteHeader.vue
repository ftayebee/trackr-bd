<script setup lang="ts">
const links = [
  { href: '#journey', label: 'How a hit travels' },
  { href: '#tour', label: 'Product' },
  { href: '#compare', label: 'Compare' },
  { href: '#plans', label: 'Plans' },
]
</script>

<template>
  <header class="sticky top-0 z-40 border-b border-line/70 bg-ink/75 backdrop-blur-md supports-[backdrop-filter]:bg-ink/60">
    <div class="mx-auto flex h-16 max-w-6xl items-center gap-6 px-5 sm:px-8">
      <NuxtLink to="/" class="shrink-0" aria-label="Trackr home">
        <LandingLogo />
      </NuxtLink>

      <nav aria-label="Sections" class="hidden md:block">
        <ul class="flex items-center gap-1">
          <li v-for="l in links" :key="l.href">
            <a :href="l.href" class="rounded-md px-3 py-2 text-sm text-muted transition hover:text-fg">{{ l.label }}</a>
          </li>
        </ul>
      </nav>

      <div class="ml-auto flex items-center gap-2">
        <NuxtLink to="/login" class="btn px-3 text-muted hover:text-fg">Sign in</NuxtLink>
        <NuxtLink to="/register" class="btn-primary px-3.5 py-2">Start free</NuxtLink>
      </div>
    </div>
  </header>
</template>
