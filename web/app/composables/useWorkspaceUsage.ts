import type { WorkspaceUsage } from '~/utils/types'

export const USAGE_RANGES = [7, 30, 90] as const
export type UsageRange = typeof USAGE_RANGES[number]

/**
 * Requests, events and purchases of a workspace, or of one of its containers when `container` is not empty,
 * over the last `days`. Loads at once and again whenever an input changes. `onMissing` runs when the API does
 * not know the chosen container.
 */
export function useWorkspaceUsage(workspaceId: () => string, days: Ref<UsageRange>, container: () => string, onMissing?: () => void) {
  const usage = ref<WorkspaceUsage | null>(null)
  const error = ref('')
  const loading = ref(false)

  // Only the newest request may write: a slow answer to an earlier choice is dropped.
  let latest = 0
  async function load() {
    const request = ++latest
    loading.value = true
    error.value = ''
    try {
      const res = await api<{ data: WorkspaceUsage }>(`/api/v1/workspaces/${workspaceId()}/usage`, {
        query: { days: days.value, ...(container() ? { container: container() } : {}) },
      })
      if (request === latest) usage.value = res.data
    } catch (e) {
      if (request !== latest) return
      usage.value = null
      const { status, message } = toApiError(e)
      error.value = message
      if (status === 404 && container()) onMissing?.()
    } finally {
      if (request === latest) loading.value = false
    }
  }
  // Another workspace: drop the old one's numbers before the new ones load.
  watch(workspaceId, () => { usage.value = null }, { flush: 'sync' })
  watch([workspaceId, days, container], load, { immediate: true })

  return { usage, error, loading, load }
}
