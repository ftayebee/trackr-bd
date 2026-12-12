<script setup lang="ts">
/**
 * Hosts the WebGL scene over its SVG fallback. The fallback is server-rendered and shown
 * until the canvas reports its first frame; if WebGL is unavailable it simply stays.
 */
const { t } = useI18n()
const state = ref<'pending' | 'live' | 'fallback'>('pending')

/**
 * three.js is ~500 KB of script evaluated in one go, so it must not compete with first paint
 * or hydration. The SVG fallback is a complete hero on its own; the scene starts on the first
 * interaction, or about 3.5 s after load (in an idle callback), whichever comes first.
 * It never starts (the SVG stays) when the visitor asks to save data, has a low-memory device,
 * or prefers reduced motion.
 */
const IDLE_START_DELAY_MS = 3500
const IDLE_TIMEOUT_MS = 1000
const start = ref(false)

function sceneAllowed(): boolean {
  const nav = navigator as Navigator & { connection?: { saveData?: boolean }, deviceMemory?: number }
  if (nav.connection?.saveData) return false
  if (nav.deviceMemory !== undefined && nav.deviceMemory <= 2) return false
  return !window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

const { paused } = useHeroMotion()
let allowed = false
let teardown: (() => void) | undefined

/** Listens for the first interaction (or idle time) and starts the scene. Returns a cleanup. */
function begin(): () => void {
  const events = ['pointerdown', 'pointermove', 'keydown', 'scroll', 'touchstart'] as const
  let timer: ReturnType<typeof setTimeout> | undefined
  let idle: number | undefined
  const stop = () => {
    for (const e of events) window.removeEventListener(e, go)
    window.removeEventListener('load', arm)
    clearTimeout(timer)
    if (idle !== undefined && 'cancelIdleCallback' in window) window.cancelIdleCallback(idle)
  }
  const go = (event?: Event) => {
    // Typing in or pressing a form control must not also pay for the scene (INP).
    if ((event?.type === 'pointerdown' || event?.type === 'keydown') && (event.target as Element | null)?.closest?.('form')) return
    stop()
    start.value = true
  }
  const arm = () => {
    timer = setTimeout(() => {
      if ('requestIdleCallback' in window) idle = window.requestIdleCallback(() => go(), { timeout: IDLE_TIMEOUT_MS })
      else timer = setTimeout(() => go(), 200)
    }, IDLE_START_DELAY_MS)
  }
  for (const e of events) window.addEventListener(e, go, { passive: true })
  if (document.readyState === 'complete') arm()
  else window.addEventListener('load', arm, { once: true })
  return stop
}

onMounted(() => {
  allowed = sceneAllowed()
  if (allowed && !paused.value) teardown = begin()
})

// Pausing unmounts the scene and returns to the (paused) SVG; playing again re-arms the start.
watch(paused, (isPaused) => {
  if (!allowed) return
  teardown?.()
  teardown = undefined
  if (isPaused) {
    start.value = false
    state.value = 'pending'
  }
  else {
    teardown = begin()
  }
})

onBeforeUnmount(() => teardown?.())
</script>

<template>
  <div
    class="hero-scene relative"
    :data-scene="state"
    role="img"
    :aria-label="t('hero.scene.aria')"
  >
    <LandingSignalFallback
      class="absolute inset-0 transition-opacity duration-700 motion-reduce:transition-none"
      :class="state === 'live' ? 'opacity-0' : 'opacity-100'"
      :animate="state !== 'live'"
      :paused="paused"
    />
    <!-- ClientOnly rather than a .client.vue file: with the latter, onMounted runs during
         hydration before the template refs exist, and the scene never starts. -->
    <ClientOnly>
      <!-- Lazy: three.js is a separate chunk, fetched only once `start` is true. -->
      <LazyLandingSignalField
        v-if="start && !paused && state !== 'fallback'"
        class="transition-opacity duration-1000 motion-reduce:transition-none"
        :class="state === 'live' ? 'opacity-100' : 'opacity-0'"
        @ready="state = 'live'"
        @unavailable="state = 'fallback'"
      />
    </ClientOnly>
  </div>
</template>

<style scoped>
/* Feather the band into the page so the canvas has no hard edges. The soft lime-to-navy wash behind the
   (transparent) canvas gives the light page a backdrop for the scene. */
.hero-scene {
  background:
    radial-gradient(ellipse 26% 42% at 50% 50%, color-mix(in oklab, var(--color-accent) 22%, transparent), transparent 70%),
    radial-gradient(ellipse 60% 70% at 50% 50%, color-mix(in oklab, var(--color-server) 5%, transparent), transparent 75%);
  -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 12%, #000 86%, transparent 100%),
    linear-gradient(to right, transparent 0, #000 4%, #000 96%, transparent 100%);
  -webkit-mask-composite: source-in;
  mask-image: linear-gradient(to bottom, transparent 0, #000 12%, #000 86%, transparent 100%),
    linear-gradient(to right, transparent 0, #000 4%, #000 96%, transparent 100%);
  mask-composite: intersect;
}
</style>
