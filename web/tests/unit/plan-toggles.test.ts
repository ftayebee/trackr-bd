import { describe, expect, it } from 'vitest'
import { PLANS, shownPrice } from '~/data/landing/plans'
import { DEFAULT_PERIODS } from '~/utils/billing-periods'

const plan = (code: string) => PLANS.find(p => p.code === code)!

describe('homepage price for the chosen currency and billing period', () => {
  it('shows taka by the month', () => {
    expect(shownPrice(plan('pro'), 'BDT', 'month')).toEqual({ perMonth: '৳899', billed: null, months: 1, per1k: '৳1.80' })
    expect(shownPrice(plan('business'), 'BDT', 'month')).toEqual({ perMonth: '৳4,499', billed: null, months: 1, per1k: '৳0.90' })
  })

  it('shows a longer taka period as a month, with the total: monthly × months less the period discount', () => {
    expect(shownPrice(plan('pro'), 'BDT', 'quarter')).toEqual({ perMonth: '৳854', billed: '৳2,562', months: 3, per1k: '৳1.71' })
    expect(shownPrice(plan('pro'), 'BDT', 'half')).toEqual({ perMonth: '৳809', billed: '৳4,855', months: 6, per1k: '৳1.62' })
    expect(shownPrice(plan('pro'), 'BDT', 'year')).toEqual({ perMonth: '৳746', billed: '৳8,954', months: 12, per1k: '৳1.49' })
    expect(shownPrice(plan('plus'), 'BDT', 'year')).toEqual({ perMonth: '৳1,244', billed: '৳14,930', months: 12, per1k: '৳0.83' })
    expect(shownPrice(plan('business'), 'BDT', 'year')).toEqual({ perMonth: '৳3,734', billed: '৳44,810', months: 12, per1k: '৳0.75' })
  })

  it('uses the discounts the admin set', () => {
    const periods = DEFAULT_PERIODS.map(p => (p.interval === 'year' ? { ...p, discount: 20 } : p))
    expect(shownPrice(plan('pro'), 'BDT', 'year', undefined, periods).billed).toBe('৳8,630')
  })

  it('shows dollars, with cents only when needed', () => {
    expect(shownPrice(plan('pro'), 'USD', 'month')).toEqual({ perMonth: '$9', billed: null, months: 1, per1k: '$0.018' })
    expect(shownPrice(plan('pro'), 'USD', 'year')).toEqual({ perMonth: '$7.50', billed: '$90', months: 12, per1k: '$0.015' })
    expect(shownPrice(plan('plus'), 'USD', 'year')).toEqual({ perMonth: '$15.83', billed: '$190', months: 12, per1k: '$0.011' })
  })

  it('shows Free as zero, with no per-1k price', () => {
    expect(shownPrice(plan('free'), 'BDT', 'year')).toEqual({ perMonth: '৳0', billed: null, months: 12, per1k: null })
    expect(shownPrice(plan('free'), 'USD', 'month')).toEqual({ perMonth: '$0', billed: null, months: 1, per1k: null })
  })

  it('uses the price list from the API once loaded, so an admin\'s change shows everywhere on the card', () => {
    const catalog = { pro: { bdt: { month: 1099, quarter: 3132, year: 10990 }, usd: { month: 10, year: 100 } } }
    expect(shownPrice(plan('pro'), 'BDT', 'month', catalog)).toEqual({ perMonth: '৳1,099', billed: null, months: 1, per1k: '৳2.20' })
    expect(shownPrice(plan('pro'), 'BDT', 'quarter', catalog).billed).toBe('৳3,132')
    expect(shownPrice(plan('pro'), 'BDT', 'year', catalog)).toEqual({ perMonth: '৳916', billed: '৳10,990', months: 12, per1k: '৳1.83' })
    expect(shownPrice(plan('pro'), 'USD', 'month', catalog).perMonth).toBe('$10')
  })

  it('keeps the list price where the API has none', () => {
    const catalog = { pro: { bdt: { month: null, year: null }, usd: { month: null, year: null } } }
    expect(shownPrice(plan('pro'), 'BDT', 'month', catalog).perMonth).toBe('৳899')
    expect(shownPrice(plan('pro'), 'USD', 'year', catalog).billed).toBe('$90')
  })
})
