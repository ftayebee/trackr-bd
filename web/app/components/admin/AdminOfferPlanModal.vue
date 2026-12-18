<script setup lang="ts">
import type { AdminPlan } from '~/utils/admin-types'

/**
 * Offer a plan to one customer. Pick a fixed plan (planId), or choose from the list. With a plan request, the request
 * is marked won.
 */
const open = defineModel<boolean>({ default: false })
const props = defineProps<{
  planId?: number
  planRequestId?: number
  customer?: { id: string, name: string, email: string | null } | null
  search?: string
}>()
const emit = defineEmits<{ offered: [plan: AdminPlan] }>()
const toast = useToast()

const customer = ref(props.customer ?? null)
const plans = ref<AdminPlan[]>([])
const chosen = ref<number | null>(props.planId ?? null)
const notify = ref(true)
const busy = ref(false)
const error = ref('')

watch(open, async (v) => {
  if (!v) return
  customer.value = props.customer ?? null
  chosen.value = props.planId ?? null
  error.value = ''
  if (!props.planId && !plans.value.length) {
    try {
      plans.value = (await api<{ data: AdminPlan[] }>('/api/v1/admin/plans')).data.filter(p => p.code !== 'free' && !p.retired)
    } catch (e) { error.value = toApiError(e).message }
  }
}, { immediate: true })

const hidden = computed(() => plans.value.filter(p => !p.public))
const publicPlans = computed(() => plans.value.filter(p => p.public))

async function submit() {
  if (!customer.value || !chosen.value) return
  busy.value = true
  error.value = ''
  try {
    const res = await api<{ data: AdminPlan }>(`/api/v1/admin/plans/${chosen.value}/offers`, {
      method: 'POST',
      body: { workspace_id: customer.value.id, plan_request_id: props.planRequestId ?? null, notify: notify.value },
    })
    toast.ok(`${res.data.name} offered to ${customer.value.name}`)
    emit('offered', res.data)
    open.value = false
  } catch (e) {
    const err = toApiError(e)
    error.value = Object.values(err.errors)[0]?.[0] ?? err.message
  } finally { busy.value = false }
}
</script>

<template>
  <UiModal v-model="open" title="Offer a plan to a customer" wide>
    <form class="space-y-5" @submit.prevent="submit">
      <div>
        <p class="label">Customer</p>
        <AdminCustomerPicker v-model="customer" class="mt-1.5" :initial="search" />
      </div>
      <div v-if="!planId">
        <label for="offer-plan" class="label">Plan</label>
        <select id="offer-plan" v-model="chosen" class="input mt-1.5 w-full">
          <option :value="null" disabled>Choose a plan</option>
          <optgroup v-if="hidden.length" label="Hidden (custom) plans">
            <option v-for="p in hidden" :key="p.id" :value="p.id">{{ p.name }} · {{ fmtNumber(p.request_limit) }} req · {{ p.price_bdt_month ? `৳${fmtNumber(p.price_bdt_month / 100)}/mo` : 'no taka price' }}</option>
          </optgroup>
          <optgroup label="Public plans">
            <option v-for="p in publicPlans" :key="p.id" :value="p.id">{{ p.name }} · {{ fmtNumber(p.request_limit) }} req</option>
          </optgroup>
        </select>
        <p class="mt-1.5 text-xs text-muted">
          No plan fits? <NuxtLink to="/admin/plans?new=1" class="text-signal hover:underline">Create a plan</NuxtLink>, untick “Show on the pricing page”, then offer it here.
        </p>
      </div>
      <label class="flex items-center gap-2 text-sm">
        <input v-model="notify" type="checkbox" class="h-4 w-4 accent-[var(--color-signal)]"> Email the customer that their plan is ready
      </label>
      <p class="text-xs text-muted">The plan shows in this customer's plan picker (marked “Custom for you”) and nobody else's. They pay for it like any plan. To give it free instead, use Comp on the container.</p>
      <p v-if="error" class="text-sm text-bad">{{ error }}</p>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost" @click="open = false">Cancel</button>
        <button class="btn-primary" :disabled="busy || !customer || !chosen">Offer plan</button>
      </div>
    </form>
  </UiModal>
</template>
