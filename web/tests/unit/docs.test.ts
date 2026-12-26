import { describe, expect, it } from 'vitest'
import { DOC_STEPS } from '~/data/docs/steps'
import { parseDocBody } from '~/utils/doc-body'
import { filterSteps, formatDocDate, groupSteps, headingsOf } from '~/utils/docs-nav'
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
    for (const k of ['docs.title', 'docs.description', 'docs.intro', 'docs.menu', 'docs.prev', 'docs.next', 'docs.stepOf', 'docs.start', 'docs.home', 'docs.breadcrumb', 'docs.groups.start', 'docs.groups.connect', 'docs.groups.live', 'docs.search', 'docs.noResults', 'docs.onThisPage', 'docs.updated', 'docs.copy', 'docs.copied', 'header.menu.resources.items.docs.label', 'footer.links.docs']) {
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

describe('groupSteps', () => {
  it('sorts the guide into start, connect and live, keeping the step order', () => {
    expect(groupSteps(DOC_STEPS).map(g => [g.group, g.steps.map(s => s.key)])).toEqual([
      ['start', ['gtm_server', 'container']],
      ['connect', ['domain', 'server_url', 'meta', 'install']],
      ['live', ['test']],
    ])
  })

  it('leaves out groups with no steps', () => {
    expect(groupSteps(DOC_STEPS.filter(s => s.key === 'test')).map(g => g.group)).toEqual(['live'])
    expect(groupSteps([])).toEqual([])
  })
})

describe('filterSteps', () => {
  const texts = (l: 'en' | 'bn') => {
    const flat = new Map(flatten(MESSAGES[l]))
    return Object.fromEntries(DOC_STEPS.map(s => [s.key, `${flat.get(`docs.steps.${s.key}.title`)} ${flat.get(`docs.steps.${s.key}.summary`)}`]))
  }
  const keys = (l: 'en' | 'bn', query: string) => filterSteps(DOC_STEPS, texts(l), query).map(s => s.key)

  it('returns every step for an empty or blank query', () => {
    expect(keys('en', '')).toHaveLength(7)
    expect(keys('en', '   ')).toHaveLength(7)
  })

  it('matches the title and the summary, whatever the case', () => {
    expect(keys('en', 'FACEBOOK')).toEqual(['meta'])
    expect(keys('en', 'dns record')).toEqual(['domain'])
  })

  it('needs every word, in any order', () => {
    expect(keys('en', 'pixel  meta')).toEqual(['meta'])
    expect(keys('en', 'facebook wordpress')).toEqual([])
  })

  it('returns nothing when nothing matches', () => {
    expect(keys('en', 'zzz')).toEqual([])
  })

  it('finds a Bangla title, however its letters are encoded', () => {
    expect(keys('bn', 'সাবডোমেইন যুক্ত')).toEqual(['domain'])
    // "ড়" as one code point and as letter plus nukta are the same letter.
    const step = [{ key: 'a' }]
    expect(filterSteps(step, { a: '\u09DC' }, '\u09A1\u09BC')).toEqual(step)
  })
})

describe('headingsOf', () => {
  it('lists the section headings with position ids, as plain text', () => {
    expect(headingsOf('Intro.\n\n## Where **exactly**\n1. a\n\n## Next')).toEqual([
      { id: 'section-1', text: 'Where exactly', level: 2 },
      { id: 'section-2', text: 'Next', level: 2 },
    ])
  })

  it('takes only heading lines, not hashes inside text, lists or notes', () => {
    expect(headingsOf('Type ## here\n- ## bullet\n1. ## step\n> ## note')).toEqual([])
  })

  it('gives every step the same ids in both languages', () => {
    for (const s of DOC_STEPS) {
      const ids = (l: 'en' | 'bn') => headingsOf(new Map(flatten(MESSAGES[l])).get(`docs.steps.${s.key}.body`)!).map(h => h.id)
      expect(ids('en').length, s.key).toBeGreaterThan(0)
      expect(ids('bn'), s.key).toEqual(ids('en'))
      expect(new Set(ids('en')).size, s.key).toBe(ids('en').length)
    }
  })
})

describe('the "last updated" dates', () => {
  it('are real calendar dates', () => {
    for (const s of DOC_STEPS) expect(new Date(s.updated).toISOString().slice(0, 10), s.key).toBe(s.updated)
  })

  it('read in the page language, with Latin digits', () => {
    expect(formatDocDate('2026-12-26', 'en')).toBe('26 December 2026')
    expect(formatDocDate('2026-12-26', 'bn')).toMatch(/^26 ডিসেম্বর,? 2026$/)
  })
})
