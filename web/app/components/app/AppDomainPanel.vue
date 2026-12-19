<script setup lang="ts">
import type { Domain } from '~/utils/types'

const props = defineProps<{ domain: Domain, canManage: boolean }>()
const emit = defineEmits<{ updated: [Domain], removed: [string] }>()
const toast = useToast()
const busy = ref(false)
const showChecks = ref(false)
const checks = ref<any[] | null>(null)
const confirmRemove = ref(false)

const d = computed(() => props.domain)
const checking = computed(() => ['pending_dns', 'dns_mismatch', 'proxied_detected', 'caa_blocked'].includes(d.value.status))
const overLimit = computed(() => d.value.status === 'over_limit')
const failed = computed(() => ['dns_mismatch', 'proxied_detected', 'caa_blocked', 'acme_failed', 'expired_unverified'].includes(d.value.status))
const resolvers = computed(() => Object.entries(d.value.observed?.resolvers ?? {}))
const certificate = computed(() => {
  const c = d.value.observed?.certificate
  return c && c.issuer !== 'simulated' ? c : null
})

const simulateActions = [
  { action: 'correct_cname', label: 'Create the correct CNAME' },
  { action: 'wrong_cname', label: 'Create a wrong CNAME' },
  { action: 'cloudflare_proxy', label: 'Proxy it through Cloudflare' },
  { action: 'blocking_caa', label: 'Add a blocking CAA record' },
  { action: 'clear', label: 'Remove all records' },
] as const
const simulating = ref<string | null>(null)

async function simulate(action: string) {
  simulating.value = action
  try {
    const res = await api<{ data: Domain }>(`/api/v1/domains/${d.value.id}/simulate-dns`, { method: 'POST', body: { action } })
    emit('updated', res.data)
  } catch (e) {
    toast.bad(toApiError(e).message)
  } finally {
    simulating.value = null
  }
}

// While the certificate is being issued the result arrives in the background: poll briefly.
let poll: ReturnType<typeof setInterval> | null = null
function stopPolling() {
  if (poll) clearInterval(poll)
  poll = null
}
watch(() => d.value.status, (status) => {
  stopPolling()
  if (status !== 'issuing') return
  poll = setInterval(async () => {
    try {
      const res = await api<{ data: Domain }>(`/api/v1/domains/${d.value.id}`)
      if (res.data.status !== 'issuing') {
        emit('updated', res.data)
        if (res.data.status === 'active') toast.ok(`${res.data.host} is active`)
      }
    } catch { /* keep polling */ }
  }, 3000)
}, { immediate: true })
onBeforeUnmount(stopPolling)

const formatDate = (iso: string) => new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' })

async function verify() {
  busy.value = true
  try {
    const res = await api<{ data: Domain }>(`/api/v1/domains/${d.value.id}/verify`, { method: 'POST' })
    emit('updated', res.data)
    if (res.data.status === 'active') toast.ok(`${res.data.host} is active`)
  } catch (e) {
    toast.bad(toApiError(e).message)
  } finally {
    busy.value = false
  }
}

async function openChecks() {
  showChecks.value = true
  checks.value = (await api<{ data: any[] }>(`/api/v1/domains/${d.value.id}/checks`)).data
}

async function remove() {
  busy.value = true
  try {
    await api(`/api/v1/domains/${d.value.id}`, { method: 'DELETE' })
    emit('removed', d.value.id)
    toast.ok(`${d.value.host} removed`)
  } catch (e) {
    toast.bad(toApiError(e).message)
  } finally {
    busy.value = false
    confirmRemove.value = false
  }
}

/** "data" for data.example.com: most DNS panels want the label, not the full name. */
const recordLabel = (name: string) => name.split('.')[0] ?? name

const verdictTone: Record<string, string> = { match: 'text-ok', mismatch: 'text-bad', proxied: 'text-bad', missing: 'text-faint', error: 'text-warn' }
const verdictLabel: Record<string, string> = { match: 'matches', mismatch: 'wrong target', proxied: 'Cloudflare proxy', missing: 'no record', error: 'unreachable' }
</script>

