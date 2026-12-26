import { describe, expect, it } from 'vitest'
import { faqItems, FAQ_IDS } from '~/data/landing/faq'
import { COMPARE, compareCellText } from '~/data/landing/compare'
import { NAV } from '~/data/landing/nav'
import { flatten, LOCALES, makeT, MESSAGES } from '../messages'

const placeholders = (s: string) => [...s.matchAll(/\{(\w+)\}/g)].map(m => m[1]).sort()

describe('locale messages', () => {
  const en = new Map(flatten(MESSAGES.en))
  const bn = new Map(flatten(MESSAGES.bn))

  it('en and bn have the same keys', () => {
    expect([...bn.keys()].sort()).toEqual([...en.keys()].sort())
  })

  it.each(LOCALES)('%s has no empty values', (locale) => {
    const empty = flatten(MESSAGES[locale]).filter(([, v]) => !v.trim()).map(([k]) => k)
    expect(empty).toEqual([])
  })

  it('each bn message uses the same placeholders as its en message', () => {
    const drift = [...en].filter(([k, v]) => placeholders(v).join() !== placeholders(bn.get(k) ?? '').join()).map(([k]) => k)
    expect(drift).toEqual([])
  })

  it('uses only {name} placeholders, no other vue-i18n syntax', () => {
    // @ (linked messages) and | (plurals) would be parsed by vue-i18n but not by the tests' makeT.
    const special = LOCALES.flatMap(l => flatten(MESSAGES[l]).filter(([, v]) => /[@|]/.test(v)).map(([k]) => `${l}:${k}`))
    expect(special).toEqual([])
  })

  it('bn uses Latin digits', () => {
    expect(flatten(MESSAGES.bn).filter(([, v]) => /[০-৯]/.test(v)).map(([k]) => k)).toEqual([])
  })

  it.each(LOCALES)('%s names every header menu and item, and has no leftover ones', (locale) => {
    const used = NAV.flatMap(g => [`${g.id}.title`, ...g.items.flatMap(i => [`${g.id}.items.${i.id}.label`, `${g.id}.items.${i.id}.hint`])])
    const present = flatten(MESSAGES[locale]).map(([k]) => k).filter(k => k.startsWith('header.menu.'))
    expect(present.sort()).toEqual(used.map(k => `header.menu.${k}`).sort())
  })

  it.each(LOCALES)('%s renders every FAQ item and compare cell', (locale) => {
    const t = makeT(locale)
    expect(faqItems(t).map(f => f.id)).toEqual([...FAQ_IDS])
    for (const row of COMPARE.rows) for (const cell of row.cells) expect(compareCellText(t, cell)).toBeTruthy()
  })
})

describe('plan lineup copy', () => {
  it.each(LOCALES)('%s has a blurb for every plan and the Enterprise card', (locale) => {
    const keys = flatten(MESSAGES[locale]).map(([k]) => k)
    for (const k of ['plans.blurbs.free', 'plans.blurbs.pro', 'plans.blurbs.plus', 'plans.blurbs.business', 'plans.mostPopular', 'plans.perThousand', 'plans.currency', 'plans.billing', 'plans.monthly', 'plans.yearly', 'plans.save', 'plans.billedYearly', 'plans.billedMonthly', 'plans.enterprise.title', 'plans.enterprise.from', 'plans.enterprise.body', 'plans.enterprise.cta']) {
      expect(keys, `${locale} ${k}`).toContain(k)
    }
  })

  it('shows Pro in the compare table for about 500k requests', () => {
    const row = COMPARE.rows.find(r => r.id === 'around500k')!
    expect(row.cells[0]).toEqual({ key: 'planPrice', params: { plan: 'Pro', price: '৳899' } })
  })
})
