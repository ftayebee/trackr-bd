export default defineNuxtRouteMiddleware(async () => {
  const auth = useAuth()
  if (!auth.loaded) await auth.fetchMe()
  if (auth.user) return navigateTo('/app')
})
