<script setup lang="ts">
import type { Container, Domain } from '~/utils/types'
import { type ManualStep, setupSteps } from '~/utils/setup-steps'
import { awaitingDns, moveInFlight, moveMessage, regionRetired } from '~/utils/container-moves'
import { fmtCount } from '~/utils/usage-charts'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })

const route = useRoute()
const auth = useAuth()
const toast = useToast()
const id = route.params.id as string
// The plan is the account's: old links that opened a container's plan picker go to Billing.
if (route.query.upgrade) await navigateTo({ path: '/app/billing', query: { upgrade: route.query.upgrade, interval: route.query.interval, currency: route.query.currency, payment: route.query.payment } }, { replace: true })
const container = ref<Container | null>(null)
const loadError = ref('')

useSeoMeta({ title: () => `${container.value?.name ?? 'Container'} · Trackr` })

// Only the newest load counts, and none that was sent before a save: it would undo what the save changed.
let latest = 0
async function load() {
  const mine = ++latest
  try {
    const { data } = await api<{ data: Container }>(`/api/v1/containers/${id}`)
    if (mine === latest) container.value = data
  } catch (e) {
    if (mine === latest) loadError.value = toApiError(e).message
  }
}
/** Takes a save's answer. One that came without the domains knows only the built-in server URL: keep ours. */
function merge(saved: Container) {
  latest++
  const { server_url: _builtin, ...rest } = saved
  container.value = { ...container.value!, ...(saved.domains ? saved : rest) }
}
onMounted(async () => {
  await load()
  // A link to a part of this page (#settings): the part exists only now.
  if (!route.hash) return
  await nextTick()
  document.getElementById(route.hash.slice(1))?.scrollIntoView()
})

// Keep polling while a domain is still being verified, or the container is provisioning or moving.
const pending = computed(() =>
  container.value?.status === 'provisioning'
  || (container.value?.move && container.value.move.status !== 'failed')
  || container.value?.domains?.some(d => ['pending_dns', 'dns_mismatch', 'proxied_detected', 'caa_blocked', 'issuing'].includes(d.status)))
let timer: ReturnType<typeof setInterval> | undefined
watch(pending, (p) => {
  clearInterval(timer)
  if (p) timer = setInterval(load, 15000)
}, { immediate: true })
onBeforeUnmount(() => clearInterval(timer))

const customDomains = computed(() => container.value?.domains?.filter(d => d.kind === 'custom') ?? [])
const builtin = computed(() => container.value?.domains?.find(d => d.kind === 'builtin'))
// The API decides scheme and port (https in production, http://…:8780 on the local gateway).
const serverUrl = computed(() => container.value?.server_url ?? '')
const canAddDomain = computed(() => auth.canManageInfra && customDomains.value.length < domainLimit.value)
const domainLimit = computed(() => container.value?.limits?.domains ?? container.value?.plan?.domain_limit ?? 0)
// Where the domain limit comes from, for the labels: this container's own (an admin set it) or its plan.
const limitSource = computed(() => (container.value?.limits?.custom ? 'this container' : container.value?.plan?.name))

function onDomainUpdated(d: Domain) {
  const list = container.value?.domains
  if (!list) return
  const i = list.findIndex(x => x.id === d.id)
  if (i >= 0) list[i] = d
  else list.push(d)
}
function onDomainRemoved(domainId: string) {
  if (container.value?.domains) container.value.domains = container.value.domains.filter(d => d.id !== domainId)
  // Over the domain limit, a removal can reconnect other domains: refresh them.
  if (container.value?.domains_grace_until) load()
}

