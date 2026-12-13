import { describe, expect, it } from 'vitest'
import { planPriceLabel } from '~/utils/plan-price'

describe('plan picker price', () => {
  it('shows taka beside a dollar price', () => {
    expect(planPriceLabel({ code: 'pro', amount: 2000, currency: 'USD', interval: 'month', bdt: 2440 })).toBe('$20 / month · ≈ ৳2,440')
  })

  it('drops the ≈ when the taka is a set price, not a conversion', () => {
    expect(planPriceLabel({ code: 'pro', amount: 900, currency: 'USD', interval: 'month', bdt: 999, bdtExact: true })).toBe('$9 / month · ৳999')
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
