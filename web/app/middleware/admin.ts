/** Admin area: platform admins with confirmed two-factor sign-in (the API enforces the same). */
export default defineNuxtRouteMiddleware(async (to) => {
  const auth = useAuth()
  if (!auth.loaded) await auth.fetchMe()
  if (!auth.user) return navigateTo({ path: '/login', query: { redirect: to.fullPath } })
  if (!auth.user.is_admin) return navigateTo('/app')
  try {
    await api('/api/v1/admin/ping')
  } catch (e: any) {
    if (toApiError(e).status === 403 && e?.data?.error === 'two_factor_required') {
      return navigateTo('/app/settings?setup2fa=1')
    }
    return navigateTo('/app')
  }
})
