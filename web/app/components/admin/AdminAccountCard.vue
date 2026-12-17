<script setup lang="ts">
import type { AdminCustomerOwner } from '~/utils/admin-types'

/** The customer's sign-in account (the workspace owner): its state, an edit form and the account actions. */
const props = defineProps<{ owner: AdminCustomerOwner }>()
const emit = defineEmits<{ changed: [] }>()

const toast = useToast()
const busy = ref(false)
const editing = ref(false)
const disableOpen = ref(false)
const form = reactive({ name: '', email: '' })
const errors = ref<Record<string, string[]>>({})
const base = computed(() => `/api/v1/admin/users/${props.owner.id}`)

function startEdit() {
  form.name = props.owner.name
  form.email = props.owner.email
  errors.value = {}
  editing.value = true
}

async function save() {
  busy.value = true
  errors.value = {}
  try {
    await api(base.value, { method: 'PATCH', body: { name: form.name, email: form.email } })
    toast.ok(form.email.toLowerCase() !== props.owner.email.toLowerCase() ? 'Saved. The old address was told about the change.' : 'Saved')
    editing.value = false
    emit('changed')
  } catch (e) { errors.value = toApiError(e).errors } finally { busy.value = false }
}

async function act(path: string, done: string, body: Record<string, unknown> | null = null) {
  busy.value = true
  try {
    await api(`${base.value}/${path}`, { method: 'POST', body: body ?? undefined })
    toast.ok(done)
    emit('changed')
    return true
  } catch (e) {
    const err = toApiError(e)
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
    return false
  } finally { busy.value = false }
}

function markVerified() {
  if (confirm(`Mark ${props.owner.email} as verified without them clicking the link? They get the welcome email.`)) act('verify', 'Email marked as verified')
}
function resetTwoFactor() {
  if (confirm('Turn off two-factor sign-in for this account? They are told by email and can set it up again.')) act('reset-2fa', 'Two-factor turned off')
}
async function disable(reason: string) {
  if (await act('disable', 'Sign-in disabled', { reason })) disableOpen.value = false
}
</script>

<template>
  <section class="card mt-6 p-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <p class="th-label">Account</p>
        <p class="mt-1 font-medium">{{ owner.name }}</p>
        <p class="text-sm text-muted">{{ owner.email }}</p>
        <div class="mt-2 flex flex-wrap gap-1.5 text-[11px]">
          <span v-if="owner.email_verified" class="rounded-full bg-ok/10 px-2 py-0.5 text-ok">Email verified</span>
          <span v-else class="rounded-full bg-warn/10 px-2 py-0.5 text-warn">Email not verified</span>
          <span v-if="owner.disabled" class="rounded-full bg-bad/10 px-2 py-0.5 text-bad">Sign-in disabled</span>
          <span v-if="owner.two_factor_enabled" class="rounded-full bg-surface-2 px-2 py-0.5 text-muted">2FA on</span>
          <span v-if="owner.intended_plan" class="rounded-full bg-signal/10 px-2 py-0.5 text-signal">
            Picked <span class="capitalize">{{ owner.intended_plan.plan }}</span> ({{ periodLabel(owner.intended_plan.interval).toLowerCase() }}), not paid yet
          </span>
        </div>
        <p v-if="owner.disabled && owner.disabled_reason" class="mt-2 text-xs text-bad">Disabled: {{ owner.disabled_reason }}</p>
        <p class="mt-2 text-xs text-faint">Last sign-in {{ owner.last_login_at ? timeAgo(owner.last_login_at) : 'never' }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button v-if="!owner.email_verified" class="btn-primary px-3 py-1.5 text-sm" :disabled="busy" @click="act('verification-email', 'Verification email sent')">Resend verification email</button>
        <button v-if="!owner.email_verified" class="btn-ghost px-3 py-1.5 text-sm" :disabled="busy" @click="markVerified">Mark as verified</button>
        <button class="btn-ghost px-3 py-1.5 text-sm" :disabled="busy" @click="act('password-reset', 'Password reset email sent')">Send password reset</button>
        <button class="btn-ghost px-3 py-1.5 text-sm" :disabled="busy" @click="startEdit">Edit</button>
        <button v-if="owner.two_factor_enabled" class="btn-ghost px-3 py-1.5 text-sm" :disabled="busy" @click="resetTwoFactor">Reset 2FA</button>
        <button v-if="owner.disabled" class="btn-ghost px-3 py-1.5 text-sm" :disabled="busy" @click="act('enable', 'Sign-in enabled')">Enable sign-in</button>
        <button v-else class="btn-ghost px-3 py-1.5 text-sm text-bad" :disabled="busy" @click="disableOpen = true">Disable sign-in</button>
        <NuxtLink :to="`/admin/users/${owner.id}`" class="btn-ghost px-3 py-1.5 text-sm">User page</NuxtLink>
      </div>
    </div>

    <form v-if="editing" class="mt-5 grid gap-4 border-t border-line pt-5 sm:grid-cols-2" @submit.prevent="save">
      <UiField id="acc-name" label="Name" :error="errors.name"><input id="acc-name" v-model="form.name" class="input mt-1.5 w-full"></UiField>
      <UiField id="acc-email" label="Email" :error="errors.email" hint="A new address must be verified again; the old one is told about the change.">
        <input id="acc-email" v-model="form.email" type="email" class="input mt-1.5 w-full">
      </UiField>
      <div class="flex gap-2 sm:col-span-2">
        <button class="btn-primary" :disabled="busy">Save</button>
        <button type="button" class="btn-ghost" @click="editing = false">Cancel</button>
      </div>
    </form>

    <AdminReasonModal v-model="disableOpen" title="Disable sign-in" confirm-label="Disable" danger require-reason :busy="busy"
      description="Signs them out everywhere and blocks sign-in. Their containers keep running." @confirm="disable" />
  </section>
</template>
