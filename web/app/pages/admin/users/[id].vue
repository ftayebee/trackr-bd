<script setup lang="ts">
import type { AdminUser } from '~/utils/admin-types'

definePageMeta({ layout: 'admin', middleware: 'admin' })

const route = useRoute()
const auth = useAuth()
const toast = useToast()
const user = ref<AdminUser | null>(null)
const error = ref('')
const form = reactive({ name: '', email: '' })
const formErrors = ref<Record<string, string[]>>({})
const busy = ref(false)
const disableOpen = ref(false)

const base = computed(() => `/api/v1/admin/users/${route.params.id}`)
useSeoMeta({ title: () => `${user.value?.name ?? 'User'} · Admin · Trackr` })

function set(u: AdminUser) {
  user.value = u
  form.name = u.name
  form.email = u.email
}
async function load() {
  try {
    set((await api<{ data: AdminUser }>(base.value)).data)
  } catch (e) { error.value = toApiError(e).message }
}
onMounted(load)

async function run(path: string, body: Record<string, any> | null, done: string) {
  busy.value = true
  try {
    const res = await api<{ data?: AdminUser, message?: string }>(`${base.value}${path}`, { method: 'POST', body })
    if (res.data) set(res.data)
    toast.ok(done)
    return true
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
    return false
  } finally { busy.value = false }
}

async function save() {
  formErrors.value = {}
  busy.value = true
  try {
    set((await api<{ data: AdminUser }>(base.value, { method: 'PATCH', body: form })).data)
    toast.ok('Saved')
  } catch (e) { formErrors.value = toApiError(e).errors } finally { busy.value = false }
}
async function disable(reason: string) {
  if (await run('/disable', { reason }, 'Sign-in disabled')) disableOpen.value = false
}
function confirmRun(message: string, path: string, body: Record<string, any> | null, done: string) {
  if (confirm(message)) run(path, body, done)
}
const isSelf = computed(() => user.value?.id === auth.user?.id)
</script>

<template>
  <div>
    <NuxtLink to="/admin/users" class="text-sm text-muted hover:text-fg">← Users</NuxtLink>
    <p v-if="error" class="mt-6 text-sm text-bad">{{ error }}</p>
    <div v-else-if="!user" class="card mt-6 h-48 animate-pulse" />
    <template v-else>
      <AdminPageHeader class="mt-3" :title="user.name" :subtitle="user.email" eyebrow="User">
        <template #actions>
          <button v-if="!user.email_verified" class="btn-primary" :disabled="busy" @click="run('/verification-email', null, 'Verification email sent')">Resend verification email</button>
          <button v-if="!user.email_verified" class="btn-ghost" :disabled="busy" @click="confirmRun('Mark this email as verified without them clicking the link? They get the welcome email.', '/verify', null, 'Email marked as verified')">Mark as verified</button>
          <button class="btn-ghost" :disabled="busy" @click="confirmRun('Email a password reset link to this user?', '/password-reset', null, 'Password reset email sent')">Send password reset</button>
          <button v-if="user.two_factor_enabled" class="btn-ghost" :disabled="busy" @click="confirmRun('Turn off two-factor sign-in for this user? They can set it up again.', '/reset-2fa', null, 'Two-factor reset')">Reset 2FA</button>
          <button v-if="user.disabled_at" class="btn-primary" :disabled="busy" @click="run('/enable', null, 'Sign-in enabled')">Enable sign-in</button>
          <button v-else-if="!isSelf" class="btn-danger" :disabled="busy" @click="disableOpen = true">Disable sign-in</button>
        </template>
      </AdminPageHeader>

      <p v-if="user.disabled_at" class="mt-6 rounded-lg bg-bad/10 px-4 py-3 text-sm text-bad">
        Sign-in disabled {{ fmtDate(user.disabled_at) }}: {{ user.disabled_reason }}
      </p>

      <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_320px]">
        <section class="card p-6">
          <h2 class="font-display text-lg font-semibold">Profile</h2>
          <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <UiField id="name" label="Name" :error="formErrors.name"><input id="name" v-model="form.name" class="input mt-1.5 w-full"></UiField>
            <UiField id="email" label="Email" :error="formErrors.email"><input id="email" v-model="form.email" type="email" class="input mt-1.5 w-full"></UiField>
            <div class="sm:col-span-2"><button class="btn-ghost" :disabled="busy">Save</button></div>
          </form>
        </section>

        <section class="card p-6 text-sm">
          <dl class="space-y-3">
            <div class="flex justify-between gap-3"><dt class="text-muted">Platform admin</dt><dd>{{ user.is_admin ? 'Yes' : 'No' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Email</dt><dd :class="user.email_verified ? 'text-ok' : 'text-warn'">{{ user.email_verified ? 'Verified' : 'Not verified' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Two-factor</dt><dd :class="user.two_factor_enabled ? 'text-ok' : ''">{{ user.two_factor_enabled ? 'On' : 'Off' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Last sign-in</dt><dd>{{ user.last_login_at ? timeAgo(user.last_login_at) : 'Never' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-muted">Joined</dt><dd>{{ fmtDate(user.created_at) }}</dd></div>
          </dl>
          <button
            class="btn-ghost mt-5 w-full" :disabled="busy"
            @click="confirmRun(user.is_admin ? 'Remove platform admin from this user?' : 'Make this user a platform admin? They get full access to every customer.', '/admin', { is_admin: !user.is_admin }, user.is_admin ? 'Admin removed' : 'Admin granted')"
          >
            {{ user.is_admin ? 'Remove admin' : 'Make admin' }}
          </button>
        </section>
      </div>

      <section class="card mt-6 p-6">
        <h2 class="font-display text-lg font-semibold">Workspaces</h2>
        <p v-if="!user.workspaces?.length" class="mt-3 text-sm text-muted">Not a member of any workspace.</p>
        <ul v-else class="mt-3 divide-y divide-line/60 text-sm">
          <li v-for="w in user.workspaces" :key="w.id" class="flex items-center justify-between py-2.5">
            <NuxtLink :to="`/admin/customers/${w.id}`" class="hover:text-signal">{{ w.name }}</NuxtLink>
            <span class="text-muted capitalize">{{ w.role }}</span>
          </li>
        </ul>
      </section>
    </template>

    <AdminReasonModal v-model="disableOpen" title="Disable sign-in" confirm-label="Disable" danger require-reason :busy="busy"
      description="Signs the user out everywhere and revokes their API tokens. Their workspaces keep running." @confirm="disable" />
  </div>
</template>
