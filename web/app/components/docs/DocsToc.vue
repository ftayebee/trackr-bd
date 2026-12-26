<script setup lang="ts">
import type { DocHeading } from '~/utils/docs-nav'

/** "On this page": links to a step's sections, with the one being read marked. */
const props = defineProps<{ headings: DocHeading[] }>()
const { t } = useI18n()

const active = ref(props.headings[0]?.id)
let observer: IntersectionObserver | undefined

onMounted(() => {
  // The area watched ends 40% down the window and has no real top, so a heading counts as reached from the moment it
  // crosses that line, even once it is scrolled away. The last one reached is the section being read.
  const reached = new Set<string>()
  observer = new IntersectionObserver((entries) => {
    for (const e of entries) {
      if (e.isIntersecting) reached.add(e.target.id)
      else reached.delete(e.target.id)
    }
    active.value = (props.headings.findLast(h => reached.has(h.id)) ?? props.headings[0])?.id
  }, { rootMargin: '100000px 0px -60% 0px' })
  for (const h of props.headings) {
    const el = document.getElementById(h.id)
    if (el) observer.observe(el)
  }
})
onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <nav aria-labelledby="docs-toc-title" data-testid="docs-toc">
    <p id="docs-toc-title" class="text-[11px] font-semibold uppercase tracking-[0.08em] text-muted">{{ t('docs.onThisPage') }}</p>
    <ul class="mt-3 border-l border-line">
      <li v-for="h in headings" :key="h.id">
        <!-- Only colours change with the section, so nothing moves. -->
        <a
          :href="`#${h.id}`"
          class="-ml-px block border-l-2 py-1.5 pl-3 text-[13px] leading-snug transition-colors motion-reduce:transition-none"
          :class="[h.id === active ? 'border-signal text-signal' : 'border-transparent text-muted hover:text-fg']"
          :aria-current="h.id === active ? 'location' : undefined"
        >{{ h.text }}</a>
      </li>
    </ul>
  </nav>
</template>
