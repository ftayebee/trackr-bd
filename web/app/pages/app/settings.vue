<script setup lang="ts">
definePageMeta({ layout: 'dashboard', middleware: 'auth' })
useSeoMeta({ title: 'Account · Trackr' })

const auth = useAuth()
const toast = useToast()
const route = useRoute()
const adminNeeds2fa = computed(() => route.query.setup2fa === '1' && auth.user?.is_admin && !auth.user?.two_factor_enabled)

// --- profile
const profile = reactive({ name: auth.user?.name ?? '', email: auth.user?.email ?? '' })
const profileErrors = ref<Record<string, string[]>>({})
async function saveProfile() {
  profileErrors.value = {}
  try {
    await api('/auth/user/profile-information', { method: 'PUT', body: profile })
    await auth.fetchMe()
    toast.ok('Profile saved')
  } catch (e) { profileErrors.value = toApiError(e).errors }
}

// --- password
const pw = reactive({ current_password: '', password: '', password_confirmation: '' })
const pwErrors = ref<Record<string, string[]>>({})
async function savePassword() {
  pwErrors.value = {}
  try {
    await api('/auth/user/password', { method: 'PUT', body: pw })
    Object.assign(pw, { current_password: '', password: '', password_confirmation: '' })
    toast.ok('Password changed')
  } catch (e) {
    const err = toApiError(e)
    pwErrors.value = (err as any).errors?.updatePassword ?? err.errors
  }
}

// --- two-factor
type Stage = 'idle' | 'password' | 'scan' | 'codes'
const stage = ref<Stage>('idle')
const confirmPassword = ref('')
const qrSvg = ref('')
const secret = ref('')
const otp = ref('')
const recoveryCodes = ref<string[]>([])
const tfError = ref('')
const tfBusy = ref(false)
let pendingAction: (() => Promise<void>) | null = null

/** Fortify guards 2FA changes behind a recent password confirmation. */
async function withConfirmedPassword(action: () => Promise<void>) {
  const status = await api<{ confirmed: boolean }>('/auth/user/confirmed-password-status')
  if (status.confirmed) return action()
  pendingAction = action
  stage.value = 'password'
}

async function submitPassword() {
  tfBusy.value = true
  tfError.value = ''
  try {
    await api('/auth/user/confirm-password', { method: 'POST', body: { password: confirmPassword.value } })
    confirmPassword.value = ''
    stage.value = 'idle'
    await pendingAction?.()
  } catch (e) {
    tfError.value = toApiError(e).status === 422 ? 'That password is not correct.' : toApiError(e).message
  } finally {
    tfBusy.value = false
  }
}

const enable = () => withConfirmedPassword(async () => {
  await api('/auth/user/two-factor-authentication', { method: 'POST' })
  const [qr, key] = await Promise.all([
    api<{ svg: string }>('/auth/user/two-factor-qr-code'),
    api<{ secretKey: string }>('/auth/user/two-factor-secret-key'),
  ])
  qrSvg.value = qr.svg
  secret.value = key.secretKey
  stage.value = 'scan'
})

async function confirmEnable() {
  tfBusy.value = true
  tfError.value = ''
  try {
    await api('/auth/user/confirmed-two-factor-authentication', { method: 'POST', body: { code: otp.value.replace(/\s/g, '') } })
    recoveryCodes.value = await api<string[]>('/auth/user/two-factor-recovery-codes')
    stage.value = 'codes'
    otp.value = ''
    await auth.fetchMe()
  } catch {
    tfError.value = 'That code did not match. Wait for the next code and try again.'
  } finally {
    tfBusy.value = false
  }
}

const disable = () => withConfirmedPassword(async () => {
  await api('/auth/user/two-factor-authentication', { method: 'DELETE' })
  await auth.fetchMe()
  toast.ok('Two-factor authentication turned off')
})

const showCodes = () => withConfirmedPassword(async () => {
  recoveryCodes.value = await api<string[]>('/auth/user/two-factor-recovery-codes')
  stage.value = 'codes'
})
</script>

