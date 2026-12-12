import { isConsolePath, THEME_KEY, type ThemeChoice } from '~/composables/useTheme'

export default defineNuxtPlugin((nuxtApp) => {
  const theme = useTheme()
  try {
    const saved = localStorage.getItem(THEME_KEY) as ThemeChoice | null
    if (saved === 'light' || saved === 'dark' || saved === 'system') theme.choice.value = saved
  } catch {}
  theme.apply()

  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => theme.apply())
  // Another tab changed the theme.
  window.addEventListener('storage', (e) => {
    if (e.key !== THEME_KEY) return
    theme.choice.value = (e.newValue as ThemeChoice) || 'system'
    theme.apply()
  })

  const router = useRouter()
  const mark = (path: string) => document.documentElement.classList.toggle('console', isConsolePath(path))
  mark(router.currentRoute.value.path)
  router.afterEach(to => mark(to.path))
  nuxtApp.hook('app:mounted', () => mark(router.currentRoute.value.path))
})
