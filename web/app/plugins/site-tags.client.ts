import type { TrackingIds } from '~/composables/usePlatform'
import { installSiteTags, isAdminPath, trackPageView, type SiteTag } from '~/utils/site-tags'

/**
 * Loads trackr.bd's own GTM, Meta Pixel and Google Ads tags (Admin → Settings → Tracking tags) on every page but the
 * admin panel, once per visit, and records a page view on each later client-side navigation.
 */
export default defineNuxtPlugin((nuxtApp) => {
  const router = useRouter()
  const { load } = usePlatform()
  let started = false
  let ids: TrackingIds | null = null
  let tags: SiteTag[] = []
  let lastPath = ''

  async function start(path: string) {
    if (started || isAdminPath(path)) return
    started = true
    ids = (await load())?.tracking ?? null
    if (!ids) return
    tags = installSiteTags(ids)
    lastPath = router.currentRoute.value.path
  }

  nuxtApp.hook('app:mounted', () => { start(router.currentRoute.value.path) })
  // After the new page has rendered, and its title is in place (unhead writes it on the next tick).
  nuxtApp.hook('page:finish', () => {
    setTimeout(() => {
      const path = router.currentRoute.value.path
      if (!started) {
        start(path)
        return
      }
      if (!ids || !tags.length || isAdminPath(path) || path === lastPath) return
      lastPath = path
      trackPageView(ids, tags)
    }, 0)
  })
})
