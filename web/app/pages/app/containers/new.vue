<script setup lang="ts">
import type { Container, Region } from '~/utils/types'
import { normalizeSite } from '~/utils/landing/site'
import { intentSummary, payPath } from '~/utils/plan-intent'
import { catalogFromApi, type ApiPlan, type CatalogPrices } from '~/data/landing/plans'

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
const keySaved = ref(false)
const created = ref<Container | null>(null)
/** The plan's container limit was reached: offer the upgrade on Billing. */
const atLimit = ref(false)

// A plan picked on the pricing table: name it here, then go straight to paying for it once the container exists.
const intent = computed(() => auth.user?.intended_plan ?? null)
// Signed up with a plan and not verified yet: may make this container to pay for it; it goes live once paid.
const payFirst = computed(() => !!(auth.user?.needs_verification && intent.value))
const blocked = computed(() => !!auth.user?.needs_verification && !payFirst.value)
const catalog = ref<CatalogPrices>()
const chosen = computed(() => (intent.value ? intentSummary(intent.value, catalog.value) : null))
const next = computed(() => created.value
  ? (intent.value ? payPath(intent.value) : `/app/containers/${created.value.id}`)
  : '/app')

// After create, the tagging server takes a minute to start: poll until it's running
// (or failed), for at most 2 minutes, so the page never claims "ready" too early.
let poll: ReturnType<typeof setInterval> | undefined
const waitingTooLong = ref(false)
function watchStatus(containerId: string) {
  clearInterval(poll)
  const started = Date.now()
  poll = setInterval(async () => {
    if (Date.now() - started > 120_000) {
      waitingTooLong.value = true
      return clearInterval(poll)
    }
    try {
      created.value = (await api<{ data: Container }>(`/api/v1/containers/${containerId}`)).data
    } catch { /* keep the last known state and retry */ }
    if (created.value && created.value.status !== 'provisioning') clearInterval(poll)
  }, 3000)
}
onBeforeUnmount(() => clearInterval(poll))
const starting = computed(() => created.value?.status === 'provisioning')
const running = computed(() => created.value?.status === 'running')

onMounted(async () => {
  const prefill = typeof route.query.site === 'string' ? normalizeSite(route.query.site) : null
  if (prefill?.ok) form.name ||= prefill.site
  if (intent.value) {
    $fetch<{ data: ApiPlan[] }>('/api/v1/plans')
      .then(r => { catalog.value = catalogFromApi(r.data) })
      .catch(() => {}) // keep the list price
  }
  regions.value = (await api<{ data: Region[] }>('/api/v1/regions')).data
  form.region = regions.value[0]?.code ?? ''
})

async function submit() {
  if (!auth.workspace) return
  busy.value = true
  errors.value = {}
  atLimit.value = false
  try {
    const res = await api<{ data: Container, api_key: string }>(`/api/v1/workspaces/${auth.workspace.id}/containers`, {
      method: 'POST',
      body: { name: form.name, region: form.region, gtm_config: payFirst.value ? null : form.gtm_config.trim() || null },
    })
    created.value = res.data
    apiKey.value = res.api_key
    toast.ok('Container created')
    if (res.data.status === 'provisioning') watchStatus(res.data.id)
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    atLimit.value = (e as { data?: { code?: string } })?.data?.code === 'container_limit'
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

    <!-- Created: show the API key once, and the real status while the server starts -->
    <div v-if="created" class="card mt-8 p-6">
      <div class="flex items-center gap-3">
        <UiStatusBadge :status="created.status" />
        <h2 class="font-display text-lg font-semibold">
          <template v-if="running">{{ created.name }} is ready</template>
          <template v-else-if="starting">{{ created.name }} is starting…</template>
          <template v-else-if="created.status === 'error'">{{ created.name }} could not start</template>
          <template v-else>{{ created.name }} is created</template>
        </h2>
        <UiSpinner v-if="starting && !waitingTooLong" />
      </div>
      <p v-if="starting" class="mt-2 text-sm text-muted">
        Your tagging server usually starts within a minute.
        <template v-if="waitingTooLong">It's taking longer than usual; the container page keeps checking.</template>
      </p>
      <p v-else-if="created.status === 'error'" class="mt-2 text-sm text-bad">{{ created.status_reason ?? 'The tagging server did not start.' }} You can fix the config on the container page.</p>
      <p v-else-if="created.status === 'awaiting_config'" class="mt-2 text-sm text-muted">It starts once you add your GTM server container config on the next page.</p>

      <p class="mt-4 text-sm text-muted">Built-in URL<template v-if="running">, live now</template>:</p>
      <div class="mt-1.5 flex items-center gap-2 rounded-lg border border-line bg-ink-2 px-3 py-2">
        <span class="mono min-w-0 flex-1 truncate text-sm text-server">{{ created.builtin_url }}</span>
        <UiCopy :value="created.builtin_url" />
      </div>

      <p class="mt-5 text-sm text-muted">Container API key, for the Trackr BD WordPress plugin:</p>
      <AppKeyReveal v-model:saved="keySaved" :api-key="apiKey" :public-id="created.public_id" class="mt-1.5" />

      <NuxtLink v-if="keySaved" :to="next" class="btn-primary mt-6">{{ intent ? 'Continue to payment →' : 'Go to container →' }}</NuxtLink>
      <button v-else class="btn-primary mt-6" disabled title="Save the API key first">{{ intent ? 'Continue to payment →' : 'Go to container →' }}</button>
    </div>

    <form v-else class="mt-8 space-y-6" @submit.prevent="submit">
      <p v-if="chosen" class="rounded-xl border border-signal/40 bg-signal/5 px-4 py-3 text-sm" data-testid="chosen-plan">
        You chose <strong>{{ chosen }}</strong>. You'll pay right after this step.
      </p>
      <div class="card space-y-5 p-6">
        <UiField id="name" label="Name" :error="errors.name" hint="Usually the website, e.g. “ironflue.com production”.">
          <input id="name" v-model="form.name" class="input" maxlength="80" required autofocus>
        </UiField>
        <NuxtLink v-if="atLimit && auth.canManageBilling" :to="{ path: '/app/billing', query: { upgrade: '1' } }" class="btn-primary inline-block text-sm" data-testid="container-limit-upgrade">See plans</NuxtLink>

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
              <span v-if="r.code === 'global'" class="mt-1 block text-xs font-medium text-signal">Recommended for Bangladesh &amp; Asia</span>
            </label>
          </div>
          <p v-if="errors.region" class="mt-1.5 text-xs text-bad">{{ errors.region[0] }}</p>
          <p v-else class="mt-1.5 text-xs text-faint">Pick the region closest to most visitors. It can't be changed later.</p>
        </fieldset>
      </div>

      <div v-if="!payFirst" class="card space-y-3 p-6">
        <UiField id="cfg" label="GTM config string (optional)" :error="errors.gtm_config"
                 hint="GTM → your server container → Admin → Container settings → Container config. You can add it later.">
          <textarea id="cfg" v-model="form.gtm_config" rows="3" class="input mono text-xs" placeholder="aWQ9R1RNLVhYWFhYWFgmZW52PTEmYXV0aD0uLi4=" />
        </UiField>
      </div>

      <p v-if="blocked" class="text-right text-xs text-muted">Verify your email address to create containers.</p>
      <div class="flex justify-end gap-2">
        <NuxtLink to="/app" class="btn-ghost">Cancel</NuxtLink>
        <button class="btn-primary" :disabled="busy || !form.region || blocked"><UiSpinner v-if="busy" /> Create container</button>
      </div>
    </form>
  </div>
</template>
