<script setup lang="ts">
import type { Container } from '~/utils/types'
import { gtmSnippet, isGtmWebId, parseServingPath } from '~/utils/gtm-snippet'

/**
 * The GTM install snippet for the customer's web container, loading GTM from their own server URL.
 * It is built from the saved ID and serving path only, so typing in the form never changes the code on show.
 */
const props = defineProps<{ container: Container, serverUrl: string, canManage: boolean }>()
const emit = defineEmits<{ saved: [value: Pick<Container, 'web_gtm_id' | 'gtm_serving_path'>] }>()
const toast = useToast()

const savedId = computed(() => props.container.web_gtm_id)
const savedPath = computed(() => props.container.gtm_serving_path ?? '')
const snippet = computed(() => savedId.value ? gtmSnippet(props.serverUrl, savedId.value, savedPath.value) : null)

const editing = ref(false)
const gtmId = ref('')
const pathInput = ref('')
const saving = ref(false)
const errors = ref<Record<string, string[]>>({})
const showForm = computed(() => props.canManage && (editing.value || !savedId.value))

const normalized = computed(() => gtmId.value.trim().toUpperCase())
const valid = computed(() => isGtmWebId(normalized.value))
const servingPath = computed(() => parseServingPath(pathInput.value, props.serverUrl))

// Before these were saved to the account they lived in this browser: offer them once, ready to save.
const oldKeys = [`trackr:gtm-web-id:${props.container.id}`, `trackr:gtm-serving-path:${props.container.id}`] as const
onMounted(() => {
  if (savedId.value) return
  gtmId.value = localStorage.getItem(oldKeys[0]) ?? ''
  pathInput.value = localStorage.getItem(oldKeys[1]) ?? ''
})

function edit() {
  gtmId.value = savedId.value ?? ''
  pathInput.value = savedPath.value
  errors.value = {}
  editing.value = true
}

async function save() {
  if (!valid.value || servingPath.value === null || saving.value) return
  saving.value = true
  errors.value = {}
  try {
    const { data } = await api<{ data: Container }>(`/api/v1/containers/${props.container.id}/web-gtm`, {
      method: 'PUT', body: { web_gtm_id: normalized.value, gtm_serving_path: servingPath.value || null },
    })
    emit('saved', { web_gtm_id: data.web_gtm_id, gtm_serving_path: data.gtm_serving_path })
    oldKeys.forEach(k => localStorage.removeItem(k))
    editing.value = false
    toast.ok('Saved. Your code is ready to copy.')
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="card p-5" data-testid="gtm-snippet">
    <h2 class="font-display font-semibold">Load GTM from your domain</h2>
    <p class="mt-1 text-xs text-muted">
      Replace your site's Google Tag Manager code with this, so GTM loads first-party from {{ serverUrl.replace(/^https?:\/\//, '') }}.
      Using the Trackr BD WordPress plugin? It adds this for you.
    </p>

    <form v-if="showForm" class="mt-3" @submit.prevent="save">
      <UiField id="gtm-web-id" label="GTM web container ID" :error="errors.web_gtm_id ?? (gtmId.trim() && !valid ? 'Use your web container ID, like GTM-ABC1234 (not the server container, not a G- ID).' : undefined)">
        <input id="gtm-web-id" v-model="gtmId" class="input mono mt-1.5 w-full" placeholder="GTM-XXXXXXX" autocomplete="off" spellcheck="false">
      </UiField>
      <UiField id="gtm-serving-path" label="Tag serving path (optional)" class="mt-3" hint="Only if the web container client in your server container shows one. GTM then loads from that path instead of gtm.js." :error="errors.gtm_serving_path ?? (servingPath === null ? 'Use only the path shown in GTM, like /abc123.' : undefined)">
        <input id="gtm-serving-path" v-model="pathInput" class="input mono mt-1.5 w-full" placeholder="/abc123" autocomplete="off" spellcheck="false">
      </UiField>
      <div class="mt-4 flex items-center gap-2">
        <button class="btn-primary" :disabled="!valid || servingPath === null || saving"><UiSpinner v-if="saving" /> Save</button>
        <button v-if="savedId" type="button" class="btn-ghost" @click="editing = false">Cancel</button>
        <span v-if="savedId" class="text-xs text-faint">The code below changes when you save.</span>
      </div>
    </form>
    <div v-else-if="savedId" class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-line bg-ink-2 px-3 py-2.5">
      <dl class="flex min-w-0 flex-wrap gap-x-6 gap-y-1 text-xs">
        <div class="flex gap-2"><dt class="text-muted">Web container</dt><dd class="mono text-fg" data-testid="gtm-saved-id">{{ savedId }}</dd></div>
        <div v-if="savedPath" class="flex min-w-0 gap-2"><dt class="shrink-0 text-muted">Serving path</dt><dd class="mono truncate text-fg">{{ savedPath }}</dd></div>
      </dl>
      <button v-if="canManage" type="button" class="shrink-0 text-xs font-medium text-signal hover:underline" @click="edit">Change</button>
    </div>
    <p v-else class="mt-3 text-sm text-muted">No web container ID saved yet. An owner, admin or developer can add it.</p>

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
