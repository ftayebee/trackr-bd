<script setup lang="ts">
import { Check, Copy } from 'lucide-vue-next'

/** A code sample with a copy button. `label` says where the code goes; it is code itself, so it is not translated. */
const props = defineProps<{ code: string, label: string }>()
const { t } = useI18n()

const copied = ref(false)
let timer: ReturnType<typeof setTimeout> | undefined
async function copy() {
  try {
    await navigator.clipboard.writeText(props.code)
  } catch {
    return // No clipboard access: the code can still be selected by hand.
  }
  copied.value = true
  clearTimeout(timer)
  timer = setTimeout(() => { copied.value = false }, 2000)
}
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div class="relative overflow-hidden rounded-xl border border-line bg-surface">
    <div class="flex items-center justify-between gap-3 border-b border-line bg-surface-2 py-1.5 pl-4 pr-1.5">
      <span class="mono text-xs text-muted" lang="en">{{ label }}</span>
      <button
        type="button"
        class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-medium text-muted transition-colors hover:bg-line hover:text-fg focus-visible:-outline-offset-2 motion-reduce:transition-none"
        :aria-label="`${t('docs.copy')} ${label}`"
        @click="copy"
      >
        <component :is="copied ? Check : Copy" :size="14" :class="copied && 'text-ok'" aria-hidden="true" />
        <span aria-hidden="true">{{ copied ? t('docs.copied') : t('docs.copy') }}</span>
      </button>
      <span role="status" class="sr-only">{{ copied ? t('docs.copied') : '' }}</span>
    </div>
    <!-- Focusable, so the keyboard can scroll it sideways. No ligatures: they would draw "<!-" and "!=" as symbols. -->
    <pre class="mono overflow-x-auto [font-variant-ligatures:none] p-4 text-xs leading-relaxed text-fg focus-visible:-outline-offset-2" tabindex="0" role="region" :aria-label="label" lang="en">{{ code }}</pre>
  </div>
</template>
