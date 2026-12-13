/**
 * The setup guide's steps, in order: the key the app's checklist uses and the URL slug of
 * its page under /docs (and /bn/docs). The docs pages and the container checklist both read
 * this, so they never drift apart.
 */
export const DOC_STEPS = [
  { key: 'gtm_server', slug: 'create-gtm-server-container' },
  { key: 'container', slug: 'create-trackr-container' },
  { key: 'domain', slug: 'connect-domain' },
  { key: 'server_url', slug: 'point-gtm-to-domain' },
  { key: 'meta', slug: 'add-meta' },
  { key: 'install', slug: 'install-on-your-site' },
  { key: 'test', slug: 'test-and-go-live' },
] as const

export type DocStepKey = typeof DOC_STEPS[number]['key']

export function docsPath(key: DocStepKey): string {
  return `/docs/${DOC_STEPS.find(s => s.key === key)!.slug}`
}