<template>
  <div class="max-w-3xl">
    <h1 class="page-title">Account</h1>

    <section class="card mt-8 p-6">
      <h2 class="font-display text-lg font-semibold">Profile</h2>
      <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="saveProfile">
        <UiField id="p-name" label="Name" :error="profileErrors.name"><input id="p-name" v-model="profile.name" class="input" required></UiField>
        <UiField id="p-email" label="Email" :error="profileErrors.email"><input id="p-email" v-model="profile.email" type="email" class="input" required></UiField>
        <div class="sm:col-span-2"><button class="btn-ghost">Save profile</button></div>
      </form>
    </section>

    <AppMessagePreferences />

    <section id="two-factor" class="card mt-6 p-6" :class="adminNeeds2fa ? 'ring-1 ring-warn/40' : ''">
      <p v-if="adminNeeds2fa" class="mb-4 rounded-lg bg-warn/10 px-3 py-2 text-sm text-warn">
        The admin area needs two-factor sign-in. Set it up here, then open the admin again.
      </p>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 class="font-display text-lg font-semibold">Two-factor authentication</h2>
          <p class="mt-1 text-sm text-muted">An authenticator app code at sign-in, on top of your password.</p>
        </div>
        <span v-if="auth.user?.two_factor_enabled" class="rounded-full bg-ok/10 px-2.5 py-1 text-xs text-ok ring-1 ring-ok/25">On</span>
        <span v-else class="rounded-full bg-warn/10 px-2.5 py-1 text-xs text-warn ring-1 ring-warn/25">Off</span>
      </div>

      <form v-if="stage === 'password'" class="mt-5 flex flex-wrap items-start gap-2" @submit.prevent="submitPassword">
        <div class="min-w-[240px] flex-1">
          <UiField id="confirm-pw" label="Confirm your password to continue" :error="tfError">
            <input id="confirm-pw" v-model="confirmPassword" type="password" class="input" autocomplete="current-password" required autofocus>
          </UiField>
        </div>
        <button class="btn-primary mt-[22px]" :disabled="tfBusy">Confirm</button>
        <button type="button" class="btn-ghost mt-[22px]" @click="stage = 'idle'">Cancel</button>
      </form>

      <div v-else-if="stage === 'scan'" class="mt-5 grid gap-6 sm:grid-cols-[auto_1fr]">
        <div class="h-fit rounded-xl bg-white p-3 [&_svg]:h-44 [&_svg]:w-44" v-html="qrSvg" />
        <form class="space-y-4" @submit.prevent="confirmEnable">
          <p class="text-sm text-muted">Scan the QR code with your authenticator app, or enter this key:</p>
          <p class="mono flex items-center gap-1 break-all text-sm">{{ secret }} <UiCopy :value="secret" /></p>
          <UiField id="otp" label="6-digit code from the app" :error="tfError">
            <input id="otp" v-model="otp" class="input mono w-40 tracking-[0.3em]" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus>
          </UiField>
          <div class="flex gap-2">
            <button class="btn-primary" :disabled="tfBusy"><UiSpinner v-if="tfBusy" /> Turn on</button>
            <button type="button" class="btn-ghost" @click="stage = 'idle'">Cancel</button>
          </div>
        </form>
      </div>

      <div v-else-if="stage === 'codes'" class="mt-5">
        <p class="text-sm text-muted">Recovery codes. Each works once if you lose your device. <span class="text-warn">Store them somewhere safe now.</span></p>
        <div class="mono mt-3 grid grid-cols-2 gap-2 rounded-xl border border-line bg-ink-2 p-4 text-sm">
          <span v-for="c in recoveryCodes" :key="c">{{ c }}</span>
        </div>
        <div class="mt-3 flex gap-2">
          <UiCopy :value="recoveryCodes.join('\n')" label="Copy all" />
          <button class="btn-ghost px-3 py-1.5 text-xs" @click="stage = 'idle'">Done</button>
        </div>
      </div>

      <div v-else class="mt-5 flex flex-wrap gap-2">
        <button v-if="!auth.user?.two_factor_enabled" class="btn-primary" @click="enable">Set up two-factor</button>
        <template v-else>
          <button class="btn-ghost" @click="showCodes">Show recovery codes</button>
          <button class="btn-danger" @click="disable">Turn off</button>
        </template>
      </div>
    </section>

    <section class="card mt-6 flex flex-wrap items-center justify-between gap-4 p-6">
      <div>
        <h2 class="font-display text-lg font-semibold">Appearance</h2>
        <p class="mt-1 text-sm text-muted">System follows your computer's light or dark setting. Saved in this browser.</p>
      </div>
      <UiThemeSwitch size="md" />
    </section>

    <section class="card mt-6 p-6">
      <h2 class="font-display text-lg font-semibold">Password</h2>
      <form class="mt-4 grid gap-4 sm:grid-cols-3" @submit.prevent="savePassword">
        <UiField id="cur" label="Current" :error="pwErrors.current_password"><input id="cur" v-model="pw.current_password" type="password" class="input" autocomplete="current-password" required></UiField>
        <UiField id="new" label="New" :error="pwErrors.password"><input id="new" v-model="pw.password" type="password" class="input" autocomplete="new-password" required></UiField>
        <UiField id="new2" label="Confirm new"><input id="new2" v-model="pw.password_confirmation" type="password" class="input" autocomplete="new-password" required></UiField>
        <div class="sm:col-span-3"><button class="btn-ghost">Change password</button></div>
      </form>
    </section>
  </div>
</template>
