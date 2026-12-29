/**
 * Light / dark / system theme for the console (dashboard, admin, sign-in pages).
 * The choice lives in localStorage per browser; the inline script in nuxt.config applies it
 * before first paint, and this keeps <html> in step after that.
 */
export type ThemeChoice = 'system' | 'light' | 'dark'

export const THEME_KEY = 'trackr-theme'
const CONSOLE_PREFIXES = ['/app', '/admin', '/login', '/register', '/forgot-password', '/reset-password', '/verify-email', '/two-factor', '/invitations', '/unsubscribe']

export function isConsolePath(path: string): boolean {
  return CONSOLE_PREFIXES.some(p => path === p || path.startsWith(`${p}/`))
}

export function resolveTheme(choice: ThemeChoice, prefersDark: boolean): 'light' | 'dark' {
  return choice === 'system' ? (prefersDark ? 'dark' : 'light') : choice
}

export function useTheme() {
  const choice = useState<ThemeChoice>('theme-choice', () => 'system')
  const resolved = useState<'light' | 'dark'>('theme-resolved', () => 'dark')

  function apply() {
    if (import.meta.server) return
    const dark = window.matchMedia('(prefers-color-scheme: dark)').matches
    resolved.value = resolveTheme(choice.value, dark)
    const cl = document.documentElement.classList
    cl.toggle('theme-light', resolved.value === 'light')
    cl.toggle('theme-dark', resolved.value === 'dark')
  }

  function set(next: ThemeChoice) {
    choice.value = next
    try { localStorage.setItem(THEME_KEY, next) } catch {}
    apply()
  }

  return { choice, resolved, set, apply }
}
