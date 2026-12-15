import { describe, expect, it } from 'vitest'
import { DEFAULT_PERIODS, fitPeriod, periodLabel, periodsFor, perPeriod, takaFor } from '~/utils/billing-periods'

describe('billing periods', () => {
  it('prices a period as the monthly taka × months less its discount, in whole taka (as the API does)', () => {
    const [month, quarter, half, year] = DEFAULT_PERIODS
    expect(takaFor(999, month!)).toBe(999)
    expect(takaFor(999, quarter!)).toBe(2847)
    expect(takaFor(999, half!)).toBe(5395)
    expect(takaFor(999, year!)).toBe(9950)
    expect(takaFor(4999, year!)).toBe(49790)
    expect(takaFor(999, { interval: 'half', months: 6, discount: 0 })).toBe(5994)
  })

  it('mirrors the API defaults: monthly, 3 months 5%, 6 months 10%, yearly 17%', () => {
    expect(DEFAULT_PERIODS).toEqual([
      { interval: 'month', months: 1, discount: 0 },
      { interval: 'quarter', months: 3, discount: 5 },
      { interval: 'half', months: 6, discount: 10 },
      { interval: 'year', months: 12, discount: 17 },
    ])
  })

  it('offers USD monthly and yearly only, and taka whatever the admin has on', () => {
    const on = [DEFAULT_PERIODS[0]!, DEFAULT_PERIODS[2]!]
    expect(periodsFor('BDT', on).map(p => p.interval)).toEqual(['month', 'half'])
    expect(periodsFor('USD', on).map(p => p.interval)).toEqual(['month', 'year'])
    expect(periodsFor('BDT', undefined).map(p => p.interval)).toEqual(['month', 'quarter', 'half', 'year'])
  })

  it('names each period', () => {
    expect(['month', 'quarter', 'half', 'year'].map(i => periodLabel(i as never))).toEqual(['Monthly', '3 months', '6 months', 'Yearly'])
    expect(['month', 'quarter', 'half', 'year'].map(i => perPeriod(i as never))).toEqual(['month', '3 months', '6 months', 'year'])
  })

  it('keeps a period that is on offer, and falls back to monthly for one switched off', () => {
    const noHalf = DEFAULT_PERIODS.filter(p => p.interval !== 'half')
    expect(fitPeriod('quarter', noHalf)).toBe('quarter')
    expect(fitPeriod('half', noHalf)).toBe('month')
    expect(fitPeriod('quarter', periodsFor('USD', DEFAULT_PERIODS))).toBe('month')
  })
})
