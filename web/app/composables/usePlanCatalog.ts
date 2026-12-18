import { PLANS, catalogFromApi, planFromApi, type ApiPlan } from '~/data/landing/plans'

/**
 * Every plan on sale, from GET /api/v1/plans, so a plan an admin adds or changes shows on the marketing pages. Until
 * the list loads (or if it cannot), the built-in lineup stands in. One copy per page load, shared by every component.
 */
export function usePlanCatalog() {
  const raw = useState<ApiPlan[] | null>('plan-catalog', () => null)
  async function load() {
    try {
      const r = await $fetch<{ data: ApiPlan[] }>('/api/v1/plans')
      if (r.data?.length) raw.value = r.data
    } catch {
      // Keep the built-in lineup.
    }
    return true
  }
  const plans = computed(() => (raw.value ? raw.value.map(planFromApi) : PLANS))
  const catalog = computed(() => (raw.value ? catalogFromApi(raw.value) : undefined))
  return { plans, catalog, load, live: computed(() => raw.value !== null) }
}
