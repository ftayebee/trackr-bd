/**
 * The setup guide's steps, in order: the key the app's checklist uses and the URL slug of
 * its page under /docs (and /bn/docs). The docs pages and the container checklist both read
 * this, so they never drift apart.
 *
 * `group` is the step's section in the docs menu; `updated` is the day its text last changed
 * (docs.steps.<key> in the locale files): change it when you edit the text.
 */
export const DOC_STEPS = [
  { key: 'gtm_server', slug: 'create-gtm-server-container', group: 'start', updated: '2026-12-13' },
  { key: 'container', slug: 'create-trackr-container', group: 'start', updated: '2026-12-26' },
  { key: 'domain', slug: 'connect-domain', group: 'connect', updated: '2026-12-26' },
  { key: 'server_url', slug: 'point-gtm-to-domain', group: 'connect', updated: '2026-12-14' },
  { key: 'meta', slug: 'add-meta', group: 'connect', updated: '2026-12-14' },
  { key: 'install', slug: 'install-on-your-site', group: 'connect', updated: '2026-12-25' },
  { key: 'test', slug: 'test-and-go-live', group: 'live', updated: '2026-12-14' },
] as const

export type DocStep = typeof DOC_STEPS[number]
export type DocStepKey = DocStep['key']
export type DocGroup = DocStep['group']

export function docsPath(key: DocStepKey): string {
  return `/docs/${DOC_STEPS.find(s => s.key === key)!.slug}`
}
