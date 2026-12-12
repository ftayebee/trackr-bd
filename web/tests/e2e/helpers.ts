import type { Page } from '@playwright/test'

/** Collects every console error and uncaught page error. Call before navigating. */
export function collectConsoleErrors(page: Page): string[] {
  const errors: string[] = []
  page.on('console', (msg) => {
    if (msg.type() === 'error') errors.push(msg.text())
  })
  page.on('pageerror', (err) => errors.push(err.message))
  return errors
}

/**
 * Waits until Nuxt has finished hydrating. Interacting earlier is unreliable: Vue's hydration
 * re-applies v-model values to the DOM, which discards anything a test filled in beforehand.
 */
export async function waitForHydration(page: Page): Promise<void> {
  await page.waitForFunction(() => {
    const nuxt = (window as unknown as { useNuxtApp?: () => { isHydrating: boolean } }).useNuxtApp?.()
    return nuxt !== undefined && nuxt.isHydrating === false
  })
}
