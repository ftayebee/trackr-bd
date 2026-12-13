import { describe, expect, it } from 'vitest'
import { homepageBdt } from '~/data/landing/plans'
import { planPriceLabel } from '~/utils/plan-price'

describe('taka on the homepage', () => {
  it('uses the price list from the API, which carries an admin-set taka price', () => {
    expect(homepageBdt('pro', 20, 122, { pro: { month: 2500, year: 25000 } })).toBe(2500)
  })

  it('falls back to dollars times the rate before the price list loads', () => {
    expect(homepageBdt('pro', 20, 122)).toBe(2440)
    expect(homepageBdt('pro', 20, 122, { pro: { month: null, year: null } })).toBe(2440)
  })
})

describe('plan picker price', () => {
  it('shows taka beside a dollar price', () => {
    expect(planPriceLabel({ code: 'pro', amount: 2000, currency: 'USD', interval: 'month', bdt: 2440 })).toBe('$20 / month · ≈ ৳2,440')
  })

  it('shows only taka for a taka subscription', () => {
    expect(planPriceLabel({ code: 'pro', amount: 250000, currency: 'BDT', interval: 'year', bdt: 25000 })).not.toContain('≈')
  })

  it('leaves out the estimate when there is none, and says Free for free', () => {
    expect(planPriceLabel({ code: 'pro', amount: 2000, currency: 'USD', interval: 'month', bdt: null })).toBe('$20 / month')
    expect(planPriceLabel({ code: 'free', amount: 0, currency: 'USD', interval: 'month', bdt: 0 })).toBe('Free')
    expect(planPriceLabel({ code: 'pro', amount: null, currency: 'USD', interval: 'month', bdt: null })).toBe('—')
  })
})
