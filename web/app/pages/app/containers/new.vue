<script setup lang="ts">
import type { Container, Region } from '~/utils/types'
import { normalizeSite } from '~/utils/landing/site'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'New container · Trackr' })

const auth = useAuth()
const route = useRoute()
const toast = useToast()
const regions = ref<Region[]>([])
const form = reactive({ name: '', region: '', gtm_config: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)
const apiKey = ref('')
const created = ref<Container | null>(null)

onMounted(async () => {
  const prefill = typeof route.query.site === 'string' ? normalizeSite(route.query.site) : null
  if (prefill?.ok) form.name ||= prefill.site
  regions.value = (await api<{ data: Region[] }>('/api/v1/regions')).data
  form.region = regions.value[0]?.code ?? ''
})

async function submit() {
  if (!auth.workspace) return
  busy.value = true
  errors.value = {}
  try {
    const res = await api<{ data: Container, api_key: string }>(`/api/v1/workspaces/${auth.workspace.id}/containers`, {
      method: 'POST',
      body: { name: form.name, region: form.region, gtm_config: form.gtm_config.trim() || null },
    })
    created.value = res.data
    apiKey.value = res.api_key
    toast.ok('Container created')
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) toast.bad(err.message)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="mx-auto max-w-2xl">
    <NuxtLink to="/app" class="text-xs text-muted hover:text-fg">← Containers</NuxtLink>
    <h1 class="mt-2 page-title">New container</h1>

    <!-- Created: show the API key once -->
    <div v-if="created" class="card mt-8 p-6">
      <div class="flex items-center gap-3">
        <UiStatusBadge :status="created.status" />
        <h2 class="font-display text-lg font-semibold">{{ created.name }} is ready</h2>
      </div>
      <p class="mt-3 text-sm text-muted">Built-in URL, live now:</p>
      <div class="mt-1.5 flex items-center gap-2 rounded-lg border border-line bg-ink-2 px-3 py-2">
        <span class="mono min-w-0 flex-1 truncate text-sm text-server">{{ created.builtin_url }}</span>
        <UiCopy :value="created.builtin_url" />
      </div>
      <p class="mt-5 text-sm text-muted">Container API key, for CMS plugins. <strong class="text-warn">It is shown only once.</strong></p>
      <div class="mt-1.5 flex items-center gap-2 rounded-lg border border-warn/30 bg-warn/5 px-3 py-2">
        <span class="mono min-w-0 flex-1 truncate text-sm">{{ apiKey }}</span>
        <UiCopy :value="apiKey" label="Copy" />
      </div>
      <NuxtLink :to="`/app/containers/${created.id}`" class="btn-primary mt-6">Continue to setup →</NuxtLink>
    </div>

    <form v-else class="mt-8 space-y-6" @submit.prevent="submit">
      <div class="card space-y-5 p-6">
        <UiField id="name" label="Name" :error="errors.name" hint="Usually the website, e.g. “ironflue.com production”.">
          <input id="name" v-model="form.name" class="input" maxlength="80" required autofocus>
        </UiField>

        <fieldset>
          <legend class="label">Region</legend>
          <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
            <label
              v-for="r in regions" :key="r.code"
              class="cursor-pointer rounded-lg border p-3 transition"
              :class="form.region === r.code ? 'border-signal bg-signal/5' : 'border-line-2 hover:border-faint'"
            >
              <input v-model="form.region" type="radio" name="region" :value="r.code" class="sr-only">
              <span class="block text-sm font-medium">{{ r.name }}</span>
              <span class="block text-xs text-faint">{{ r.location }}</span>
              <span v-if="r.code === 'global'" class="mt-1 block text-xs text-muted">Best if your visitors are spread across countries.</span>
            </label>
          </div>
          <p v-if="errors.region" class="mt-1.5 text-xs text-bad">{{ errors.region[0] }}</p>
          <p v-else class="mt-1.5 text-xs text-faint">Pick the region closest to most visitors. It can't be changed later.</p>
        </fieldset>
      </div>

      <div class="card space-y-3 p-6">
        <UiField id="cfg" label="GTM config string (optional)" :error="errors.gtm_config"
                 hint="GTM → your server container → Admin → Container settings → Container config. You can add it later.">
          <textarea id="cfg" v-model="form.gtm_config" rows="3" class="input mono text-xs" placeholder="aWQ9R1RNLVhYWFhYWFgmZW52PTEmYXV0aD0uLi4=" />
        </UiField>
      </div>

      <p v-if="auth.user?.needs_verification" class="text-right text-xs text-muted">Verify your email address to create containers.</p>
      <div class="flex justify-end gap-2">
        <NuxtLink to="/app" class="btn-ghost">Cancel</NuxtLink>
        <button class="btn-primary" :disabled="busy || !form.region || auth.user?.needs_verification"><UiSpinner v-if="busy" /> Create container</button>
      </div>
    </form>
  </div>
</template>
