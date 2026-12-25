<script setup lang="ts">
import { gtmSnippet, isGtmWebId, parseServingPath } from '~/utils/gtm-snippet'

/**
 * The GTM install snippet for the customer's web container, loading GTM from their own
 * server URL. The web container id and serving path are kept in this browser only (localStorage, per container).
 */
const props = defineProps<{ containerId: string, serverUrl: string }>()
const storageKey = computed(() => `trackr:gtm-web-id:${props.containerId}`)
const pathKey = computed(() => `trackr:gtm-serving-path:${props.containerId}`)
const gtmId = ref('')
const pathInput = ref('')
onMounted(() => {
  gtmId.value = localStorage.getItem(storageKey.value) ?? ''
  pathInput.value = localStorage.getItem(pathKey.value) ?? ''
})

const normalized = computed(() => gtmId.value.trim().toUpperCase())
const valid = computed(() => isGtmWebId(normalized.value))
const servingPath = computed(() => parseServingPath(pathInput.value, props.serverUrl))
const snippet = computed(() => valid.value && servingPath.value !== null ? gtmSnippet(props.serverUrl, normalized.value, servingPath.value) : null)
watch(normalized, (v) => { if (isGtmWebId(v)) localStorage.setItem(storageKey.value, v) })
watch(servingPath, (v) => {
  if (v) localStorage.setItem(pathKey.value, v)
  else if (v === '') localStorage.removeItem(pathKey.value)
})
</script>

<template>
  <div class="card p-5">
    <h2 class="font-display font-semibold">Load GTM from your domain</h2>
    <p class="mt-1 text-xs text-muted">
      Replace your site's Google Tag Manager code with this, so GTM loads first-party from {{ serverUrl.replace(/^https?:\/\//, '') }}.
      Using the Trackr BD WordPress plugin? It adds this for you.
    </p>
    <UiField id="gtm-web-id" label="GTM web container ID" class="mt-3" :error="gtmId.trim() && !valid ? 'Use your web container ID, like GTM-ABC1234 (not the server container, not a G- ID).' : undefined">
      <input id="gtm-web-id" v-model="gtmId" class="input mono mt-1.5 w-full" placeholder="GTM-XXXXXXX" autocomplete="off" spellcheck="false">
    </UiField>
    <UiField id="gtm-serving-path" label="Tag serving path (optional)" class="mt-3" hint="Only if the web container client in your server container shows one. GTM then loads from that path instead of gtm.js." :error="servingPath === null ? 'Use only the path shown in GTM, like /abc123.' : undefined">
      <input id="gtm-serving-path" v-model="pathInput" class="input mono mt-1.5 w-full" placeholder="/abc123" autocomplete="off" spellcheck="false">
    </UiField>
    <template v-if="snippet">
      <div class="mt-4">
        <div class="flex items-center justify-between"><p class="label">1. As high in &lt;head&gt; as possible</p><UiCopy :value="snippet.head" label="Copy" /></div>
        <pre class="mono mt-1 max-h-40 overflow-auto rounded-lg border border-line bg-ink-2 p-3 text-[11px] leading-relaxed text-muted">{{ snippet.head }}</pre>
      </div>
      <div class="mt-3">
        <div class="flex items-center justify-between"><p class="label">2. Right after the opening &lt;body&gt; tag</p><UiCopy :value="snippet.body" label="Copy" /></div>
        <pre class="mono mt-1 max-h-32 overflow-auto rounded-lg border border-line bg-ink-2 p-3 text-[11px] leading-relaxed text-muted">{{ snippet.body }}</pre>
      </div>
      <p class="mt-3 text-xs text-faint">Remove the old googletagmanager.com snippet so GTM doesn't load twice.</p>
    </template>
  </div>
</template>
