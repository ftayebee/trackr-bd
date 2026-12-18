<script setup lang="ts">
import { Download } from 'lucide-vue-next'

/**
 * One invoice, exactly as its PDF and email attachment look: the API renders the same document for all three.
 * Shown in a sandboxed frame so its styles stay apart from the app's.
 */
definePageMeta({ layout: 'dashboard', middleware: 'auth' })

const route = useRoute()
const id = computed(() => Number(route.params.id))
const html = ref<string | null>(null)
const error = ref('')
const frame = ref<HTMLIFrameElement>()
const height = ref(900)
const open = computed(() => !!html.value && html.value.includes('class="badge due"'))
const number = computed(() => html.value?.match(/<title>Invoice ([^<]+)<\/title>/)?.[1] ?? 'Invoice')
useSeoMeta({ title: () => `${number.value} · Trackr` })

onMounted(async () => {
  try {
    html.value = await $fetch<string>(`/api/v1/gateway-invoices/${id.value}/html`, { credentials: 'include', responseType: 'text' })
  } catch { error.value = "This invoice isn't available. It may belong to another workspace, or you may not have billing access." }
})

function fit() {
  const doc = frame.value?.contentDocument
  if (doc?.body) height.value = doc.documentElement.scrollHeight + 8
}
</script>

<template>
  <div class="mx-auto max-w-4xl">
    <NuxtLink to="/app/billing" class="text-sm text-muted hover:text-fg">← Billing</NuxtLink>
    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-semibold">{{ number }}</h1>
      <div v-if="html" class="flex gap-2">
        <NuxtLink v-if="open" :to="`/app/billing?invoice=${id}`" class="btn-primary">Pay invoice</NuxtLink>
        <a :href="`/api/v1/gateway-invoices/${id}/pdf`" class="btn-ghost inline-flex items-center gap-2"><Download class="size-4" />Download PDF</a>
      </div>
    </div>
    <p v-if="error" class="card mt-6 p-6 text-sm text-muted">{{ error }}</p>
    <div v-else-if="!html" class="card mt-6 h-96 animate-pulse" />
    <div v-else class="mt-6 overflow-hidden rounded-xl border border-line bg-white p-4 sm:p-8">
      <iframe ref="frame" :srcdoc="html" sandbox="allow-same-origin" title="Invoice" class="block w-full border-0" :style="{ height: `${height}px` }" @load="fit" />
    </div>
  </div>
</template>
