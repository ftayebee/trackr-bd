<script setup lang="ts">
import { Eye, Globe, Pause, Play, Settings } from 'lucide-vue-next'
import { awaitingDns, changeRegionBlocked, regionRetired, resumeBlocked } from '~/utils/container-moves'
import type { Container } from '~/utils/types'

/** A row's Pause or Resume button and its menu. `busy`: an action was sent and the server has not answered. */
const props = defineProps<{ container: Container, canManage: boolean, busy: boolean }>()
const emit = defineEmits<{ pause: [], resume: [], region: [] }>()

const id = useId()
const main = computed(() => {
  if (!props.canManage) return null
  if (props.container.status === 'paused') return { label: 'Resume', icon: Play, blocked: resumeBlocked(props.container) }
  if (['running', 'provisioning', 'error'].includes(props.container.status)) return { label: 'Pause', icon: Pause, blocked: null }
  return null
})
const page = computed(() => `/app/containers/${props.container.id}`)
const items = computed(() => [
  { key: 'details', label: 'View details', icon: Eye, to: page.value },
  ...props.canManage
    ? [
        { key: 'settings', label: 'Settings', icon: Settings, to: `${page.value}#settings` },
        // Out of a retired region, or back to it while the move out still waits for DNS.
        ...regionRetired(props.container) || awaitingDns(props.container) ? [{ key: 'region', label: 'Change region', icon: Globe, disabled: changeRegionBlocked(props.container) }] : [],
      ]
    : [],
])

// aria-disabled, not disabled: the button keeps the keyboard's place while it waits, and its reason can be read out.
function press() {
  if (props.busy || !main.value || main.value.blocked) return
  if (main.value.label === 'Pause') emit('pause')
  else emit('resume')
}
</script>

<template>
  <!-- Above the row's link, so a press here never opens the container. -->
  <div class="relative z-10 flex items-center gap-1 md:justify-end">
    <template v-if="main">
      <button
        type="button" class="btn-ghost h-10 min-w-[104px] px-3 py-0 text-[13px] aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
        :aria-label="`${main.label} ${container.name}`" :aria-disabled="busy || !!main.blocked || undefined" :aria-busy="busy || undefined"
        :aria-describedby="main.blocked ? id : undefined" :title="main.blocked ?? undefined" @click="press"
      >
        <UiSpinner v-if="busy" /><component :is="main.icon" v-else class="size-4" aria-hidden="true" /> {{ main.label }}
      </button>
      <span v-if="main.blocked" :id="id" class="sr-only">{{ main.blocked }}</span>
    </template>
    <UiMenu :label="`Actions for ${container.name}`" :items="items" :disabled="busy" @select="emit('region')" />
  </div>
</template>
