<script setup lang="ts">
/**
 * The frame of a legal page (/privacy, /terms): site header and footer, title, effective date, and the body text
 * set for reading. English only, like every page but the landing page, /pricing and /docs.
 */
const props = defineProps<{ title: string, description: string, path: string, updated: string }>()

const site = useSiteConfig()
const url = `${site.url.replace(/\/$/, '')}${props.path}`
useHead({
  titleTemplate: '%s',
  link: [{ key: 'canonical', rel: 'canonical', href: url }],
})
useSeoMeta({
  title: `${props.title} · Trackr BD`,
  description: props.description,
  ogTitle: `${props.title} · Trackr BD`,
  ogDescription: props.description,
  ogType: 'website',
  ogUrl: url,
})
</script>

<template>
  <div class="min-h-dvh bg-ink text-fg">
    <a href="#main" class="sr-only z-50 rounded-lg bg-accent px-4 py-2 text-sm font-medium text-on-accent focus:not-sr-only focus:fixed focus:left-4 focus:top-4">
      Skip to content
    </a>
    <LandingSiteHeader />
    <main id="main" class="mx-auto max-w-3xl px-5 pb-20 pt-14 sm:px-8 sm:pt-20">
      <p class="mono text-xs uppercase tracking-[0.14em] text-signal">Legal</p>
      <h1 class="mt-4 font-display text-4xl font-semibold leading-tight tracking-[-0.02em] sm:text-5xl">{{ title }}</h1>
      <p class="mt-4 text-sm text-muted">Effective {{ updated }}</p>
      <div class="legal mt-10">
        <slot />
      </div>
    </main>
    <LandingSiteFooter />
  </div>
</template>

<style scoped>
.legal { color: var(--color-muted); font-size: 1rem; line-height: 1.75; }
.legal :slotted(h2) { margin-top: 2.5rem; color: var(--color-fg); font-size: 1.25rem; font-weight: 600; line-height: 1.4; }
.legal :slotted(h3) { margin-top: 1.5rem; color: var(--color-fg); font-size: 1rem; font-weight: 600; }
.legal :slotted(p) { margin-top: 1rem; }
.legal :slotted(ul) { margin-top: 1rem; padding-left: 1.25rem; list-style: disc; }
.legal :slotted(li) { margin-top: .5rem; }
.legal :slotted(strong) { color: var(--color-fg); font-weight: 600; }
.legal :slotted(a) { color: var(--color-fg); text-decoration: underline; text-underline-offset: 3px; text-decoration-color: var(--color-signal); }
</style>
