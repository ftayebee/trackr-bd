<script setup lang="ts">
import type { AuditEntry } from '~/utils/types'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'Activity · Trackr' })

const auth = useAuth()
const entries = ref<AuditEntry[] | null>(null)
const error = ref('')

watch(() => auth.workspace?.id, async (id) => {
  if (!id) return
  entries.value = null
  error.value = ''
  try {
    entries.value = (await api<{ data: AuditEntry[] }>(`/api/v1/workspaces/${id}/audit-logs`)).data
  } catch (e) {
    const err = toApiError(e)
    error.value = err.status === 403 ? 'Only owners and admins can see the activity log.' : err.message
  }
}, { immediate: true })

const labels: Record<string, string> = {
  'workspace.created': 'created the workspace',
  'workspace.renamed': 'renamed the workspace',
  'member.invited': 'invited',
  'member.invitation_revoked': 'revoked the invitation for',
  'member.joined': 'joined as',
  'member.left': 'left the workspace',
  'member.removed': 'removed a member',
  'member.role_changed': 'changed a role',
  'container.created': 'created container',
  'container.renamed': 'renamed container',
  'container.config_updated': 'updated the GTM config',
  'container.api_key_rotated': 'rotated a container API key',
  'container.deleted': 'deleted container',
  'container.paused': 'paused container',
  'container.resumed': 'resumed container',
  'container.region_change_started': 'started moving container',
  'container.region_changed': 'moved container',
  'container.region_change_failed': 'could not move container',
  'container.geo_headers_enabled': 'turned on GEO headers for',
  'container.geo_headers_disabled': 'turned off GEO headers for',
  'domain.added': 'added domain',
  'domain.removed': 'removed domain',
  // Logged by the system: read as "System confirmed HTTPS for verified domain data.shop.com".
  'domain.active': 'confirmed HTTPS for verified domain',
  'domain.certificate_failed': 'could not get an HTTPS certificate for',
  'container.config_set': 'set the GTM config',
}
function detail(e: AuditEntry) {
  const p = e.properties ?? {}
  const change = p.to ? `${p.from} → ${p.to}` : ''
  // A region change names its container and both regions: "Main shop (eu → global)".
  if (p.name && change) return `${p.name} (${change})`
  return p.host ?? p.email ?? p.name ?? p.gtm_container_id ?? (change || (p.role ?? ''))
}
</script>

<template>
  <div>
    <p class="label">{{ auth.workspace?.name }}</p>
    <h1 class="page-title">Activity</h1>
    <p class="mt-1 text-sm text-muted">Who changed what in this workspace.</p>

    <p v-if="error" class="mt-8 text-sm text-muted">{{ error }}</p>
    <div v-else-if="!entries" class="card mt-8 h-48 animate-pulse" />
    <p v-else-if="!entries.length" class="mt-8 text-sm text-muted">Nothing yet.</p>
    <ol v-else class="relative mt-8 space-y-0 border-l border-line pl-6">
      <li v-for="e in entries" :key="e.id" class="relative pb-5">
        <span class="absolute -left-[29px] top-1.5 h-2 w-2 rounded-full bg-line-2 ring-4 ring-ink" />
        <p class="text-sm">
          <span class="font-medium">{{ e.actor?.name ?? 'System' }}</span>{{ ' ' }}<span class="text-muted">{{ labels[e.action] ?? e.action }}</span>{{ ' ' }}<span class="mono text-xs text-fg">{{ detail(e) }}</span>
        </p>
        <p class="mt-0.5 text-xs text-faint" :title="fmtDate(e.created_at)">{{ timeAgo(e.created_at) }}</p>
      </li>
    </ol>
  </div>
</template>
