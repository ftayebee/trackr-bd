<script setup lang="ts">
definePageMeta({ layout: 'admin', middleware: 'admin' })
useSeoMeta({ title: 'Notifications · Admin · Trackr' })

type ChannelType = 'email' | 'slack' | 'webhook'
interface Secret { set: boolean, hint: string }
interface Channel { id: number, type: ChannelType, name: string, enabled: boolean, config: { recipients?: string[], all_admins?: boolean, url?: string | Secret, secret?: Secret }, created_at: string }
interface Delivery { id: number, channel: { id: number, name: string, type: ChannelType } | null, event: string, status: 'pending' | 'sent' | 'failed', response_code: number | null, error: string | null, attempts: number, created_at: string }

const toast = useToast()
const channels = ref<Channel[]>([])
const routes = ref<Record<string, number[]>>({})
const events = ref<{ key: string, label: string }[]>([])
const loaded = ref(false)

async function load() {
  const res = await api<{ channels: Channel[], routes: Record<string, number[]>, events: { key: string, label: string }[] }>('/api/v1/admin/notifications')
  channels.value = res.channels
  routes.value = res.routes
  events.value = res.events
  loaded.value = true
}
onMounted(load)

// --- add / edit channel
const editOpen = ref(false)
const editing = ref<Channel | null>(null)
const form = reactive({ type: 'email' as ChannelType, name: '', recipients: '', allAdmins: false, url: '' })
const formErrors = ref<Record<string, string[]>>({})
const newSecret = ref('')
function openAdd() {
  editing.value = null
  Object.assign(form, { type: 'email', name: '', recipients: '', allAdmins: false, url: '' })
  formErrors.value = {}
  editOpen.value = true
}
function openEdit(c: Channel) {
  editing.value = c
  Object.assign(form, {
    type: c.type, name: c.name,
    recipients: (c.config.recipients ?? []).join('\n'),
    allAdmins: Boolean(c.config.all_admins),
    url: c.type === 'webhook' ? String(c.config.url ?? '') : '',
  })
  formErrors.value = {}
  editOpen.value = true
}
function configBody() {
  if (form.type === 'email') return { recipients: form.recipients.split(/[\s,]+/).filter(Boolean), all_admins: form.allAdmins }
  return form.url ? { url: form.url } : {}
}
async function saveChannel() {
  formErrors.value = {}
  try {
    if (editing.value) {
      await api(`/api/v1/admin/notifications/channels/${editing.value.id}`, { method: 'PATCH', body: { name: form.name, config: configBody() } })
      toast.ok('Channel saved')
    } else {
      const res = await api<{ signing_secret?: string }>('/api/v1/admin/notifications/channels', { method: 'POST', body: { type: form.type, name: form.name, config: configBody() } })
      if (res.signing_secret) newSecret.value = res.signing_secret
      toast.ok('Channel added')
    }
    editOpen.value = false
    await load()
  } catch (e) { formErrors.value = toApiError(e).errors }
}
async function toggle(c: Channel) {
  await api(`/api/v1/admin/notifications/channels/${c.id}`, { method: 'PATCH', body: { enabled: !c.enabled } })
  await load()
}
async function remove(c: Channel) {
  if (!confirm(`Delete the channel "${c.name}"? Its delivery history goes too.`)) return
  await api(`/api/v1/admin/notifications/channels/${c.id}`, { method: 'DELETE' })
  toast.ok('Channel deleted')
  await load()
  deliveries.reload()
}
async function test(c: Channel) {
  try {
    const res = await api<{ data: Delivery }>(`/api/v1/admin/notifications/channels/${c.id}/test`, { method: 'POST' })
    if (res.data.status === 'sent') toast.ok(`Test sent to ${c.name}`)
    else toast.bad(`Test failed: ${res.data.error}`)
    deliveries.reload()
  } catch (e) { toast.bad(toApiError(e).message) }
}

// --- routing matrix
const routesDirty = ref(false)
function routed(event: string, id: number) { return routes.value[event]?.includes(id) ?? false }
function flip(event: string, id: number) {
  const list = routes.value[event] ?? []
  routes.value[event] = list.includes(id) ? list.filter(x => x !== id) : [...list, id]
  routesDirty.value = true
}
async function saveRoutes() {
  await api('/api/v1/admin/notifications/routes', { method: 'PUT', body: { routes: routes.value } })
  routesDirty.value = false
  toast.ok('Routing saved')
}

