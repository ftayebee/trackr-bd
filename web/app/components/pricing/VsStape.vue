<script setup lang="ts">
import { competitorBehaviour, COMPETITOR_LIMITS, limitPolicySentence } from '~/data/landing/limits'
import { shortCount, type PlanInfo } from '~/data/landing/plans'
import { firstPlanWith } from '~/data/pricing/features'
import { STAPE, volumeRows } from '~/data/pricing/stape'
import type { PeriodInfo } from '~/utils/billing-periods'

const props = defineProps<{ plans: PlanInfo[], bdtPerUsd: number, periods: PeriodInfo[], usd: boolean }>()

const { t } = useI18n()
const nf = new Intl.NumberFormat('en-US')
const taka = (n: number) => `৳${nf.format(Math.round(n))}`
const rows = computed(() => volumeRows(props.plans, props.bdtPerUsd))
const stapeLimits = COMPETITOR_LIMITS.find(c => c.name === 'Stape')!.source

// Trackr's side of the feature table, worked out from the plans on sale so it follows the admin's changes.
const facts = computed(() => {
  const p = props.plans
  const free = p.find(x => x.code === 'free') ?? p.find(x => !x.bdtMonth)
  const entry = p.find(x => x.bdtMonth > 0)
  const logged = p.filter(x => x.logsDays)
  const from = (key: string) => {
    const plan = firstPlanWith(p, key)
    return plan ? t('pricing.vs.fromPlan', { plan: plan.name }) : t('pricing.vs.notListed')
  }
  const periodNames = props.periods.map(x => t({ month: 'plans.monthly', quarter: 'plans.quarter', half: 'plans.half', year: 'plans.yearly' }[x.interval]))
  const maxDiscount = Math.max(0, ...props.periods.map(x => x.discount))
  return {
    free: free ? t('pricing.vs.freeTrackr', { n: shortCount(free.requests) }) : t('pricing.vs.notListed'),
    entry: entry ? t('pricing.vs.entry', { plan: entry.name, price: taka(entry.bdtMonth), n: shortCount(entry.requests) }) : '—',
    billing: maxDiscount ? t('pricing.vs.billingTrackr', { list: periodNames.join(', '), pct: maxDiscount }) : periodNames.join(', '),
    logs: logged.length ? t('pricing.vs.logsTrackr', { plan: logged[0]!.name, first: logged[0]!.logsDays!, max: Math.max(...logged.map(x => x.logsDays!)) }) : '—',
    domains: t('pricing.vs.domainsTrackr', { max: Math.max(...p.map(x => x.domains)) }),
    cookie: from('cookie_keeper'),
    bots: from('bot_detection'),
    alerts: t('pricing.vs.alertsTrackr', { email: from('alerts_email'), slack: from('alerts_slack') }),
  }
})

const table = computed(() => [
  { id: 'realSgtm', trackr: t('compare.cells.yesGoogleImage'), stape: t('compare.cells.yes') },
  { id: 'currency', trackr: t(props.usd ? 'pricing.vs.currencyTrackrUsd' : 'pricing.vs.currencyTrackr'), stape: t('pricing.vs.currencyStape') },
  { id: 'payment', trackr: t('pricing.vs.paymentTrackr'), stape: t('pricing.vs.paymentStape') },
  { id: 'freePlan', trackr: facts.value.free, stape: t('pricing.vs.freeStape') },
  { id: 'entryPlan', trackr: facts.value.entry, stape: t('pricing.vs.entry', { plan: 'Pro', price: '$20', n: '500k' }) },
  { id: 'billing', trackr: facts.value.billing, stape: t('pricing.vs.billingStape', { pct: STAPE.yearlyDiscount }) },
  { id: 'logs', trackr: facts.value.logs, stape: t('pricing.vs.logsStape') },
  { id: 'domains', trackr: facts.value.domains, stape: t('pricing.vs.domainsStape') },
  { id: 'cookieKeeper', trackr: facts.value.cookie, stape: t('pricing.vs.fromPlan', { plan: 'Pro' }) },
  { id: 'botDetection', trackr: facts.value.bots, stape: t('pricing.vs.fromPlan', { plan: 'Pro' }) },
  { id: 'alerts', trackr: facts.value.alerts, stape: t('pricing.vs.alertsStape') },
  { id: 'overLimit', trackr: limitPolicySentence(t), stape: competitorBehaviour(t, 'Stape') },
  { id: 'dns', trackr: t('pricing.vs.dnsTrackr'), stape: t('compare.cells.notShownPublicly') },
  { id: 'language', trackr: t('pricing.vs.languageTrackr'), stape: t('pricing.vs.languageStape') },
])
</script>

