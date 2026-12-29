<script setup lang="ts">
import { normalizePhone } from '~/utils/phone'

/**
 * Account page: the mobile number (confirmed with a code sent by SMS) and which emails and SMS the user gets.
 * Every change saves at once.
 */
const auth = useAuth()
const toast = useToast()
const user = computed(() => auth.user)

const phone = ref('')
const code = ref('')
const phoneError = ref('')
const codeError = ref('')
const changing = ref(false)
const busy = ref<string | null>(null)

/** What the number row shows: the form, the code step, or the confirmed number. */
const step = computed(() => {
  if (changing.value) return 'form'
  if (user.value?.phone_pending) return 'code'
  return user.value?.phone ? 'confirmed' : 'form'
})

async function run(name: string, action: () => Promise<void>, onError: (message: string) => void) {
  busy.value = name
  try {
    await action()
    await auth.fetchMe()
  } catch (e) {
    const err = toApiError(e)
    onError(err.errors.phone?.[0] ?? err.errors.code?.[0] ?? err.message)
  } finally {
    busy.value = null
  }
}

function sendCode() {
  phoneError.value = ''
  const number = normalizePhone(phone.value)
  if (!number) {
    phoneError.value = 'Enter a Bangladeshi mobile number, like 01712345678.'
    return
  }
  return run('send', async () => {
    await api('/api/v1/me/phone', { method: 'POST', body: { phone: number } })
    changing.value = false
    code.value = ''
    codeError.value = ''
  }, (message) => { phoneError.value = message })
}

function confirmCode() {
  codeError.value = ''
  return run('confirm', async () => {
    await api('/api/v1/me/phone/confirm', { method: 'POST', body: { code: code.value.replace(/\s/g, '') } })
    code.value = ''
    phone.value = ''
    toast.ok('Mobile number confirmed')
  }, (message) => { codeError.value = message })
}

function removePhone() {
  return run('remove', async () => {
    await api('/api/v1/me/phone', { method: 'DELETE' })
    toast.ok('Mobile number removed')
  }, message => toast.bad(message))
}

function change() {
  phone.value = ''
  phoneError.value = ''
  changing.value = true
}

function setPreference(body: Record<string, boolean | string>) {
  return run('preference', async () => {
    await api('/api/v1/me/preferences', { method: 'PATCH', body })
    toast.ok('Saved')
  }, message => toast.bad(message))
}
const checked = (event: Event) => (event.target as HTMLInputElement).checked
</script>

<template>
  <section v-if="user" id="messages" class="card mt-6 p-6" data-testid="message-preferences">
    <h2 class="font-display text-lg font-semibold">Messages</h2>
    <p class="mt-1 text-sm text-muted">Which emails and SMS Trackr sends you. Receipts and security emails are always sent.</p>

    <div class="mt-5">
      <form v-if="step === 'form'" class="flex flex-wrap items-start gap-2" @submit.prevent="sendCode">
        <div class="min-w-[240px] flex-1">
          <UiField id="m-phone" label="Mobile number" hint="Optional. Bangladeshi mobile, e.g. 01712345678. We text a code to confirm it." :error="phoneError">
            <input id="m-phone" v-model="phone" class="input" type="tel" inputmode="tel" autocomplete="tel" placeholder="01712345678" required>
          </UiField>
        </div>
        <button class="btn-ghost mt-[22px]" :disabled="busy === 'send'"><UiSpinner v-if="busy === 'send'" /> Send code</button>
        <button v-if="changing" type="button" class="btn-ghost mt-[22px]" @click="changing = false">Cancel</button>
      </form>

      <form v-else-if="step === 'code'" class="flex flex-wrap items-start gap-2" @submit.prevent="confirmCode">
        <div class="min-w-[240px] flex-1">
          <UiField id="m-code" :label="`Code we sent to ${user.phone_pending}`" hint="6 digits. It works for 10 minutes." :error="codeError">
            <input id="m-code" v-model="code" class="input mono w-40 tracking-[0.3em]" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
          </UiField>
        </div>
        <button class="btn-primary mt-[22px]" :disabled="busy === 'confirm'"><UiSpinner v-if="busy === 'confirm'" /> Confirm</button>
        <button type="button" class="btn-ghost mt-[22px]" @click="change">Use another number</button>
      </form>

      <div v-else class="flex flex-wrap items-center gap-3">
        <div>
          <p class="label">Mobile number</p>
          <p class="mono text-sm">{{ user.phone }} <span class="ml-2 rounded-full bg-ok/10 px-2 py-0.5 font-sans text-xs text-ok ring-1 ring-ok/25">Confirmed</span></p>
        </div>
        <div class="ml-auto flex gap-2">
          <button class="btn-ghost" @click="change">Change</button>
          <button class="btn-ghost text-bad" :disabled="busy === 'remove'" @click="removePhone">Remove</button>
        </div>
      </div>
    </div>

    <div class="mt-6 space-y-4 border-t border-line pt-5">
      <label class="flex items-start gap-3 text-sm">
        <input type="checkbox" class="mt-0.5 h-4 w-4 accent-[var(--color-signal)]" :checked="user.sms_opt_in" :disabled="busy === 'preference'" @change="setPreference({ sms_opt_in: checked($event) })">
        <span>
          Send me SMS about urgent issues
          <span class="block text-xs text-faint" lang="bn">জরুরি বিষয়ে SMS পেতে চাই</span>
          <span v-if="user.sms_opt_in && !user.phone" class="mt-1 block text-xs text-warn">Add and confirm a mobile number above to get them.</span>
        </span>
      </label>
      <label class="flex items-start gap-3 text-sm">
        <input type="checkbox" class="mt-0.5 h-4 w-4 accent-[var(--color-signal)]" :checked="user.marketing_opt_in" :disabled="busy === 'preference'" @change="setPreference({ marketing_opt_in: checked($event) })">
        <span>
          Email me offers and new features
          <span class="block text-xs text-faint" lang="bn">অফার ও নতুন ফিচারের খবর ইমেইলে পেতে চাই</span>
        </span>
      </label>
      <label class="flex items-start gap-3 text-sm">
        <input type="checkbox" class="mt-0.5 h-4 w-4 accent-[var(--color-signal)]" :checked="!user.unsubscribed" :disabled="busy === 'preference'" @change="setPreference({ unsubscribed: !checked($event) })">
        <span>
          Email me reminders about my setup
          <span class="block text-xs text-faint">Urgent service emails, like a disconnected domain, are sent either way.</span>
        </span>
      </label>
      <div class="max-w-xs">
        <UiField id="m-locale" label="Email language" hint="For reminders and alerts.">
          <select id="m-locale" class="input" :value="user.locale" :disabled="busy === 'preference'" @change="setPreference({ locale: ($event.target as HTMLSelectElement).value })">
            <option value="bn">বাংলা</option>
            <option value="en">English</option>
          </select>
        </UiField>
      </div>
    </div>
  </section>
</template>
