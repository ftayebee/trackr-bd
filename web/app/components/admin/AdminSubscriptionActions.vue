<script setup lang="ts">
import type { BillingPeriod } from '~/utils/billing-periods'
import type { AdminPlan, AdminSubscription } from '~/utils/admin-types'

const props = defineProps<{ sub: AdminSubscription, compact?: boolean }>()
const emit = defineEmits<{ updated: [AdminSubscription] }>()

const toast = useToast()
const busy = ref(false)
const changeOpen = ref(false)
const cancelOpen = ref(false)
const plans = ref<AdminPlan[]>([])
const change = reactive({ plan: '', interval: 'month' as BillingPeriod, proration: 'now' as 'now' | 'next_period' })
const cancelWhen = ref<'now' | 'period_end'>('period_end')
const errors = ref<Record<string, string[]>>({})

const live = computed(() => ['active', 'trialing', 'past_due', 'paused'].includes(props.sub.status) && !!props.sub.container && !props.sub.container.deleted)
const paused = computed(() => props.sub.status === 'paused')

async function openChange() {
  if (!plans.value.length) plans.value = (await api<{ data: AdminPlan[] }>('/api/v1/admin/plans')).data.filter(p => !p.retired)
  change.plan = props.sub.plan?.code ?? 'pro'
  change.interval = props.sub.interval ?? 'month'
  errors.value = {}
  changeOpen.value = true
}

async function call(path: string, body: Record<string, unknown> | null, done: string) {
  busy.value = true
  errors.value = {}
  try {
    const res = await api<{ data: AdminSubscription }>(`/api/v1/admin/subscriptions/${props.sub.id}/${path}`, { method: 'POST', body: body ?? undefined })
    emit('updated', res.data)
    toast.ok(done)
    changeOpen.value = false
    cancelOpen.value = false
  } catch (e) {
    const err = toApiError(e)
    errors.value = err.errors
    toast.bad(Object.values(err.errors)[0]?.[0] ?? err.message)
  } finally { busy.value = false }
}
</script>

<template>
  <div class="flex flex-wrap items-center gap-2" @click.stop>
    <template v-if="live">
      <button class="btn-ghost px-2.5 py-1 text-xs" :disabled="busy" @click="openChange">Change plan</button>
      <button v-if="paused" class="btn-ghost px-2.5 py-1 text-xs" :disabled="busy" @click="call('resume', null, 'Subscription resumed')">Resume</button>
      <button v-else-if="!compact" class="btn-ghost px-2.5 py-1 text-xs" :disabled="busy" @click="confirm('Pause billing now? The container moves to Free until resumed.') && call('pause', null, 'Subscription paused')">Pause</button>
      <button class="btn-ghost px-2.5 py-1 text-xs text-bad" :disabled="busy" @click="cancelOpen = true">Cancel</button>
    </template>
    <a :href="sub.paddle_url" target="_blank" rel="noopener" class="btn-ghost px-2.5 py-1 text-xs">Open in Paddle ↗</a>

    <UiModal v-model="changeOpen" title="Change plan">
      <form class="space-y-4" @submit.prevent="call('change-plan', { plan: change.plan, interval: change.plan === 'free' ? null : change.interval, proration: change.proration }, 'Plan changed')">
        <UiField id="sub-plan" label="Plan" :error="errors.plan">
          <select id="sub-plan" v-model="change.plan" class="input mt-1.5 w-full">
            <option v-for="p in plans" :key="p.code" :value="p.code">{{ p.name }}</option>
          </select>
        </UiField>
        <UiField v-if="change.plan !== 'free'" id="sub-interval" label="Interval" :error="errors.interval">
          <select id="sub-interval" v-model="change.interval" class="input mt-1.5 w-full">
            <option value="month">Monthly</option>
            <option value="quarter">3 months (taka only)</option>
            <option value="half">6 months (taka only)</option>
            <option value="year">Yearly</option>
          </select>
        </UiField>
        <fieldset v-if="change.plan !== 'free'">
          <legend class="label">Billing for the change</legend>
          <label class="mt-2 flex items-start gap-2 text-sm"><input v-model="change.proration" type="radio" value="now" class="mt-1"> <span>Charge or credit the difference now</span></label>
          <label class="mt-1 flex items-start gap-2 text-sm"><input v-model="change.proration" type="radio" value="next_period" class="mt-1"> <span>Add the difference to the next bill</span></label>
        </fieldset>
        <p v-else class="text-sm text-muted">Moving to Free cancels the subscription at the end of the paid period.</p>
        <p class="text-xs text-faint">The plan changes at once in both cases.</p>
        <div class="flex justify-end gap-2">
          <button type="button" class="btn-ghost" @click="changeOpen = false">Cancel</button>
          <button class="btn-primary" :disabled="busy">Change plan</button>
        </div>
      </form>
    </UiModal>

    <UiModal v-model="cancelOpen" title="Cancel subscription">
      <label class="flex items-start gap-2 text-sm"><input v-model="cancelWhen" type="radio" value="period_end" class="mt-1"> <span>At the end of the paid period{{ sub.next_billed_at ? ` (${fmtDate(sub.next_billed_at)})` : '' }}</span></label>
      <label class="mt-2 flex items-start gap-2 text-sm"><input v-model="cancelWhen" type="radio" value="now" class="mt-1"> <span>Now: the container moves to Free at once. No refund is made; refund from Invoices if needed.</span></label>
      <div class="mt-6 flex justify-end gap-2">
        <button class="btn-ghost" @click="cancelOpen = false">Keep</button>
        <button class="btn-danger" :disabled="busy" @click="call('cancel', { when: cancelWhen }, 'Subscription canceled')">Cancel subscription</button>
      </div>
    </UiModal>
  </div>
</template>