// --- add domain
const showAdd = ref(false)
const hostInput = ref<HTMLInputElement>()
watch(showAdd, async (v) => { if (v) { await nextTick(); hostInput.value?.focus() } })
const newHost = ref('')
const addErrors = ref<Record<string, string[]>>({})
const adding = ref(false)
async function addDomain() {
  adding.value = true
  addErrors.value = {}
  try {
    const res = await api<{ data: Domain }>(`/api/v1/containers/${id}/domains`, { method: 'POST', body: { host: newHost.value } })
    await load()
    const fresh = container.value?.domains?.find(d => d.id === res.data.id)
    if (fresh) fresh.warnings = res.data.warnings
    showAdd.value = false
    newHost.value = ''
    toast.ok(res.data.status === 'active' ? `${res.data.host} verified on the first check` : `${res.data.host} added. Now add the DNS record.`)
  } catch (e) {
    const err = toApiError(e)
    addErrors.value = Object.keys(err.errors).length ? err.errors : { host: [err.message] }
  } finally {
    adding.value = false
  }
}

// --- config
const showConfig = ref(false)
const configValue = ref('')
const configErrors = ref<Record<string, string[]>>({})
const savingConfig = ref(false)
async function saveConfig() {
  savingConfig.value = true
  configErrors.value = {}
  try {
    merge((await api<{ data: Container }>(`/api/v1/containers/${id}/config`, { method: 'PUT', body: { gtm_config: configValue.value.trim() } })).data)
    showConfig.value = false
    configValue.value = ''
    toast.ok('Config saved. Deploying…')
    await load()
  } catch (e) {
    configErrors.value = toApiError(e).errors
  } finally {
    savingConfig.value = false
  }
}

// --- api key / rename / delete
const newKey = ref('')
const keySaved = ref(false)
const showRotate = ref(false)
async function rotateKey() {
  showRotate.value = false
  try {
    const res = await api<{ api_key: string, api_key_hint: string }>(`/api/v1/containers/${id}/api-key`, { method: 'POST' })
    newKey.value = res.api_key
    keySaved.value = false
    if (container.value) container.value.api_key_hint = res.api_key_hint
  } catch (e) { toast.bad(toApiError(e).message) }
}

const showDelete = ref(false)
const deleteConfirm = ref('')
async function destroy() {
  try {
    await api(`/api/v1/containers/${id}`, { method: 'DELETE' })
    toast.ok('Container deleted')
    await navigateTo('/app')
  } catch (e) { toast.bad(toApiError(e).message) }
}

// --- setup checklist: automatic steps tick from state, manual ones are saved per container
const steps = computed(() => container.value ? setupSteps(container.value) : [])
const doneCount = computed(() => steps.value.filter(s => s.done).length)
async function toggleStep(step: ManualStep, done: boolean) {
  const before = container.value?.setup_progress ?? {}
  if (container.value) container.value.setup_progress = { ...before, [step]: done }
  try {
    await api(`/api/v1/containers/${id}/setup`, { method: 'PATCH', body: { step, done } })
  } catch (e) {
    if (container.value) container.value.setup_progress = before
    toast.bad(toApiError(e).message)
  }
}
</script>

