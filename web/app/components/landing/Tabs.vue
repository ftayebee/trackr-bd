<script setup lang="ts">
import { nextTabIndex } from '~/utils/landing/tabs'

const props = defineProps<{
  tabs: { id: string; label: string }[]
  label: string
}>()

const active = defineModel<string>()
const uid = useId()
const tabEls = ref<HTMLButtonElement[]>([])

// Before hydration (and with JS off) the first panel is the active one.
const current = computed(() => active.value ?? props.tabs[0]?.id)

const tabId = (id: string) => `${uid}-tab-${id}`
const panelId = (id: string) => `${uid}-panel-${id}`

function onKeydown(event: KeyboardEvent, index: number) {
  if (event.altKey || event.ctrlKey || event.metaKey) return // browser shortcuts such as Alt+Left (back)
  const next = nextTabIndex(index, event.key, props.tabs.length)
  if (next === null) return
  event.preventDefault()
  active.value = props.tabs[next]!.id
  tabEls.value[next]?.focus()
}
</script>

<template>
  <div>
    <div role="tablist" :aria-label="label" class="flex gap-1 relative overflow-x-auto border-b border-line">
      <button
        v-for="(tab, i) in tabs"
        :id="tabId(tab.id)"
        :key="tab.id"
        :ref="(el) => { if (el) tabEls[i] = el as HTMLButtonElement }"
        type="button"
        role="tab"
        :aria-selected="current === tab.id"
        :aria-controls="panelId(tab.id)"
        :tabindex="current === tab.id ? 0 : -1"
        class="shrink-0 whitespace-nowrap border-b-2 px-4 py-2.5 text-sm font-medium transition-colors focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-signal"
        :class="current === tab.id ? 'border-signal text-fg' : 'border-transparent text-muted hover:text-fg'"
        @click="active = tab.id"
        @keydown="onKeydown($event, i)"
      >
        {{ tab.label }}
      </button>
    </div>
    <div
      v-for="tab in tabs"
      :id="panelId(tab.id)"
      :key="tab.id"
      role="tabpanel"
      :aria-labelledby="tabId(tab.id)"
      :hidden="current !== tab.id"
      tabindex="0"
      class="pt-5 focus-visible:-outline-offset-2 focus-visible:outline-2 focus-visible:outline-signal"
    >
      <slot :name="tab.id" />
    </div>
  </div>
</template>