<template>
  <div class="card overflow-hidden" :class="failed ? 'border-bad/30' : ''">
    <div class="flex flex-wrap items-center gap-3 px-5 py-4">
      <span class="mono min-w-0 flex-1 truncate text-[15px]">{{ d.host }}</span>
      <span v-if="d.kind === 'builtin'" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] text-muted ring-1 ring-line-2">built-in</span>
      <UiStatusBadge :status="d.status" />
    </div>

    <template v-if="d.kind === 'custom'">
      <!-- What's wrong, in words -->
      <div v-if="d.status_reason" class="border-t border-line px-5 py-3 text-sm" :class="failed ? 'bg-bad/5 text-fg' : overLimit ? 'bg-warn/5 text-fg' : 'text-muted'">
        {{ d.status_reason }}<template v-if="overLimit"> This domain receives no traffic until you upgrade or remove an older domain. Nothing is deleted.</template>
      </div>
      <div v-for="w in d.warnings" :key="w" class="border-t border-line bg-warn/5 px-5 py-2.5 text-xs text-warn">{{ w }}</div>

      <!-- Record to add -->
      <div v-if="d.status !== 'active' && d.records?.length" class="border-t border-line px-5 py-4">
        <p class="label">Add this record at your DNS provider</p>
        <div class="relative overflow-x-auto rounded-lg border border-line">
          <table class="w-full text-left text-sm">
            <thead class="bg-ink-2 text-xs text-faint">
              <tr><th class="px-3 py-2 font-medium">Type</th><th class="px-3 py-2 font-medium">Name</th><th class="px-3 py-2 font-medium">Value</th></tr>
            </thead>
            <tbody>
              <tr v-for="r in d.records.filter(r => r.recommended)" :key="r.type" class="border-t border-line">
                <td class="mono px-3 py-2 text-signal">{{ r.type }}</td>
                <td class="mono px-3 py-2"><span class="inline-flex items-center gap-1">{{ recordLabel(r.name) }} <UiCopy :value="recordLabel(r.name)" /></span></td>
                <td class="mono px-3 py-2"><span class="inline-flex items-center gap-1 break-all">{{ r.value }} <UiCopy :value="r.value" /></span></td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="mt-2 text-xs text-faint">Cloudflare users: set the record to <span class="text-muted">DNS only</span> (grey cloud), not proxied.</p>
      </div>

      <!-- What each resolver sees -->
      <div v-if="resolvers.length" class="border-t border-line px-5 py-4">
        <p class="label">What DNS returns right now</p>
        <ul class="space-y-1.5">
          <li v-for="[name, r] in resolvers" :key="name" class="flex flex-wrap items-baseline gap-x-3 gap-y-1 text-sm">
            <span class="w-24 shrink-0 capitalize text-muted">{{ name }}</span>
            <span class="mono min-w-0 flex-1 truncate text-xs">
              <template v-if="r.cname?.length">CNAME → {{ r.cname.join(', ') }}</template>
              <template v-if="r.a?.length"> A → {{ r.a.join(', ') }}</template>
              <template v-if="r.error">{{ r.error }}</template>
              <template v-if="!r.cname?.length && !r.a?.length && !r.error"><span class="text-faint">nothing</span></template>
            </span>
            <span class="text-xs" :class="verdictTone[r.verdict]">{{ verdictLabel[r.verdict] ?? r.verdict }}</span>
          </li>
        </ul>
        <p v-if="d.observed?.certificate?.issuer === 'simulated'" class="mt-3 text-xs text-faint">
          Certificate step is simulated in this environment: there is no tracking gateway yet.
        </p>
      </div>

      <!-- Certificate -->
      <div v-if="d.status === 'issuing'" class="flex items-center gap-2 border-t border-line px-5 py-3 text-sm text-muted">
        <UiSpinner /> Getting a certificate for {{ d.host }}…
      </div>
      <div v-else-if="d.status === 'active' && certificate" class="border-t border-line px-5 py-3 text-sm">
        <span class="text-muted">Certificate:</span> {{ certificate.issuer }}
        <template v-if="certificate.not_after"> · <span class="text-muted">expires</span> {{ formatDate(certificate.not_after) }}</template>
        <p v-if="certificate.renewal_error" class="mt-1 text-xs text-warn">
          The last renewal failed; the current certificate is still served. {{ certificate.renewal_error }}
        </p>
      </div>

      <!-- Local development: play the customer's DNS provider -->
      <div v-if="d.dns_simulated && canManage" class="border-t border-dashed border-line-2 bg-ink-2/40 px-5 py-4">
        <p class="label">Simulate DNS (local only)</p>
        <p class="mb-3 text-xs text-faint">Stands in for the customer's DNS provider. Each button replaces this host's records, then checks again.</p>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="s in simulateActions"
            :key="s.action"
            class="btn-ghost px-3 py-1.5 text-xs"
            :disabled="simulating !== null"
            @click="simulate(s.action)"
          >
            <UiSpinner v-if="simulating === s.action" /> {{ s.label }}
          </button>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 border-t border-line bg-ink-2/50 px-5 py-3 text-xs text-faint">
        <span v-if="d.status === 'active'">Verified {{ timeAgo(d.verified_at) }}</span>
        <span v-else-if="checking && d.next_check_at">Checked {{ timeAgo(d.last_checked_at) }} · next automatic check {{ timeAgo(d.next_check_at) }}</span>
        <span v-else>Checked {{ timeAgo(d.last_checked_at) }}</span>
        <span class="flex-1" />
        <button class="rounded-md px-2 py-1 hover:bg-surface-2 hover:text-fg" @click="openChecks">History</button>
        <template v-if="canManage">
          <button v-if="d.status !== 'active' && d.status !== 'issuing'" class="btn-ghost px-3 py-1.5 text-xs" :disabled="busy" @click="verify">
            <UiSpinner v-if="busy" /> Check now
          </button>
          <button class="rounded-md px-2 py-1 text-bad/80 hover:bg-bad/10 hover:text-bad" @click="confirmRemove = true">Remove</button>
        </template>
      </div>
    </template>

    <UiModal v-model="showChecks" :title="`DNS checks · ${d.host}`" wide>
      <div v-if="!checks" class="grid place-items-center py-8 text-muted"><UiSpinner /></div>
      <p v-else-if="!checks.length" class="text-sm text-muted">No checks yet.</p>
      <div v-else class="max-h-[60vh] overflow-auto">
        <table class="w-full text-left text-xs">
          <thead class="sticky top-0 bg-surface text-faint"><tr><th class="py-2 pr-3 font-medium">When</th><th class="py-2 pr-3 font-medium">Resolver</th><th class="py-2 pr-3 font-medium">Query</th><th class="py-2 font-medium">Answer</th></tr></thead>
          <tbody>
            <tr v-for="c in checks" :key="c.id" class="border-t border-line">
              <td class="py-2 pr-3 text-muted">{{ timeAgo(c.checked_at) }}</td>
              <td class="py-2 pr-3 capitalize">{{ c.resolver }}</td>
              <td class="mono py-2 pr-3">{{ c.rrtype }}</td>
              <td class="mono py-2" :class="c.ok ? 'text-ok' : 'text-muted'">
                {{ c.answer?.records?.map((r: any) => `${r.type} ${r.data}`).join(', ') || c.answer?.status || c.error }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </UiModal>

    <UiModal v-model="confirmRemove" title="Remove domain?">
      <p class="text-sm text-muted">Tracking requests to <span class="mono text-fg">{{ d.host }}</span> will stop being accepted. You can add it again later.</p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn-ghost" @click="confirmRemove = false">Cancel</button>
        <button class="btn-danger" :disabled="busy" @click="remove">Remove domain</button>
      </div>
    </UiModal>
  </div>
</template>
