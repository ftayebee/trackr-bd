import { PLANS, catalogFromApi, planFromApi, shortCount, type ApiPlan } from '~/data/landing/plans'

let pending: Promise<boolean> | null = null

/**
 * Every plan on sale, from GET /api/v1/plans, so a plan an admin adds or changes shows on the marketing pages. Until
 * the list loads (or if it cannot), the built-in lineup stands in. One copy per page load, shared by every component:
 * in the browser, sections that call load() at the same time share one request.
 */
export function usePlanCatalog() {
  const raw = useState<ApiPlan[] | null>('plan-catalog', () => null)
  async function fetchList() {
    try {
      const r = await $fetch<{ data: ApiPlan[] }>('/api/v1/plans')
      if (r.data?.length) raw.value = r.data
    } catch {
      // Keep the built-in lineup.
    }
    return true
  }
  function load() {
    if (import.meta.server) return fetchList()
    pending ??= fetchList().finally(() => { pending = null })
    return pending
  }
  const plans = computed(() => (raw.value ? raw.value.map(planFromApi) : PLANS))
  const catalog = computed(() => (raw.value ? catalogFromApi(raw.value) : undefined))
  /** The Free plan's monthly requests, short ("15k"), as the price list has them. */
  const freeRequests = computed(() => shortCount((plans.value.find(p => p.code === 'free') ?? PLANS[0]!).requests))
  return { plans, catalog, load, freeRequests, live: computed(() => raw.value !== null) }
}
