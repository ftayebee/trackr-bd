import { expect, test } from '@playwright/test'
import { SOURCES } from '../../app/data/landing/sources'
import { COMPETITOR_LIMITS } from '../../app/data/landing/limits'
import { COMPARE } from '../../app/data/landing/compare'
import { LOCALES, PATHS } from '../messages'

const hostOf = (url: string) => new URL(url).hostname

// Hosts the page cites as sources, derived from the data modules (exact match only).
const SOURCE_HOSTS = new Set([
  ...Object.values(SOURCES).map(s => hostOf(s.url)),
  ...COMPETITOR_LIMITS.map(c => hostOf(c.source)),
  ...COMPARE.sources.map(s => hostOf(s.url)),
])

// Reserved example domains and our own, matched with their subdomains.
const RESERVED = ['example.com', 'example.org', 'example', 'trackr.bd']

// Deliberate exceptions: the migration "old target", and the CA identifiers a CAA record names.
const EXACT = new Set(['usw.stape.io', 'letsencrypt.org', 'digicert.com'])

// Includes .php: a WordPress admin path (options-general.php) is a file, not a host.
const FILE_EXTENSIONS = /\.(php|png|jpe?g|webp|avif|svg|gif|ico|css|m?js|json|xml|txt|html|woff2?)$/i

function allowed(host: string): boolean {
  const h = host.toLowerCase()
  return SOURCE_HOSTS.has(h) || EXACT.has(h) || RESERVED.some(d => h === d || h.endsWith(`.${d}`))
}

for (const locale of LOCALES) test(`every hostname on the landing page (${locale}) is a reserved example host, ours, or a cited source`, async ({ request }, info) => {
  test.skip(info.project.name !== 'desktop', 'static HTML, checked once')
  const html = await (await request.get(PATHS[locale])).text()
  const visible = html
    .replace(/<script[\s\S]*?<\/script>/gi, '') // JSON-LD (@context, schema.org) and bundles
    .replace(/<style[\s\S]*?<\/style>/gi, '')
    .replace(/\sxmlns(?::\w+)?="[^"]*"/gi, '') // the XML namespace of inline SVGs, an identifier and not a link
    .replace(/\s(?:on\w+|type)="[^"]*"/gi, '') // inline handlers and MIME types look like hostnames
    .replace(/\s(?:src|srcset|imagesrcset|href|content)="\/[^"]*"/gi, '') // asset and in-site URLs
  const found = new Set(
    (visible.match(/\b(?:[a-z0-9][a-z0-9-]*\.)+[a-z]{2,}\b/gi) ?? []).filter(t => !FILE_EXTENSIONS.test(t)),
  )
  expect(found.size).toBeGreaterThan(5) // the extractor is finding something
  expect([...found].filter(h => !allowed(h)).sort()).toEqual([])
})
