import type { BillingPeriod, Currency } from '~/data/landing/plans'
import { periodsFor } from '~/utils/billing-periods'

/**
 * The currency and billing-period switches over the plan cards. The page is built in taka by the month; USD shows
 * only when the admin offers it, and the taka periods and their discounts are the admin's (Settings → Billing).
 */
export function usePriceToggles() {
  const { t } = useI18n()
  const { info: platform, load: loadPlatform } = usePlatform()
  const currency = ref<Currency>('BDT')
  const period = ref<BillingPeriod>('month')
  const currencies = computed<Currency[]>(() => (platform.value?.billing?.usd ? ['BDT', 'USD'] : ['BDT']))
  const takaPeriods = computed(() => platform.value?.billing?.periods)
  const periods = computed(() => periodsFor(currency.value, takaPeriods.value))
  watch(currencies, list => { if (!list.includes(currency.value)) currency.value = 'BDT' })
  watch(periods, list => { if (!list.some(x => x.interval === period.value)) period.value = 'month' })
  const periodName = (b: BillingPeriod) => t({ month: 'plans.monthly', quarter: 'plans.quarter', half: 'plans.half', year: 'plans.yearly' }[b])
  return { platform, loadPlatform, currency, period, currencies, takaPeriods, periods, periodName }
}
