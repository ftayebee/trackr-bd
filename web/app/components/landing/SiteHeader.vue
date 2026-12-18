<script setup lang="ts">
const { t, locale } = useI18n()
// Phones: "Sign in" (also in the footer and the final CTA) gives way first, earlier in the longer Bangla header.
// It also steps aside between lg and xl, where the centred section nav needs the room.
const signInFrom = computed(() => (locale.value === 'bn' ? 'min-[400px]:inline-flex' : 'min-[360px]:inline-flex'))
const localePath = useLocalePath()
const route = useRoute()
// On the landing page the section links scroll; elsewhere (the docs) they go back to that section of the home page.
const onHome = computed(() => route.path === localePath('/'))
const sectionHref = (id: string) => (onHome.value ? `#${id}` : `${localePath('/')}#${id}`)
const links = computed(() => [
  { id: 'journey', label: t('header.nav.journey') },
  { id: 'tour', label: t('header.nav.tour') },
  { id: 'compare', label: t('header.nav.compare') },
  { id: 'plans', label: t('header.nav.plans') },
])

/** Header background: transparent at the very top, frosted once the page moves under it. */
const scrolled = ref(false)

/**
 * Scroll-spy. A section is current while it crosses a thin band about 38% down the viewport; between the
 * linked sections (How it works, DNS, …) nothing is current and the indicator fades out. The indicator is a
 * single pill that slides and resizes to the current link.
 */
const active = ref<string | null>(null)
const linkEls: (HTMLElement | null)[] = []
const indicator = reactive({ x: 0, w: 0, visible: false, slide: false })

function measure() {
  const i = links.value.findIndex(l => l.id === active.value)
  const el = i >= 0 ? linkEls[i] : null
  if (!el) {
    indicator.visible = false
    indicator.slide = false
    return
  }
  // Slide only between links; when the pill first appears it fades in where it belongs.
  indicator.slide = indicator.visible
  // Sub-pixel geometry relative to the <ul> (offsetLeft/offsetWidth round to whole pixels).
  const list = el.closest('ul')!.getBoundingClientRect()
  const box = el.getBoundingClientRect()
  indicator.x = box.left - list.left
  indicator.w = box.width
  indicator.visible = true
}
// After the DOM update, so the link's current styles are what gets measured.
watch(active, measure, { flush: 'post' })

let cleanup: (() => void) | undefined
onMounted(() => {
  const onScroll = () => { scrolled.value = window.scrollY > 4 }
  onScroll()
  window.addEventListener('scroll', onScroll, { passive: true })

  const crossing = new Set<string>()
  const io = new IntersectionObserver((entries) => {
    for (const e of entries) {
      if (e.isIntersecting) crossing.add(e.target.id)
      else crossing.delete(e.target.id)
    }
    active.value = links.value.map(l => l.id).filter(id => crossing.has(id)).pop() ?? null
  }, { rootMargin: '-38% 0px -60% 0px' })
  for (const l of links.value) {
    const el = document.getElementById(l.id)
    if (el) io.observe(el)
  }

  // Link widths change when the web fonts arrive and when the window resizes.
  const remeasure = () => { if (indicator.visible) { indicator.slide = false; measure() } }
  window.addEventListener('resize', remeasure, { passive: true })
  document.fonts?.ready.then(remeasure).catch(() => {})

  cleanup = () => {
    window.removeEventListener('scroll', onScroll)
    window.removeEventListener('resize', remeasure)
    io.disconnect()
  }
})
onBeforeUnmount(() => cleanup?.())
</script>

