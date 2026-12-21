export interface PageMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

/**
 * A paginated admin list bound to the route query: page, q and any filters live in the URL,
 * so a list can be bookmarked, shared and restored with the back button.
 */
export function useAdminList<T>(path: string | (() => string), filterKeys: string[] = [], options: { enabled?: () => boolean } = {}) {
  const route = useRoute()
  const router = useRouter()
  const rows = ref<T[]>([]) as Ref<T[]>
  const meta = ref<PageMeta | null>(null)
  const loading = ref(false)
  const error = ref('')

  const query = computed(() => {
    const q: Record<string, string> = {}
    for (const key of ['page', 'q', ...filterKeys]) {
      const v = route.query[key]
      if (typeof v === 'string' && v !== '') q[key] = v
    }
    return q
  })

  async function reload() {
    // A page showing one of two sources keeps the hidden one's list idle.
    if (options.enabled && !options.enabled()) return
    loading.value = true
    error.value = ''
    try {
      const res = await api<{ data: T[], meta: PageMeta }>(typeof path === 'function' ? path() : path, { query: query.value })
      rows.value = res.data
      meta.value = res.meta
    } catch (e) {
      error.value = toApiError(e).message
    } finally {
      loading.value = false
    }
  }

  function setQuery(patch: Record<string, string | null | undefined>) {
    const next: Record<string, string> = { ...query.value }
    for (const [k, v] of Object.entries(patch)) {
      if (v === null || v === undefined || v === '') delete next[k]
      else next[k] = v
    }
    if (!('page' in patch)) delete next.page
    // Keep query keys this list does not own (a page's ?tab=, for one).
    const own = ['page', 'q', ...filterKeys]
    const others = Object.fromEntries(Object.entries(route.query).filter(([k]) => !own.includes(k)))
    router.replace({ query: { ...others, ...next } })
  }

  function setPage(page: number) {
    setQuery({ page: page > 1 ? String(page) : null })
  }

  watch([query, () => options.enabled?.() ?? true], reload, { immediate: true, deep: true })

  return { rows, meta, query, loading, error, reload, setPage, setQuery }
}
