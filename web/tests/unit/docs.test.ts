import { describe, expect, it } from 'vitest'
import { DOC_STEPS } from '~/data/docs/steps'
import { parseDocBody } from '~/utils/doc-body'
import { setupSteps } from '~/utils/setup-steps'
import type { Container } from '~/utils/types'
import { flatten, LOCALES, MESSAGES } from '../messages'

describe('docs', () => {
  it('has seven unique slugs in guide order', () => {
    expect(DOC_STEPS.map(s => s.slug)).toEqual([
      'create-gtm-server-container', 'create-trackr-container', 'connect-domain', 'point-gtm-to-domain',
      'add-meta', 'install-on-your-site', 'test-and-go-live',
    ])
    expect(new Set(DOC_STEPS.map(s => s.slug)).size).toBe(7)
  })

  it.each(LOCALES)('%s has a title, summary and body for every step, and the docs chrome', (locale) => {
    const flat = new Map(flatten(MESSAGES[locale]))
    for (const s of DOC_STEPS) {
      for (const part of ['title', 'summary', 'body']) {
        expect(flat.get(`docs.steps.${s.key}.${part}`)?.trim(), `${locale}: docs.steps.${s.key}.${part}`).toBeTruthy()
      }
    }
    for (const k of ['docs.title', 'docs.description', 'docs.intro', 'docs.menu', 'docs.prev', 'docs.next', 'docs.stepOf', 'header.nav.docs', 'footer.links.docs']) {
      expect(flat.get(k)?.trim(), `${locale}: ${k}`).toBeTruthy()
    }
  })

  it.each(LOCALES)('%s step bodies parse into blocks with no stray markup', (locale) => {
    for (const s of DOC_STEPS) {
      const body = new Map(flatten(MESSAGES[locale])).get(`docs.steps.${s.key}.body`)!
      const blocks = parseDocBody(body)
      expect(blocks.length, `${locale}:${s.key}`).toBeGreaterThan(1)
      const text = JSON.stringify(blocks)
      expect(text).not.toMatch(/<[a-z]/i)
    }
  })

  it('bn bodies have the same block shape as en, so the translation is complete', () => {
    for (const s of DOC_STEPS) {
      const shape = (l: 'en' | 'bn') => parseDocBody(new Map(flatten(MESSAGES[l])).get(`docs.steps.${s.key}.body`)!).map(b => `${b.type}:${'items' in b ? b.items.length : 1}`)
      expect(shape('bn'), s.key).toEqual(shape('en'))
    }
  })

  it('the app checklist links only to known docs pages', () => {
    const slugs = new Set(DOC_STEPS.map(s => `/docs/${s.slug}`))
    const steps = setupSteps({ has_config: false, domains: [], setup_progress: {}, first_request_at: null } as unknown as Container)
    for (const s of steps) expect(slugs.has(s.docs), s.docs).toBe(true)
  })
})

describe('parseDocBody', () => {
  it('reads headings, paragraphs, bullets, numbered steps, notes and bold', () => {
    expect(parseDocBody('## Where\nFirst para.\n\n- one\n- **two**\n1. a\n2. b\n> Careful.')).toEqual([
      { type: 'h', text: [{ text: 'Where', bold: false }] },
      { type: 'p', text: [{ text: 'First para.', bold: false }] },
      { type: 'ul', items: [[{ text: 'one', bold: false }], [{ text: 'two', bold: true }]] },
      { type: 'ol', items: [[{ text: 'a', bold: false }], [{ text: 'b', bold: false }]] },
      { type: 'note', text: [{ text: 'Careful.', bold: false }] },
    ])
  })

  it('treats html as text', () => {
    expect(parseDocBody('<b>x</b>')).toEqual([{ type: 'p', text: [{ text: '<b>x</b>', bold: false }] }])
  })
})

describe('the guide routes browser events through the server', () => {
  const steps = (lang: 'en' | 'bn') => (MESSAGES as any)[lang].docs.steps

  it('tells the reader to set server_container_url on the Google tag, in both languages', () => {
    for (const lang of ['en', 'bn'] as const) {
      expect(steps(lang).server_url.body, lang).toContain('server_container_url')
    }
  })

  it('tells the reader to send event_id as a GA4 event parameter, so the server copy can deduplicate', () => {
    for (const lang of ['en', 'bn'] as const) {
      expect(steps(lang).meta.body, lang).toMatch(/event parameter[^\n]*event_id/i)
    }
  })
})

describe('the guide names the plans with a request log', () => {
  it.each(['en', 'bn'] as const)('%s test step mentions Plus', (lang) => {
    expect((MESSAGES as any)[lang].docs.steps.test.body).toMatch(/Pro, Plus/)
  })
})
