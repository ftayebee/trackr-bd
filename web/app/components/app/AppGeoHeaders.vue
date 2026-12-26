<script setup lang="ts">
import type { Container } from '~/utils/types'

/** The container page's GEO headers switch. It moves only when the API has answered. */
const props = defineProps<{ container: Container, canManage: boolean }>()
const emit = defineEmits<{ saved: [Container] }>()

const HEADERS = [
  { name: 'X-GEO-Country', carries: 'two-letter country code' },
  { name: 'X-GEO-Country-Name', carries: 'country name in English' },
  { name: 'X-GEO-Ipaddress', carries: 'the visitor\'s IP address' },
]

const saving = ref(false)
const error = ref('')
const on = computed(() => !!props.container.geo_headers)
const locked = computed(() => !props.canManage || !props.container.geo_headers_available)

async function toggle() {
  if (saving.value || locked.value) return
  saving.value = true
  error.value = ''
  try {
    emit('saved', (await api<{ data: Container }>(`/api/v1/containers/${props.container.id}/geo-headers`, { method: 'PUT', body: { enabled: !on.value } })).data)
  } catch (e) {
    error.value = toApiError(e).message
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="card p-5" data-testid="geo-headers">
    <div class="flex items-center justify-between gap-3">
      <h2 id="geo-headers-h" class="font-display font-semibold">GEO headers</h2>
      <span class="flex items-center gap-2 text-muted">
        <UiSpinner v-if="saving" />
        <!-- aria-disabled while saving, so the keyboard keeps its place. -->
        <button
          type="button" role="switch" :aria-checked="on" aria-labelledby="geo-headers-h" :aria-describedby="locked ? 'geo-headers-d geo-headers-note' : 'geo-headers-d'"
          :disabled="locked" :aria-disabled="saving || undefined" :aria-busy="saving || undefined"
          class="relative h-6 w-11 shrink-0 rounded-full transition disabled:cursor-not-allowed disabled:opacity-50 aria-disabled:cursor-wait aria-disabled:opacity-50"
          :class="on ? 'bg-signal' : 'bg-line-2'" @click="toggle"
        >
          <span class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all" :class="on ? 'left-[22px]' : 'left-0.5'" />
        </button>
      </span>
    </div>
    <div class="mt-2 space-y-2 text-xs text-muted">
      <p id="geo-headers-d">Adds headers about the visitor to requests sent to your tagging server:</p>
      <ul class="space-y-1">
        <li v-for="h in HEADERS" :key="h.name"><span class="mono text-fg">{{ h.name }}</span>: {{ h.carries }}</li>
      </ul>
      <p>The names match Stape's GEO Headers, so GTM variables written for them keep working.</p>
      <p>A request whose country can't be determined is sent without the two country headers.</p>
      <p>The country comes from the visitor's IP address on our gateway. We do not store the IP address.</p>
      <p v-if="!container.geo_headers_available" id="geo-headers-note" class="font-medium text-warn">This setting is not available yet.</p>
      <p v-else-if="!canManage" id="geo-headers-note">Only owners, admins and developers can change this.</p>
      <!-- The country database is DB-IP's free one (CC BY 4.0), which asks for this link where its results are used. -->
      <p v-if="container.geo_headers_available"><a href="https://db-ip.com" target="_blank" rel="noopener" class="underline underline-offset-2 hover:text-fg">IP Geolocation by DB-IP</a></p>
    </div>
    <p v-if="error" role="alert" class="mt-2 text-xs text-bad">{{ error }}</p>
  </div>
</template>