// --- deliveries
const deliveries = useAdminList<Delivery>('/api/v1/admin/notifications/deliveries', ['channel', 'status'])
async function resend(d: Delivery) {
  await api(`/api/v1/admin/notifications/deliveries/${d.id}/resend`, { method: 'POST' })
  toast.ok('Queued again')
  deliveries.reload()
}
const typeLabel: Record<ChannelType, string> = { email: 'Email', slack: 'Slack', webhook: 'Webhook' }
function target(c: Channel) {
  if (c.type === 'email') return [...(c.config.all_admins ? ['All platform admins'] : []), ...(c.config.recipients ?? [])].join(', ')
  if (c.type === 'webhook') return String(c.config.url)
  return (c.config.url as Secret)?.set ? `Incoming webhook …${(c.config.url as Secret).hint}` : 'Not set'
}
</script>

<template>
  <div>
    <AdminPageHeader title="Notifications" subtitle="Where platform events go: email, Slack or a signed webhook.">
      <template #actions><button class="btn-primary" @click="openAdd">Add channel</button></template>
    </AdminPageHeader>

    <div v-if="newSecret" class="card mt-6 border-warn/40 p-5">
      <p class="text-sm font-medium">Signing secret for the new webhook</p>
      <p class="mt-1 text-sm text-muted">Copy it now: it is not shown again. Verify <span class="mono">X-Trackr-Signature</span> as sha256 HMAC of <span class="mono">timestamp + "." + body</span>.</p>
      <div class="mt-3"><UiCopy :value="newSecret" /></div>
      <button class="btn-ghost mt-3" @click="newSecret = ''">I've saved it</button>
    </div>

    <div v-if="!loaded" class="card mt-6 h-40 animate-pulse" />
    <template v-else>
      <section class="card mt-6 overflow-hidden">
        <h2 class="border-b border-line px-6 py-4 font-display text-lg font-semibold">Channels</h2>
        <p v-if="!channels.length" class="px-6 py-8 text-sm text-muted">No channels yet. Add an email channel to get every event by default.</p>
        <ul v-else class="divide-y divide-line/60">
          <li v-for="c in channels" :key="c.id" class="flex flex-wrap items-center gap-3 px-6 py-3 text-sm">
            <span class="rounded-full bg-surface-2 px-2 py-0.5 text-xs text-muted">{{ typeLabel[c.type] }}</span>
            <div class="min-w-0 flex-1">
              <p class="font-medium" :class="c.enabled ? '' : 'text-faint line-through'">{{ c.name }}</p>
              <p class="truncate text-xs text-muted">{{ target(c) }}</p>
            </div>
            <button class="btn-ghost" @click="test(c)">Test</button>
            <button class="btn-ghost" @click="toggle(c)">{{ c.enabled ? 'Turn off' : 'Turn on' }}</button>
            <button class="btn-ghost" @click="openEdit(c)">Edit</button>
            <button class="btn-ghost text-bad" @click="remove(c)">Delete</button>
          </li>
        </ul>
      </section>

      <section v-if="channels.length" class="card mt-6 overflow-hidden">
        <div class="flex items-center justify-between border-b border-line px-6 py-4">
          <h2 class="font-display text-lg font-semibold">Routing</h2>
          <button class="btn-primary" :disabled="!routesDirty" @click="saveRoutes">Save routing</button>
        </div>
        <div class="relative overflow-x-auto">
          <table class="w-full text-sm">
            <thead class="th-label border-b border-line bg-surface-2/70 text-left">
              <tr>
                <th class="px-6 py-3 text-left font-medium">Event</th>
                <th v-for="c in channels" :key="c.id" class="px-3 py-3 text-center font-medium">{{ c.name }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="e in events" :key="e.key" class="border-b border-line/60 last:border-0">
                <td class="px-6 py-2.5"><p>{{ e.label }}</p><p class="mono text-[11px] text-faint">{{ e.key }}</p></td>
                <td v-for="c in channels" :key="c.id" class="px-3 py-2.5 text-center">
                  <input type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]" :checked="routed(e.key, c.id)" :aria-label="`${e.label} to ${c.name}`" @change="flip(e.key, c.id)">
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="mt-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-display text-lg font-semibold">Delivery log</h2>
          <select class="input w-auto min-w-40" aria-label="Status" :value="deliveries.query.value.status ?? ''" @change="deliveries.setQuery({ status: ($event.target as HTMLSelectElement).value })">
            <option value="">Any status</option><option value="sent">Sent</option><option value="failed">Failed</option><option value="pending">Pending</option>
          </select>
        </div>
        <AdminTable
          class="mt-3" :rows="deliveries.rows.value" :meta="deliveries.meta.value" :loading="deliveries.loading.value"
          empty="Nothing delivered in the last 30 days." @page="deliveries.setPage"
          :columns="[{ key: 'event', label: 'Event' }, { key: 'channel', label: 'Channel' }, { key: 'status', label: 'Status' }, { key: 'created_at', label: 'When' }, { key: 'actions', label: '', class: 'text-right' }]"
        >
          <template #cell-event="{ row }"><span class="mono text-xs">{{ row.event }}</span></template>
          <template #cell-channel="{ row }">{{ row.channel?.name }}</template>
          <template #cell-status="{ row }">
            <span :class="{ 'text-ok': row.status === 'sent', 'text-bad': row.status === 'failed', 'text-muted': row.status === 'pending' }">
              {{ row.status }}<span v-if="row.response_code"> · {{ row.response_code }}</span>
            </span>
            <p v-if="row.error" class="max-w-sm truncate text-xs text-faint" :title="row.error">{{ row.error }}</p>
          </template>
          <template #cell-created_at="{ row }">{{ timeAgo(row.created_at) }}</template>
          <template #cell-actions="{ row }">
            <button v-if="row.status === 'failed'" class="btn-ghost" @click.stop="resend(row)">Send again</button>
          </template>
        </AdminTable>
      </section>
    </template>

    <UiModal v-model="editOpen" :title="editing ? 'Edit channel' : 'Add channel'">
      <form class="space-y-4" @submit.prevent="saveChannel">
        <UiField v-if="!editing" id="ch-type" label="Type">
          <select id="ch-type" v-model="form.type" class="input mt-1.5 w-full">
            <option value="email">Email</option><option value="slack">Slack</option><option value="webhook">Webhook</option>
          </select>
        </UiField>
        <UiField id="ch-name" label="Name" :error="formErrors.name"><input id="ch-name" v-model="form.name" class="input mt-1.5 w-full" placeholder="Ops inbox"></UiField>
        <template v-if="form.type === 'email'">
          <label class="flex items-start gap-2.5 text-sm" data-testid="ch-all-admins">
            <input v-model="form.allAdmins" type="checkbox" class="mt-0.5">
            <span>Send to every platform admin<span class="block text-xs text-muted">Looked up each time, so admins added later are included.</span></span>
          </label>
          <UiField id="ch-rec" :label="form.allAdmins ? 'Other recipients (optional)' : 'Recipients'" hint="One email per line." :error="formErrors['config.recipients'] ?? formErrors['config.recipients.0']">
            <textarea id="ch-rec" v-model="form.recipients" rows="3" class="input mt-1.5 w-full" />
          </UiField>
        </template>
        <UiField v-else-if="form.type === 'slack'" id="ch-url" label="Incoming webhook URL" :hint="editing ? 'Leave empty to keep the saved URL.' : 'From Slack: Apps → Incoming Webhooks.'" :error="formErrors['config.url']">
          <input id="ch-url" v-model="form.url" type="url" class="input mt-1.5 w-full" placeholder="https://hooks.slack.com/services/…" autocomplete="off">
        </UiField>
        <UiField v-else id="ch-url" label="Endpoint URL" hint="We POST JSON, signed. The signing secret is shown once after you add it." :error="formErrors['config.url']">
          <input id="ch-url" v-model="form.url" type="url" class="input mt-1.5 w-full" placeholder="https://example.com/trackr-events">
        </UiField>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="editOpen = false">Cancel</button>
          <button class="btn-primary">{{ editing ? 'Save' : 'Add channel' }}</button>
        </div>
      </form>
    </UiModal>
  </div>
</template>
