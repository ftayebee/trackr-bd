<script setup lang="ts">
import type { GatewayOption, OpenInvoice } from '~/utils/types'

/** Pick a gateway for an open invoice and go pay it. */
const props = defineProps<{ invoice: OpenInvoice | null, gateways: GatewayOption[], phone: string | null }>()
const open = defineModel<boolean>({ required: true })
const toast = useToast()
const usable = computed(() => props.gateways.filter(g => g.currency === props.invoice?.currency))
const method = ref('')
const phone = ref('')
const busy = ref(false)
const error = ref('')
watch(open, (v) => {
  if (!v) return
  method.value = usable.value[0]?.key ?? ''
  phone.value = props.phone ?? ''
  error.value = ''
})
const needsPhone = computed(() => props.invoice?.currency === 'BDT' && !props.phone)

async function pay() {
  if (!props.invoice || !method.value) return
  busy.value = true
  error.value = ''
  try {
    const { redirect_url } = await api<{ redirect_url: string }>(`/api/v1/gateway-invoices/${props.invoice.id}/pay`, {
      method: 'POST', body: { gateway: method.value, phone: needsPhone.value ? phone.value.trim() : null },
    })
    window.location.href = redirect_url
  } catch (e) {
    const err = toApiError(e)
    error.value = Object.values(err.errors)[0]?.[0] ?? err.message
    if (err.status >= 500) toast.bad(error.value)
    busy.value = false
  }
}
</script>

<template>
  <UiModal v-model="open" :title="invoice ? `Pay ${invoice.number}` : 'Pay invoice'">
    <template v-if="invoice">
      <p class="text-2xl font-semibold">{{ fmtMinor(invoice.amount_minor, invoice.currency) }}</p>
      <p v-if="invoice.due_at" class="mt-1 text-sm text-muted">Due {{ fmtDate(invoice.due_at) }}</p>
      <p v-if="!usable.length" class="mt-5 rounded-lg bg-warn/10 px-3 py-2 text-sm text-warn">No payment method for {{ invoice.currency }} is available right now. Contact support.</p>
      <fieldset v-else class="mt-5 space-y-2">
        <legend class="mb-2 text-sm font-medium">Pay with</legend>
        <label v-for="g in usable" :key="g.key" class="flex cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm" :class="method === g.key ? 'border-signal' : 'border-line'">
          <input v-model="method" type="radio" name="pay-gateway" :value="g.key" class="accent-[var(--color-signal)]">
          <span class="font-medium">{{ g.label }}</span>
        </label>
      </fieldset>
      <div v-if="needsPhone && usable.length" class="mt-4">
        <label for="pay-phone" class="label">Mobile number</label>
        <input id="pay-phone" v-model="phone" inputmode="tel" autocomplete="tel" class="input mt-1.5 w-full" placeholder="01712345678">
        <p class="mt-1 text-xs text-muted">The gateway needs it for the receipt. We keep it for next time.</p>
      </div>
      <p v-if="error" class="mt-3 text-sm text-bad">{{ error }}</p>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn-ghost" @click="open = false">Not now</button>
        <button class="btn-primary" :disabled="busy || !method || !usable.length" @click="pay">{{ busy ? 'Opening…' : 'Continue to payment' }}</button>
      </div>
    </template>
  </UiModal>
</template>