<template>
  <div>
    <NuxtLink to="/app" class="text-xs text-muted hover:text-fg">← Containers</NuxtLink>

    <p v-if="loadError" class="mt-6 text-sm text-bad">{{ loadError }}</p>
    <div v-else-if="!container" class="mt-6 space-y-4"><div class="card h-28 animate-pulse" /><div class="card h-64 animate-pulse" /></div>

    <template v-else>
      <div class="mt-2 flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
          <h1 class="truncate page-title">{{ container.name }}</h1>
          <p class="mono mt-1 text-xs text-faint">{{ container.public_id }} · <template v-if="regionRetired(container)">{{ container.region?.name }} (retired region) · </template>{{ container.plan?.name }} plan</p>
        </div>
        <UiStatusBadge :status="container.status" class="mt-2" />
      </div>

      <div v-if="container.runtime_simulated || container.certificates_simulated" class="mt-5 flex gap-3 rounded-xl border border-server/25 bg-server/5 px-4 py-3 text-sm">
        <svg viewBox="0 0 24 24" class="mt-0.5 h-4 w-4 shrink-0 text-server" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" /><path d="M12 8h.01M11 12h1v4h1" /></svg>
        <p v-if="container.runtime_simulated" class="text-muted"><span class="text-fg">Development environment.</span> Containers are marked running and certificates issued without a real tracking gateway. DNS checks are real.</p>
        <p v-else class="text-muted"><span class="text-fg">Real runtime: Docker on this machine.</span> Your tagging server runs Google's image behind the local gateway. Certificates are simulated, so custom domains are not served over HTTPS yet.</p>
      </div>

      <div v-if="container.move" class="mt-5 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm" :class="container.move.status === 'failed' ? 'border-bad/30 bg-bad/5' : 'border-warn/30 bg-warn/5'" role="status" data-testid="move-notice">
        <UiSpinner v-if="moveInFlight(container)" class="mt-0.5 shrink-0 text-muted" />
        <p>
          {{ moveMessage(container.move) }}
          <template v-if="awaitingDns(container)">The record to change is under <a href="#domains-h" class="font-medium text-signal underline underline-offset-2">Domains</a> below.</template>
        </p>
      </div>

      <!-- Setup checklist -->
      <section aria-labelledby="setup-h" class="card mt-6 p-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="setup-h" class="font-display font-semibold">Setup</h2>
          <span class="text-xs text-faint">{{ doneCount }} of {{ steps.length }} done · steps with a box are yours to tick</span>
        </div>
        <ol class="mt-3 grid gap-x-6 gap-y-1 md:grid-cols-2">
          <li v-for="(s, i) in steps" :key="s.key" class="flex items-center gap-3 rounded-lg px-1 py-1.5">
            <label v-if="!s.auto && auth.canManageInfra" class="grid h-6 w-6 shrink-0 cursor-pointer place-items-center" :title="s.done ? 'Mark as not done' : 'Mark as done'">
              <input type="checkbox" class="peer sr-only" :checked="s.done" :aria-label="`${s.title}: done`" @change="toggleStep(s.key as ManualStep, ($event.target as HTMLInputElement).checked)">
              <span class="grid h-6 w-6 place-items-center rounded-md text-[11px] font-bold ring-1 peer-focus-visible:ring-2 peer-focus-visible:ring-signal" :class="s.done ? 'bg-signal text-ink ring-signal' : 'bg-surface-2 text-muted ring-line-2'">
                <svg v-if="s.done" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3.5"><path d="m5 12 5 5L20 7" /></svg>
              </span>
            </label>
            <span v-else class="grid h-6 w-6 shrink-0 place-items-center rounded-full text-[11px] font-bold" :class="s.done ? 'bg-signal text-ink' : 'bg-surface-2 text-muted ring-1 ring-line-2'">
              <svg v-if="s.done" viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="3.5"><path d="m5 12 5 5L20 7" /></svg>
              <template v-else>{{ i + 1 }}</template>
            </span>
            <span class="min-w-0 flex-1 text-sm" :class="s.done ? 'text-muted' : 'text-fg'">{{ s.title }}</span>
            <a :href="s.docs" target="_blank" rel="noopener" class="shrink-0 text-xs text-muted underline-offset-2 hover:text-signal hover:underline">How?</a>
          </li>
        </ol>
      </section>

      <AppEventCharts :workspace-id="container.workspace_id" :container-id="id" class="mt-8" />

      <div class="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1fr)_320px]">
        <!-- Domains -->
        <section aria-labelledby="domains-h" class="min-w-0">
          <div class="flex items-center justify-between">
            <h2 id="domains-h" class="scroll-mt-24 font-display text-xl font-semibold">Domains</h2>
            <span class="text-xs text-faint">{{ customDomains.length }} / {{ domainLimit }} custom on {{ limitSource }}</span>
          </div>
          <div class="mt-4 space-y-3">
            <div v-if="container.domains_grace_until" class="rounded-lg border border-warn/30 bg-warn/5 px-4 py-3 text-sm">
              This container has more custom domains than {{ limitSource }} includes ({{ domainLimit }}).
              <template v-if="new Date(container.domains_grace_until) > new Date()">All keep working until {{ fmtDate(container.domains_grace_until) }}; after that only the oldest {{ domainLimit }} stay connected.</template>
              <template v-else>Only the oldest {{ domainLimit }} are connected.</template>
              Upgrade or remove domains to change this.
            </div>
            <AppDomainPanel v-for="d in customDomains" :key="d.id" :domain="d" :can-manage="auth.canManageInfra" @updated="onDomainUpdated" @removed="onDomainRemoved" />

            <form v-if="showAdd" class="card space-y-3 p-5" @submit.prevent="addDomain">
              <UiField id="host" label="Subdomain of your website" :error="addErrors.host" hint="Pick a neutral name like data. or sst. Ad blockers target names like tracking. and gtm.">
                <input id="host" ref="hostInput" v-model="newHost" class="input mono" placeholder="data.yoursite.com" required>
              </UiField>
              <div class="flex justify-end gap-2">
                <button type="button" class="btn-ghost" @click="showAdd = false">Cancel</button>
                <button class="btn-primary" :disabled="adding"><UiSpinner v-if="adding" /> Add and check DNS</button>
              </div>
            </form>
            <button v-else-if="canAddDomain" class="flex w-full items-center justify-center gap-2 rounded-[14px] border border-dashed border-line-2 px-5 py-5 text-sm text-muted transition hover:border-signal hover:text-signal" @click="showAdd = true">
              + Add custom domain
            </button>
            <p v-else-if="auth.canManageInfra && customDomains.length" class="text-xs text-faint">The domain limit is reached.</p>

            <AppDomainPanel v-if="builtin" :domain="builtin" :can-manage="false" />
          </div>

          <AppGtmSnippet v-if="serverUrl" :container="container" :server-url="serverUrl" :can-manage="auth.canManageInfra" class="mt-10" @saved="merge" />

          <AppRequestsPanel :container-id="id" class="mt-10" />
        </section>

        <!-- Side: config + keys -->
        <aside id="settings" class="scroll-mt-24 space-y-4" aria-label="Settings">
          <div class="card p-5" data-testid="container-plan">
            <div class="flex items-baseline justify-between gap-2">
              <h2 class="font-display font-semibold">Plan</h2>
              <span class="text-xs text-faint">Your account</span>
            </div>
            <p class="mt-2 text-lg font-semibold text-signal">{{ container.plan?.name }}</p>
            <p class="mt-1 text-xs text-muted">One plan covers all your containers; they share its monthly requests.</p>
            <AppUsageMeter v-if="container.usage" class="mt-3" :usage="container.usage" />
            <p v-if="container.usage?.container_requests !== undefined" class="mt-2 text-xs text-muted">
              This container: <span class="mono text-fg">{{ fmtCount(container.usage.container_requests) }}</span> requests
            </p>
            <NuxtLink v-if="auth.canManageBilling" to="/app/billing" class="btn-ghost mt-4 block w-full text-center">
              {{ container.plan?.code === 'free' ? 'Upgrade on Billing' : 'Manage plan' }}
            </NuxtLink>
          </div>

          <div class="card p-5">
            <h2 class="font-display font-semibold">GTM server container</h2>
            <p v-if="container.gtm_container_id" class="mono mt-2 text-lg text-signal">{{ container.gtm_container_id }}</p>
            <p v-else class="mt-2 text-sm text-muted">No config yet. The container waits for it; your domain can verify meanwhile.</p>
            <p v-if="container.status_reason" class="mt-2 text-xs text-bad">{{ container.status_reason }}</p>
            <button v-if="auth.canManageInfra" class="btn-ghost mt-4 w-full" @click="showConfig = true">
              {{ container.has_config ? 'Replace config' : 'Add config string' }}
            </button>
          </div>

          <div class="card p-5">
            <h2 class="font-display font-semibold">Server container URL</h2>
            <p class="mt-1 text-xs text-muted">In GTM, open your <span class="text-fg">server</span> container: <span class="text-fg">Admin → Container Settings → Server container URLs → Add URL</span>, then paste:</p>
            <div class="mt-3 flex items-center gap-1 rounded-lg border border-line bg-ink-2 px-3 py-2">
              <span class="mono min-w-0 flex-1 truncate text-xs text-server">
                {{ serverUrl }}
              </span>
              <UiCopy :value="serverUrl" />
            </div>
            <p v-if="!customDomains.some(d => d.status === 'active')" class="mt-2 text-xs text-faint">This is the built-in URL. Once your own subdomain is active, this changes to it: update GTM then.</p>
          </div>

          <AppGeoHeaders :container="container" :can-manage="auth.canManageInfra" @saved="merge" />

          <div class="card p-5">
            <h2 class="font-display font-semibold">Container API key</h2>
            <p class="mt-1 text-xs text-muted">For the Trackr BD WordPress plugin: paste it in the plugin's Connect box and it fills in your server URL.</p>
            <div class="mt-4 space-y-2">
              <a href="/downloads/trackr-bd.zip" class="btn-ghost w-full" download>
                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14" /></svg>
                WordPress plugin
              </a>
              <a href="/downloads/trackr-webhook-client.tpl" class="btn-primary w-full" download data-testid="template-download">
                <svg aria-hidden="true" viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 19h14" /></svg>
                Server GTM template
              </a>
            </div>
            <p class="mt-2 text-xs text-faint">Import the template in your server container so it can receive the plugin's orders and refunds.</p>
            <p class="mono mt-3 text-sm">{{ container.api_key_hint ?? '—' }}</p>
            <AppKeyReveal v-if="newKey" v-model:saved="keySaved" :api-key="newKey" :public-id="container.public_id" class="mt-3" />
            <button v-if="newKey && keySaved" class="btn-ghost mt-3 w-full text-xs" @click="newKey = ''">Hide key</button>
            <button v-else-if="auth.canManageInfra && !newKey" class="btn-ghost mt-4 w-full text-xs" @click="showRotate = true">Make a new key</button>
          </div>

          <button v-if="auth.canManageInfra" class="w-full rounded-lg px-3 py-2 text-left text-xs text-bad/80 hover:bg-bad/10 hover:text-bad" @click="showDelete = true">
            Delete container…
          </button>
        </aside>
      </div>

      <UiModal v-model="showConfig" title="GTM config string" wide>
        <form class="space-y-4" @submit.prevent="saveConfig">
          <ol class="space-y-1 text-sm text-muted">
            <li>1. Open your <span class="text-fg">server</span> container in Google Tag Manager.</li>
            <li>2. Admin → Container settings → Manually provision tagging server.</li>
            <li>3. Copy the <span class="text-fg">Container config</span> value and paste it here.</li>
          </ol>
          <UiField id="config" label="Container config" :error="configErrors.gtm_config">
            <textarea id="config" v-model="configValue" rows="4" class="input mono text-xs" required autofocus />
          </UiField>
          <div class="flex justify-end gap-2">
            <button type="button" class="btn-ghost" @click="showConfig = false">Cancel</button>
            <button class="btn-primary" :disabled="savingConfig"><UiSpinner v-if="savingConfig" /> Save and deploy</button>
          </div>
        </form>
      </UiModal>

      <UiModal v-model="showRotate" title="Make a new API key?">
        <p class="text-sm text-muted">The current key stops working at once. Any site using it (like the WordPress plugin) disconnects until you paste the new key there.</p>
        <div class="mt-6 flex justify-end gap-2">
          <button class="btn-ghost" @click="showRotate = false">Cancel</button>
          <button class="btn-primary" @click="rotateKey">Make a new key</button>
        </div>
      </UiModal>

      <UiModal v-model="showDelete" title="Delete container">
        <p class="text-sm text-muted">This stops tracking for every domain on <span class="text-fg">{{ container.name }}</span>. Type the container id <span class="mono text-fg">{{ container.public_id }}</span> to confirm.</p>
        <p class="mt-2 text-sm text-muted">Billing for this container stops now. The rest of this period is not refunded.</p>
        <input v-model="deleteConfirm" class="input mono mt-4" :placeholder="container.public_id" aria-label="Container id">
        <div class="mt-6 flex justify-end gap-2">
          <button class="btn-ghost" @click="showDelete = false">Cancel</button>
          <button class="btn-danger" :disabled="deleteConfirm !== container.public_id" @click="destroy">Delete container</button>
        </div>
      </UiModal>
    </template>
  </div>
</template>
