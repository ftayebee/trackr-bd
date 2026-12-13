<script setup lang="ts">
/**
 * A container API key, shown once. Copy or download it, then confirm it is saved: the
 * parent keeps "continue" disabled until `saved` is true.
 */
const props = defineProps<{ apiKey: string, publicId: string }>()
const saved = defineModel<boolean>('saved', { default: false })

function download() {
  const text = `Trackr BD container API key\nContainer: ${props.publicId}\nKey: ${props.apiKey}\n\nPaste it into the Trackr BD WordPress plugin (Settings → Trackr BD → Connect).\nTrackr BD shows it only once. Keep this file private.\n`
  const url = URL.createObjectURL(new Blob([text], { type: 'text/plain' }))
  const a = document.createElement('a')
  a.href = url
  a.download = `trackr-${props.publicId}-api-key.txt`
  a.click()
  URL.revokeObjectURL(url)
}
</script>

<template>
  <div class="rounded-lg border border-warn/30 bg-warn/5 p-3">
    <p class="text-xs text-warn"><strong>Shown only once.</strong> Copy or download it now: you can't see it again, only make a new one.</p>
    <div class="mt-2 flex items-center gap-1 rounded-md border border-line bg-ink-2 px-2 py-1.5">
      <span class="mono min-w-0 flex-1 truncate text-xs" data-testid="api-key">{{ apiKey }}</span>
      <UiCopy :value="apiKey" label="Copy" />
    </div>
    <button type="button" class="mt-2 inline-flex items-center gap-1.5 text-xs text-muted hover:text-fg" @click="download">
      <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14" /></svg>
      Download as a text file
    </button>
    <label class="mt-3 flex items-center gap-2 text-sm">
      <input v-model="saved" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]">
      I've saved this key
    </label>
  </div>
</template>