<template>
  <div>
    <h3 class="font-display text-xl font-semibold text-fg">{{ t('pricing.vs.volumeTitle') }}</h3>
    <p class="mt-2 max-w-3xl text-sm leading-relaxed text-muted">{{ t('pricing.vs.volumeLede', { rate: bdtPerUsd.toFixed(2) }) }}</p>

    <div class="mt-6 relative overflow-x-auto rounded-2xl border border-line" role="region" :aria-label="t('pricing.vs.volumeTitle')" tabindex="0" data-testid="vs-volume">
      <table class="w-full min-w-[720px] border-collapse text-left text-sm">
        <thead>
          <tr>
            <th scope="col" class="px-5 py-3 font-medium text-muted">{{ t('pricing.vs.requests') }}</th>
            <th scope="col" class="bg-signal/5 px-5 py-3 font-display font-semibold text-fg">Trackr</th>
            <th scope="col" class="px-5 py-3 font-display font-semibold text-fg">Stape</th>
            <th scope="col" class="px-5 py-3 font-medium text-muted">{{ t('pricing.vs.difference') }}</th>
          </tr>
        </thead>
        <tbody class="mono text-[13px]">
          <tr v-for="r in rows" :key="r.requests" class="border-t border-line">
            <th scope="row" class="px-5 py-3 font-medium text-fg">{{ shortCount(r.requests) }}</th>
            <td class="bg-signal/5 px-5 py-3 text-fg">
              <template v-if="r.trackr">
                <span class="font-sans font-medium">{{ r.trackr.name }}</span> · {{ r.trackrBdt ? `${taka(r.trackrBdt)} ${t('plans.perMonth')}` : t('pricing.vs.free') }}
              </template>
              <span v-else class="text-muted">{{ t('pricing.vs.quote') }}</span>
            </td>
            <td class="px-5 py-3 text-muted">
              <template v-if="r.stape">
                <span class="font-sans font-medium text-fg">{{ r.stape.name }}</span> ·
                <template v-if="r.stapeUsd">${{ r.stapeUsd }} {{ t('plans.perMonth') }} <span class="text-[11px]">(≈ {{ taka(r.stapeBdt!) }})</span></template>
                <template v-else>{{ t('pricing.vs.free') }}</template>
              </template>
              <span v-else>{{ t('pricing.vs.quote') }}</span>
            </td>
            <td class="px-5 py-3">
              <span v-if="r.savePct !== null && r.savePct > 0" class="font-semibold text-signal">{{ t('pricing.vs.less', { pct: r.savePct }) }}</span>
              <span v-else-if="r.savePct !== null && r.savePct < 0" class="text-muted">{{ t('pricing.vs.more', { pct: -r.savePct }) }}</span>
              <span v-else-if="r.trackr && !r.stape" class="text-muted">{{ t('pricing.vs.stapeQuote') }}</span>
              <span v-else class="text-muted">—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p class="mt-3 text-xs leading-relaxed text-muted">{{ t('pricing.vs.yearlyNote', { pro: '$17', business: '$83', enterprise: '$167' }) }}</p>

    <h3 class="mt-14 font-display text-xl font-semibold text-fg">{{ t('pricing.vs.featureTitle') }}</h3>
    <!-- Phones: one card per row; a three-column table is too cramped there. -->
    <dl class="mt-6 space-y-3 sm:hidden">
      <div v-for="row in table" :key="row.id" class="card p-4 text-sm">
        <dt class="font-medium text-fg">{{ t(`pricing.vs.rows.${row.id}`) }}</dt>
        <dd class="mt-2 leading-relaxed text-fg"><span class="mono mr-1 text-[11px] text-signal">Trackr</span> {{ row.trackr }}</dd>
        <dd class="mt-1 leading-relaxed text-muted"><span class="mono mr-1 text-[11px]">Stape</span> {{ row.stape }}</dd>
      </div>
    </dl>
    <div class="mt-6 hidden relative overflow-x-auto rounded-2xl border border-line sm:block" role="region" :aria-label="t('pricing.vs.featureTitle')" tabindex="0" data-testid="vs-features">
      <table class="w-full min-w-[720px] border-collapse text-left text-sm">
        <thead>
          <tr>
            <th scope="col" class="sticky left-0 z-10 bg-ink px-5 py-3 font-medium text-muted"><span class="sr-only">{{ t('compare.feature') }}</span></th>
            <th scope="col" class="bg-signal/5 px-5 py-3 font-display font-semibold text-fg">Trackr</th>
            <th scope="col" class="px-5 py-3 font-display font-semibold text-fg">Stape</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in table" :key="row.id" class="border-t border-line align-top">
            <th scope="row" class="sticky left-0 z-10 w-48 bg-ink px-5 py-4 font-medium text-fg">{{ t(`pricing.vs.rows.${row.id}`) }}</th>
            <td class="bg-signal/5 px-5 py-4 leading-relaxed text-fg">{{ row.trackr }}</td>
            <td class="px-5 py-4 leading-relaxed text-muted">{{ row.stape }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="card mt-6 p-5 text-sm leading-relaxed text-muted">
      <p><span class="font-medium text-fg">{{ t('pricing.vs.aheadTitle') }}</span> {{ t('pricing.vs.ahead') }}</p>
    </div>

    <p class="mt-6 text-xs text-muted">
      {{ t('pricing.vs.checked', { date: STAPE.checkedOn }) }}
      <a :href="STAPE.source" target="_blank" rel="noopener noreferrer" class="text-server underline underline-offset-2">{{ t('compare.sourceNames.pricing', { name: 'Stape' }) }}<span class="sr-only"> {{ t('common.opensInNewTab') }}</span></a>,
      <a :href="stapeLimits" target="_blank" rel="noopener noreferrer" class="text-server underline underline-offset-2">{{ t('compare.sourceNames.requestLimits', { name: 'Stape' }) }}<span class="sr-only"> {{ t('common.opensInNewTab') }}</span></a>.
    </p>
  </div>
</template>
