<script setup lang="ts">
/** The custom plan request: goes to Admin → Plan requests (and to admin channels routed to "plan.requested"). */
const { t } = useI18n()
const form = reactive({ name: '', email: '', phone: '', company: '', website: '', monthly_requests: '', domains: '', message: '', fax: '' })
const errors = ref<Record<string, string[]>>({})
const busy = ref(false)
const sent = ref(false)
const failed = ref('')

// Traffic bands are easier to answer than an exact number.
const BANDS = [5_000_000, 10_000_000, 20_000_000, 50_000_000, 100_000_000, 250_000_000]
const nf = new Intl.NumberFormat('en-US')

async function submit() {
  errors.value = {}
  failed.value = ''
  busy.value = true
  try {
    await api('/api/v1/plan-requests', {
      method: 'POST',
      body: {
        ...form,
        monthly_requests: form.monthly_requests ? Number(form.monthly_requests) : null,
        domains: form.domains ? Number(form.domains) : null,
      },
    })
    sent.value = true
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    if (!Object.keys(err.errors).length) failed.value = err.status === 429 ? t('pricing.form.tooMany') : t('pricing.form.failed')
  } finally {
    busy.value = false
  }
}
const err = (k: string) => errors.value[k]?.[0]
</script>

<template>
  <div class="card p-6 sm:p-8" data-testid="custom-plan-form">
    <div v-if="sent" class="py-6 text-center" role="status">
      <p class="text-3xl text-signal" aria-hidden="true">✓</p>
      <h3 class="mt-3 font-display text-xl font-semibold text-fg">{{ t('pricing.form.sentTitle') }}</h3>
      <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted">{{ t('pricing.form.sentBody', { email: form.email }) }}</p>
    </div>
    <form v-else class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="submit">
      <label class="block text-sm">
        <span class="text-fg">{{ t('pricing.form.name') }} <span class="text-bad" aria-hidden="true">*</span></span>
        <input v-model="form.name" required autocomplete="name" class="input mt-1.5 w-full" :aria-invalid="!!err('name')">
        <span v-if="err('name')" class="mt-1 block text-xs text-bad">{{ err('name') }}</span>
      </label>
      <label class="block text-sm">
        <span class="text-fg">{{ t('pricing.form.email') }} <span class="text-bad" aria-hidden="true">*</span></span>
        <input v-model="form.email" type="email" required autocomplete="email" class="input mt-1.5 w-full" :aria-invalid="!!err('email')">
        <span v-if="err('email')" class="mt-1 block text-xs text-bad">{{ err('email') }}</span>
      </label>
      <label class="block text-sm">
        <span class="text-fg">{{ t('pricing.form.phone') }}</span>
        <input v-model="form.phone" type="tel" autocomplete="tel" class="input mt-1.5 w-full" placeholder="01712345678">
        <span v-if="err('phone')" class="mt-1 block text-xs text-bad">{{ err('phone') }}</span>
      </label>
      <label class="block text-sm">
        <span class="text-fg">{{ t('pricing.form.company') }}</span>
        <input v-model="form.company" autocomplete="organization" class="input mt-1.5 w-full">
      </label>
      <label class="block text-sm sm:col-span-2">
        <span class="text-fg">{{ t('pricing.form.website') }}</span>
        <input v-model="form.website" inputmode="url" class="input mt-1.5 w-full" placeholder="example.com.bd">
        <span v-if="err('website')" class="mt-1 block text-xs text-bad">{{ err('website') }}</span>
      </label>
      <label class="block text-sm">
        <span class="text-fg">{{ t('pricing.form.requests') }}</span>
        <select v-model="form.monthly_requests" class="input mt-1.5 w-full">
          <option value="">{{ t('pricing.form.notSure') }}</option>
          <option v-for="b in BANDS" :key="b" :value="String(b)">{{ t('pricing.form.upTo', { n: nf.format(b) }) }}</option>
          <option :value="String(BANDS.at(-1)! + 1)">{{ t('pricing.form.moreThan', { n: nf.format(BANDS.at(-1)!) }) }}</option>
        </select>
      </label>
      <label class="block text-sm">
        <span class="text-fg">{{ t('pricing.form.domains') }}</span>
        <input v-model="form.domains" type="number" min="1" inputmode="numeric" class="input mt-1.5 w-full">
        <span v-if="err('domains')" class="mt-1 block text-xs text-bad">{{ err('domains') }}</span>
      </label>
      <label class="block text-sm sm:col-span-2">
        <span class="text-fg">{{ t('pricing.form.message') }} <span class="text-bad" aria-hidden="true">*</span></span>
        <textarea v-model="form.message" required rows="4" class="input mt-1.5 w-full" :placeholder="t('pricing.form.messageHint')" :aria-invalid="!!err('message')" />
        <span v-if="err('message')" class="mt-1 block text-xs text-bad">{{ err('message') }}</span>
      </label>
      <!-- Honeypot: hidden from people; bots fill it in. -->
      <div class="absolute -left-[9999px] h-px w-px overflow-hidden" aria-hidden="true">
        <label>Fax <input v-model="form.fax" tabindex="-1" autocomplete="off"></label>
      </div>
      <p v-if="failed" class="text-sm text-bad sm:col-span-2" role="alert">{{ failed }}</p>
      <div class="flex flex-col gap-3 sm:col-span-2 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-xs text-muted">{{ t('pricing.form.privacy') }}</p>
        <button class="btn-primary shrink-0" :disabled="busy">{{ busy ? t('pricing.form.sending') : t('pricing.form.submit') }}</button>
      </div>
    </form>
  </div>
</template>
