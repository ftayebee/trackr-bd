import { describe, expect, it } from 'vitest'
import { PLANS, shownPrice, yearlySavingPercent } from '~/data/landing/plans'

const plan = (code: string) => PLANS.find(p => p.code === code)!

describe('homepage price for the chosen currency and billing period', () => {
  it('shows taka by the month', () => {
    expect(shownPrice(plan('pro'), 'BDT', 'month')).toEqual({ perMonth: '৳999', billedYearly: null, per1k: '৳3.33' })
    expect(shownPrice(plan('business'), 'BDT', 'month')).toEqual({ perMonth: '৳4,999', billedYearly: null, per1k: '৳1.00' })
  })

  it('shows yearly taka as a month, with the yearly total', () => {
    expect(shownPrice(plan('pro'), 'BDT', 'year')).toEqual({ perMonth: '৳833', billedYearly: '৳9,990', per1k: '৳2.78' })
    expect(shownPrice(plan('plus'), 'BDT', 'year')).toEqual({ perMonth: '৳1,666', billedYearly: '৳19,990', per1k: '৳1.67' })
    expect(shownPrice(plan('business'), 'BDT', 'year')).toEqual({ perMonth: '৳4,166', billedYearly: '৳49,990', per1k: '৳0.83' })
  })

  it('shows dollars, with cents only when needed', () => {
    expect(shownPrice(plan('pro'), 'USD', 'month')).toEqual({ perMonth: '$9', billedYearly: null, per1k: '$0.030' })
    expect(shownPrice(plan('pro'), 'USD', 'year')).toEqual({ perMonth: '$7.50', billedYearly: '$90', per1k: '$0.025' })
    expect(shownPrice(plan('plus'), 'USD', 'year')).toEqual({ perMonth: '$15.83', billedYearly: '$190', per1k: '$0.016' })
  })

  it('shows Free as zero, with no per-1k price', () => {
    expect(shownPrice(plan('free'), 'BDT', 'year')).toEqual({ perMonth: '৳0', billedYearly: null, per1k: null })
    expect(shownPrice(plan('free'), 'USD', 'month')).toEqual({ perMonth: '$0', billedYearly: null, per1k: null })
  })

  it('uses the price list from the API once loaded, so an admin\'s change shows everywhere on the card', () => {
    const catalog = { pro: { bdt: { month: 1099, year: 10990 }, usd: { month: 10, year: 100 } } }
    expect(shownPrice(plan('pro'), 'BDT', 'month', catalog)).toEqual({ perMonth: '৳1,099', billedYearly: null, per1k: '৳3.66' })
    expect(shownPrice(plan('pro'), 'BDT', 'year', catalog)).toEqual({ perMonth: '৳916', billedYearly: '৳10,990', per1k: '৳3.05' })
    expect(shownPrice(plan('pro'), 'USD', 'month', catalog).perMonth).toBe('$10')
  })

  it('keeps the list price where the API has none', () => {
    const catalog = { pro: { bdt: { month: null, year: null }, usd: { month: null, year: null } } }
    expect(shownPrice(plan('pro'), 'BDT', 'month', catalog).perMonth).toBe('৳999')
    expect(shownPrice(plan('pro'), 'USD', 'year', catalog).billedYearly).toBe('$90')
  })
})

describe('yearly saving badge', () => {
  it('is the smallest saving across paid plans and currencies: 2 months free is 17% off', () => {
    expect(yearlySavingPercent()).toBe(17)
  })

  it('never claims more than every plan gives', () => {
    const plans = [
      { ...plan('pro'), bdtYear: 9_990 },
      { ...plan('plus'), bdtYear: 22_000 }, // 1 - 22000/23988 = 8%
    ]
    expect(yearlySavingPercent(plans)).toBe(8)
  })
})
