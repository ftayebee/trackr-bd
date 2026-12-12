<script setup lang="ts">
/**
 * Language toggle: a pill "EN | বাং" with a lime thumb under the current language. Both sides are plain links
 * to this page in that language (hreflang, lang), so it works before hydration and without JS; the current
 * side carries aria-current. When hydrated, a click on the other side slides the thumb across first, then
 * navigates (straight away for reduced motion, or a modified click that opens a new tab).
 */
const { t, locale } = useI18n()
const switchLocalePath = useSwitchLocalePath()

const LOCALES = ['en', 'bn'] as const
type Code = (typeof LOCALES)[number]
const items = computed(() => LOCALES.map(code => ({
  code,
  href: switchLocalePath(code) || (code === 'bn' ? '/bn' : '/'),
  short: t(`lang.${code}`),
  name: t(`lang.${code}Name`),
})))

const leaving = ref<Code | null>(null)
const onRight = computed(() => (leaving.value ?? locale.value) === 'bn')
const SLIDE_MS = 220

function go(e: MouseEvent, code: Code, href: string) {
  if (code === locale.value) {
    e.preventDefault() // already here
    return
  }
  if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
  e.preventDefault()
  leaving.value = code
  window.setTimeout(() => window.location.assign(href), SLIDE_MS)
}
</script>

<template>
  <div
    role="group"
    :aria-label="t('lang.navLabel')"
    data-testid="lang-switch"
    class="relative inline-grid h-8 shrink-0 grid-cols-2 items-stretch rounded-full border border-line-2 bg-surface p-0.5 text-xs font-semibold shadow-[0_1px_2px_rgb(11_21_48/0.05)]"
  >
    <span
      aria-hidden="true"
      class="pointer-events-none absolute inset-y-0.5 left-0.5 w-[calc(50%-2px)] rounded-full bg-accent shadow-[inset_0_-1px_0_rgb(11_21_48/0.12),0_1px_3px_rgb(11_21_48/0.15)] transition-transform duration-200 ease-out motion-reduce:transition-none"
      :class="onRight ? 'translate-x-full' : 'translate-x-0'"
      data-testid="lang-thumb"
    />
    <a
      v-for="item in items"
      :key="item.code"
      :href="item.href"
      :hreflang="item.code"
      :lang="item.code"
      :aria-label="item.name"
      :aria-current="item.code === locale ? 'true' : undefined"
      :data-locale="item.code"
      class="relative z-10 flex min-w-10 items-center justify-center rounded-full px-2.5 leading-none transition-colors duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-signal motion-reduce:transition-none"
      :class="(leaving ?? locale) === item.code ? 'text-on-accent' : 'text-muted hover:text-fg'"
      @click="go($event, item.code, item.href)"
    >{{ item.short }}</a>
  </div>
</template>