<template>
  <header
    class="sticky top-0 z-40 border-b transition-[background-color,border-color,box-shadow] duration-300 motion-reduce:transition-none"
    :class="scrolled
      ? 'border-line/80 bg-ink-2/80 shadow-[0_1px_2px_rgb(11_21_48/0.04),0_8px_24px_-16px_rgb(11_21_48/0.25)] backdrop-blur-md supports-[backdrop-filter]:bg-ink-2/70'
      : 'border-transparent bg-ink'"
    :data-scrolled="scrolled ? 'true' : 'false'"
  >
    <!-- Three columns from lg: logo | section nav | actions. The outer columns share the free space equally,
         so the nav sits on the page's centre line, not just between its neighbours. -->
    <div class="mx-auto grid h-16 max-w-6xl grid-cols-[minmax(0,1fr)_auto] items-center gap-2 px-5 sm:gap-6 sm:px-8 lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
      <NuxtLink :to="localePath('/')" class="flex items-center justify-self-start rounded-md" :aria-label="t('header.home')">
        <!-- Narrow phones: the mark alone; the full logo from 480px. -->
        <AppBrandLogo part="icon" :height="34" eager class="min-[480px]:hidden" alt="Trackr BD" />
        <LandingLogo eager :height="28" class="hidden min-[480px]:block sm:hidden" />
        <LandingLogo eager :height="34" class="hidden sm:block" />
      </NuxtLink>

      <nav :aria-label="t('header.sections')" class="hidden lg:block" data-testid="section-nav">
        <ul class="relative flex items-center gap-0.5">
          <li
            aria-hidden="true"
            data-testid="nav-indicator"
            class="pointer-events-none absolute inset-y-0 left-0 rounded-full bg-accent/30 ring-1 ring-inset ring-signal/15 motion-reduce:transition-none"
            :class="[
              indicator.visible ? 'opacity-100' : 'opacity-0',
              indicator.slide ? 'transition-[transform,width,opacity] duration-300 ease-[cubic-bezier(.22,1,.36,1)]' : 'transition-opacity duration-200',
            ]"
            :style="{ transform: `translateX(${indicator.x}px)`, width: `${indicator.w}px` }"
          />
          <li v-for="(l, i) in links" :key="l.id">
            <a
              :ref="(el) => { linkEls[i] = el as HTMLElement | null }"
              :href="sectionHref(l.id)"
              :aria-current="active === l.id ? 'location' : undefined"
              class="nav-link relative block rounded-full px-3.5 py-2 text-sm font-medium transition-colors duration-200 motion-reduce:transition-none"
              :class="active === l.id ? 'text-fg' : 'text-muted hover:text-fg'"
            >{{ l.label }}</a>
          </li>
        </ul>
      </nav>

      <div class="flex items-center justify-self-end gap-1.5 sm:gap-2">
        <NuxtLink :to="localePath('/pricing')" class="btn hidden px-3 hover:text-fg md:inline-flex" :class="route.path === localePath('/pricing') ? 'text-fg' : 'text-muted'" data-testid="pricing-link">{{ t('header.nav.pricing') }}</NuxtLink>
        <NuxtLink :to="localePath('/docs')" class="btn hidden px-3 text-muted hover:text-fg md:inline-flex" data-testid="docs-link">{{ t('header.nav.docs') }}</NuxtLink>
        <LandingLangSwitch />
        <NuxtLink to="/login" class="btn hidden px-3 text-muted hover:text-fg lg:hidden xl:inline-flex" :class="signInFrom">{{ t('common.signIn') }}</NuxtLink>
        <NuxtLink to="/register" class="btn-primary px-3.5 py-2">{{ t('common.startFree') }}</NuxtLink>
      </div>
    </div>
  </header>
</template>

<style scoped>
/* Hover: a short green underline grows out from the centre of the link. Not on the current link (it has the pill). */
.nav-link::after {
  content: "";
  position: absolute;
  left: 0.875rem;
  right: 0.875rem;
  bottom: 0.3rem;
  height: 2px;
  border-radius: 2px;
  background: var(--color-signal);
  transform: scaleX(0);
  transition: transform 0.25s cubic-bezier(.22, 1, .36, 1);
}
.nav-link:not([aria-current]):hover::after,
.nav-link:not([aria-current]):focus-visible::after { transform: scaleX(1); }
@media (prefers-reduced-motion: reduce) {
  .nav-link::after { transition: none; }
}
</style>
