<script setup lang="ts">
import type { AdminCustomerInvite, AdminPlan } from '~/utils/admin-types'
import { periodLabel, periodsFor, takaFor, type BillingPeriod } from '~/utils/billing-periods'

/**
 * Invite a new customer on a plan. Trackr makes their account, workspace and first container, issues the plan's
 * taka invoice, and emails a set-up link with the invoice attached as a PDF. From a plan request, the request is
 * marked won.
 */
const open = defineModel<boolean>({ default: false })
const props = defineProps<{ prefill?: { name?: string, email?: string, company?: string | null }, planRequestId?: number }>()
const emit = defineEmits<{ invited: [invite: AdminCustomerInvite] }>()
const toast = useToast()
const platform = usePlatform()

const plans = ref<AdminPlan[]>([])
const blank = () => ({
  name: props.prefill?.name ?? '', email: props.prefill?.email ?? '', company: props.prefill?.company ?? '',
  plan: '', interval: 'month' as BillingPeriod, due_days: 7, container_name: '', message: '',
})
const form = reactive(blank())
const errors = ref<Record<string, string[]>>({})
const error = ref('')
const busy = ref(false)

watch(open, async (v) => {
  if (!v) return
  Object.assign(form, blank())
  errors.value = {}
  error.value = ''
  await platform.load()
  if (!plans.value.length) {
    try {
      plans.value = (await api<{ data: AdminPlan[] }>('/api/v1/admin/plans')).data
        .filter(p => p.code !== 'free' && !p.retired && p.price_bdt_month)
    } catch (e) { error.value = toApiError(e).message }
  }
}, { immediate: true })

const periods = computed(() => periodsFor('BDT', platform.info.value?.billing?.periods))
const hidden = computed(() => plans.value.filter(p => !p.public))
const publicPlans = computed(() => plans.value.filter(p => p.public))
const chosen = computed(() => plans.value.find(p => p.code === form.plan) ?? null)
const total = computed(() => {
  const period = periods.value.find(p => p.interval === form.interval)
  return chosen.value?.price_bdt_month && period ? takaFor(chosen.value.price_bdt_month / 100, period) : null
})
const err = (k: string) => errors.value[k]

async function submit() {
  busy.value = true
  errors.value = {}
  error.value = ''
  try {
    const res = await api<{ data: AdminCustomerInvite }>('/api/v1/admin/customer-invites', {
      method: 'POST',
      body: { ...form, company: form.company || null, container_name: form.container_name || null, message: form.message || null, plan_request_id: props.planRequestId ?? null },
    })
    toast.ok(`Invitation and invoice ${res.data.invoice?.number ?? ''} sent to ${res.data.user?.email}`)
    emit('invited', res.data)
    open.value = false
  } catch (e) {
    const apiErr = toApiError(e)
    errors.value = apiErr.errors
    if (!Object.keys(apiErr.errors).length) error.value = apiErr.message
  } finally { busy.value = false }
}
</script>

<template>
  <UiModal v-model="open" title="Invite a new customer" wide>
    <form class="space-y-5" data-testid="invite-customer-form" @submit.prevent="submit">
      <p class="text-sm text-muted">
        Trackr creates their account, workspace and first container, issues the plan's invoice, and emails them a link to
        choose a password with the PDF invoice attached. The plan starts when they pay.
      </p>
      <div class="grid gap-4 sm:grid-cols-2">
        <UiField id="inv-name" label="Name" :error="err('name')">
          <input id="inv-name" v-model="form.name" class="input mt-1.5 w-full" required maxlength="120">
        </UiField>
        <UiField id="inv-email" label="Email" :error="err('email')">
          <input id="inv-email" v-model="form.email" type="email" class="input mt-1.5 w-full" required maxlength="255">
        </UiField>
        <UiField id="inv-company" label="Company (workspace name)" :error="err('company')">
          <input id="inv-company" v-model="form.company" class="input mt-1.5 w-full" maxlength="120" placeholder="Optional">
        </UiField>
        <UiField id="inv-container" label="First container" :error="err('container_name')">
          <input id="inv-container" v-model="form.container_name" class="input mt-1.5 w-full" maxlength="80" placeholder="Main container">
        </UiField>
      </div>
      <div class="grid gap-4 sm:grid-cols-3">
        <UiField id="inv-plan" label="Plan" :error="err('plan')">
          <select id="inv-plan" v-model="form.plan" class="input mt-1.5 w-full" required>
            <option value="" disabled>Choose a plan</option>
            <optgroup v-if="hidden.length" label="Hidden (custom) plans">
              <option v-for="p in hidden" :key="p.id" :value="p.code">{{ p.name }} · {{ fmtNumber(p.request_limit) }} req</option>
            </optgroup>
            <optgroup label="Public plans">
              <option v-for="p in publicPlans" :key="p.id" :value="p.code">{{ p.name }} · {{ fmtNumber(p.request_limit) }} req</option>
            </optgroup>
          </select>
        </UiField>
        <UiField id="inv-interval" label="Billing period" :error="err('interval')">
          <select id="inv-interval" v-model="form.interval" class="input mt-1.5 w-full">
            <option v-for="p in periods" :key="p.interval" :value="p.interval">{{ periodLabel(p.interval) }}{{ p.discount ? ` (−${p.discount}%)` : '' }}</option>
          </select>
        </UiField>
        <UiField id="inv-due" label="Payment terms" :error="err('due_days')">
          <select id="inv-due" v-model.number="form.due_days" class="input mt-1.5 w-full">
            <option v-for="d in [3, 7, 14, 30]" :key="d" :value="d">Due in {{ d }} days</option>
          </select>
        </UiField>
      </div>
      <p v-if="total !== null" class="rounded-lg border border-line bg-surface-2 px-4 py-3 text-sm" data-testid="invite-total">
        Invoice: <span class="font-semibold text-fg">৳{{ fmtNumber(total) }}</span>
        <span class="text-muted"> for {{ chosen?.name }}, {{ periodLabel(form.interval).toLowerCase() }}</span>
        <span v-if="chosen && !chosen.public" class="text-muted">. This hidden plan is also offered to them, so they can renew it.</span>
      </p>
      <UiField id="inv-message" label="Personal note in the email" :error="err('message')">
        <textarea id="inv-message" v-model="form.message" rows="3" class="input mt-1.5 w-full" maxlength="2000" placeholder="Optional" />
      </UiField>
      <p v-if="error" class="text-sm text-bad">{{ error }}</p>
      <div class="flex justify-end gap-2">
        <button type="button" class="btn-ghost" @click="open = false">Cancel</button>
        <button class="btn-primary" :disabled="busy || !form.plan"><UiSpinner v-if="busy" /> Send invitation and invoice</button>
      </div>
    </form>
  </UiModal>
</template>
