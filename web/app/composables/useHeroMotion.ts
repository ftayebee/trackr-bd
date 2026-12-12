/** localStorage key for the visitor's explicit choice: 'paused' or 'playing'. */
export const MOTION_KEY = 'trackr:motion'

/**
 * Shared "pause animation" state for the hero (WCAG 2.2.2). Server and first client render are
 * always "playing", so hydration matches; `initMotion` applies the stored choice after mount.
 * Visitors who prefer reduced motion are treated as already paused and get no toggle.
 */
export function useHeroMotion() {
  const paused = useState('hero-motion-paused', () => false)
  const reducedMotion = useState('hero-motion-reduced', () => false)

  function initMotion() {
    reducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches
    let stored: string | null = null
    try { stored = localStorage.getItem(MOTION_KEY) } catch { /* storage blocked */ }
    paused.value = reducedMotion.value || stored === 'paused'
  }

  function toggleMotion() {
    paused.value = !paused.value
    try { localStorage.setItem(MOTION_KEY, paused.value ? 'paused' : 'playing') } catch { /* storage blocked */ }
  }

  return { paused, reducedMotion, initMotion, toggleMotion }
}
