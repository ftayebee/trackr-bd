<script setup lang="ts">
import type { Container, RegionOption } from '~/utils/types'

/** Where a paused container can move, and what each choice changes, before anything is sent. */
const props = defineProps<{ container: Container | null }>()
const emit = defineEmits<{ confirm: [region: string] }>()
const open = defineModel<boolean>({ default: false })

const options = ref<RegionOption[] | null>(null)
const error = ref('')
const picked = ref('')
const choice = computed(() => options.value?.find(o => o.code === picked.value))
/** One region is open to all containers, so the dialog may say so. */
const onlyActive = computed(() => options.value?.filter(o => o.active !== false).length === 1)
const label = (r: RegionOption) => r.active === false ? `${r.name} (retired region)` : r.name

const content = ref<HTMLElement>()
useDialogFocus(open, content)

let latest = 0
async function load() {
  const mine = ++latest
  options.value = null
  error.value = ''
  picked.value = ''
  try {
    const { data } = await api<{ data: RegionOption[] }>(`/api/v1/containers/${props.container?.id}/region-options`)
    if (mine !== latest) return
    options.value = data
    if (data.length === 1) picked.value = data[0]!.code
  } catch (e) {
    if (mine === latest) error.value = toApiError(e).message
  }
}
watch(open, (on) => { if (on) load() })

function confirm() {
  if (!open.value || !choice.value) return // a second click, while the dialog fades out
  open.value = false
  emit('confirm', choice.value.code)
}
</script>

<template>
  <UiModal v-model="open" :title="`Change region of ${container?.name ?? 'container'}`" wide>
    <div ref="content" tabindex="-1" class="outline-none">
      <div v-if="error" role="alert">
        <p class="text-sm text-bad">The regions could not be loaded. {{ error }}</p>
        <button type="button" class="btn-ghost mt-3 px-2.5 py-1 text-xs" @click="load">Try again</button>
      </div>
      <div v-else-if="!options" class="grid place-items-center py-8 text-muted" role="status"><UiSpinner /><span class="sr-only">Loading regions</span></div>
      <p v-else-if="!options.length" class="text-sm text-muted">No other region is available for this container.</p>

      <template v-else>
        <fieldset>
          <legend class="label">Move from {{ container?.region?.name ?? 'the current region' }} to</legend>
          <div class="grid gap-2 sm:grid-cols-2">
            <label
              v-for="r in options" :key="r.code"
              class="cursor-pointer rounded-lg border p-3 transition focus-within:ring-2 focus-within:ring-signal"
              :class="picked === r.code ? 'border-signal bg-signal/5' : 'border-line-2 hover:border-faint'"
            >
              <input v-model="picked" type="radio" name="move-region" :value="r.code" class="sr-only">
              <span class="block text-sm font-medium">{{ label(r) }}</span>
            </label>
          </div>
          <p v-if="choice?.active === false" class="mt-2 text-xs text-muted">This moves the container back to its earlier addresses, so the DNS records it had before work again. It keeps running in the same data centre.</p>
          <p v-else-if="choice && onlyActive" class="mt-2 text-xs text-muted">Trackr now has one region, {{ choice.name }}. Moving gives this container its {{ choice.name }} addresses; it keeps running in the same data centre.</p>
        </fieldset>

        <div v-if="choice" class="mt-5 space-y-3" aria-live="polite">
          <div class="rounded-lg border border-line px-4 py-3">
            <p class="text-xs text-muted">New built-in address</p>
            <p class="mono mt-1 break-all text-sm">{{ choice.builtin_host }} <UiCopy :value="choice.builtin_host" /></p>
            <p class="mt-2 text-xs font-medium text-warn" data-testid="region-old-address">
              The current built-in address<template v-if="container?.builtin_url"> (<span class="mono break-all">{{ container.builtin_url.replace(/^https?:\/\//, '') }}</span>)</template> stops working once the move is done.
              If your GTM server container URL, your site's GTM code or the WordPress plugin uses it, change it to the new address before you resume.
            </p>
          </div>
          <div v-for="d in choice.domains" :key="d.id" class="rounded-lg border border-line px-4 py-3" data-testid="region-domain">
            <p class="flex flex-wrap items-baseline justify-between gap-2 text-sm">
              <span class="mono min-w-0 break-all">{{ d.host }}</span>
              <span class="text-xs" :class="d.dns_change ? 'font-medium text-warn' : 'text-muted'">{{ !d.dns_change ? 'No DNS change' : choice?.active === false ? 'Needs this DNS record again. If you never changed it, there is nothing to do.' : 'Change this DNS record after the move' }}</span>
            </p>
            <dl v-if="d.dns_change && d.record" class="mt-3 grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-4 gap-y-1 border-t border-line pt-3 text-sm">
              <dt class="text-xs text-muted">Type</dt><dd class="mono text-signal">{{ d.record.type }}</dd>
              <dt class="text-xs text-muted">Name</dt><dd class="mono break-all">{{ d.record.name }} <UiCopy :value="d.record.name" /></dd>
              <dt class="text-xs text-muted">Value</dt><dd class="mono break-all">{{ d.record.value }} <UiCopy :value="d.record.value" /></dd>
            </dl>
          </div>
        </div>
        <p class="mt-5 text-sm text-muted">The container stays paused after the move until you press Resume. Its GTM config, settings and custom domains are kept.</p>
      </template>

      <div class="mt-6 flex flex-wrap justify-end gap-2">
        <button type="button" class="btn-ghost" @click="open = false">{{ options?.length ? 'Cancel' : 'Close' }}</button>
        <button v-if="options?.length" type="button" class="btn-primary" :disabled="!choice" @click="confirm">{{ choice ? `Move to ${label(choice)}` : 'Move' }}</button>
      </div>
    </div>
  </UiModal>
</template>
