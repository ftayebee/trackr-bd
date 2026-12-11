<script setup lang="ts">
import type { Invitation, Member, Role } from '~/utils/types'

definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'Team · Trackr' })

const auth = useAuth()
const toast = useToast()
const members = ref<Member[] | null>(null)
const invitations = ref<Invitation[]>([])
const ws = computed(() => auth.workspace)

const roles: { value: Role, label: string, desc: string }[] = [
  { value: 'admin', label: 'Admin', desc: 'Everything except deleting the workspace' },
  { value: 'developer', label: 'Developer', desc: 'Containers, domains and configs' },
  { value: 'billing', label: 'Billing', desc: 'Plans and invoices, read-only elsewhere' },
  { value: 'viewer', label: 'Viewer', desc: 'Read-only' },
]

async function load() {
  if (!ws.value) return
  members.value = (await api<{ data: Member[] }>(`/api/v1/workspaces/${ws.value.id}/members`)).data
  invitations.value = auth.canManageMembers
    ? (await api<{ data: Invitation[] }>(`/api/v1/workspaces/${ws.value.id}/invitations`)).data
    : []
}
watch(() => ws.value?.id, load, { immediate: true })

const invite = reactive({ email: '', role: 'developer' as Role })
const inviteErrors = ref<Record<string, string[]>>({})
const inviting = ref(false)
async function sendInvite() {
  inviting.value = true
  inviteErrors.value = {}
  try {
    await api(`/api/v1/workspaces/${ws.value!.id}/invitations`, { method: 'POST', body: invite })
    toast.ok(`Invitation sent to ${invite.email}`)
    invite.email = ''
    await load()
  } catch (e) {
    const err = toApiError(e)
    inviteErrors.value = Object.keys(err.errors).length ? err.errors : { email: [err.message] }
  } finally {
    inviting.value = false
  }
}

async function changeRole(m: Member, role: Role) {
  try {
    await api(`/api/v1/workspaces/${ws.value!.id}/members/${m.id}`, { method: 'PATCH', body: { role } })
    m.role = role
    toast.ok(`${m.name} is now ${role}`)
  } catch (e) {
    toast.bad(toApiError(e).message)
    await load()
  }
}

const removing = ref<Member | null>(null)
async function removeMember() {
  const m = removing.value!
  try {
    await api(`/api/v1/workspaces/${ws.value!.id}/members/${m.id}`, { method: 'DELETE' })
    removing.value = null
    if (m.id === auth.user?.id) {
      await auth.fetchMe()
      return navigateTo('/app')
    }
    toast.ok(`${m.name} removed`)
    await load()
  } catch (e) {
    toast.bad(toApiError(e).message)
  }
}

async function revoke(inv: Invitation) {
  await api(`/api/v1/invitations/${inv.id}`, { method: 'DELETE' })
  invitations.value = invitations.value.filter(i => i.id !== inv.id)
}
</script>

<template>
  <div>
    <p class="label">{{ ws?.name }}</p>
    <h1 class="font-display text-3xl font-semibold tracking-tight">Team</h1>
    <p class="mt-1 text-sm text-muted">People with access to this workspace and what they can change.</p>

    <form v-if="auth.canManageMembers" class="card mt-8 grid gap-3 p-5 md:grid-cols-[1fr_200px_auto] md:items-start" @submit.prevent="sendInvite">
      <UiField id="invite-email" label="Invite by email" :error="inviteErrors.email">
        <input id="invite-email" v-model="invite.email" type="email" class="input" placeholder="colleague@company.com" required>
      </UiField>
      <UiField id="invite-role" label="Role" :error="inviteErrors.role">
        <select id="invite-role" v-model="invite.role" class="input">
          <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
        </select>
      </UiField>
      <button class="btn-primary md:mt-[22px]" :disabled="inviting"><UiSpinner v-if="inviting" /> Send invite</button>
      <p class="text-xs text-faint md:col-span-3">{{ roles.find(r => r.value === invite.role)?.desc }}.</p>
    </form>

    <section class="mt-8">
      <h2 class="font-display text-lg font-semibold">Members</h2>
      <div class="card mt-3 divide-y divide-line">
        <div v-if="!members" class="h-24 animate-pulse" />
        <div v-for="m in members ?? []" :key="m.id" class="flex flex-wrap items-center gap-3 px-5 py-3.5">
          <div class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-surface-2 text-sm font-semibold text-signal">{{ m.name.slice(0, 1).toUpperCase() }}</div>
          <div class="min-w-0 flex-1">
            <p class="truncate text-sm">{{ m.name }} <span v-if="m.id === auth.user?.id" class="text-faint">(you)</span></p>
            <p class="truncate text-xs text-faint">{{ m.email }}<span v-if="!m.two_factor_enabled" class="text-warn"> · no 2FA</span></p>
          </div>
          <span v-if="m.role === 'owner' || !auth.canManageMembers || m.id === auth.user?.id" class="rounded-full bg-surface-2 px-2.5 py-1 text-xs capitalize text-muted ring-1 ring-line-2">{{ m.role }}</span>
          <select v-else :value="m.role" class="input w-36 py-1.5 text-xs" :aria-label="`Role for ${m.name}`" @change="changeRole(m, ($event.target as HTMLSelectElement).value as Role)">
            <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
          </select>
          <button
            v-if="m.role !== 'owner' && (auth.canManageMembers || m.id === auth.user?.id)"
            class="rounded-md px-2 py-1 text-xs text-muted hover:bg-bad/10 hover:text-bad" @click="removing = m"
          >
            {{ m.id === auth.user?.id ? 'Leave' : 'Remove' }}
          </button>
        </div>
      </div>
    </section>

    <section v-if="invitations.length" class="mt-8">
      <h2 class="font-display text-lg font-semibold">Pending invitations</h2>
      <div class="card mt-3 divide-y divide-line">
        <div v-for="inv in invitations" :key="inv.id" class="flex flex-wrap items-center gap-3 px-5 py-3">
          <span class="min-w-0 flex-1 truncate text-sm">{{ inv.email }}</span>
          <span class="text-xs capitalize text-muted">{{ inv.role }}</span>
          <span class="text-xs text-faint">expires {{ timeAgo(inv.expires_at) }}</span>
          <button class="rounded-md px-2 py-1 text-xs text-muted hover:bg-bad/10 hover:text-bad" @click="revoke(inv)">Revoke</button>
        </div>
      </div>
    </section>

    <UiModal :model-value="!!removing" :title="removing?.id === auth.user?.id ? 'Leave workspace?' : 'Remove member?'" @update:model-value="removing = null">
      <p class="text-sm text-muted">
        <template v-if="removing?.id === auth.user?.id">You'll lose access to {{ ws?.name }} until someone invites you again.</template>
        <template v-else>{{ removing?.name }} will lose access to {{ ws?.name }} immediately.</template>
      </p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn-ghost" @click="removing = null">Cancel</button>
        <button class="btn-danger" @click="removeMember">{{ removing?.id === auth.user?.id ? 'Leave' : 'Remove' }}</button>
      </div>
    </UiModal>
  </div>
</template>
