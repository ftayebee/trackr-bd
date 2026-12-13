import { describe, expect, it } from 'vitest'
import { estimateMonthlyRequests, recommendPlan, sliderToVisitors, VISITORS_MAX, VISITORS_MIN } from '~/utils/landing/estimate'
import { PLANS } from '~/data/landing/plans'

describe('estimateMonthlyRequests', () => {
  it('multiplies visitors by pages and requests per page', () => expect(estimateMonthlyRequests(1000)).toBe(6000))
  it('is zero for zero visitors', () => expect(estimateMonthlyRequests(0)).toBe(0))
})

describe('recommendPlan', () => {
  it.each([
    [6000, 'free'],
    [10_000, 'free'],
    [10_001, 'pro'],
    [300_000, 'pro'],
    [300_001, 'plus'],
    [500_000, 'plus'],
    [1_000_000, 'plus'],
    [1_000_001, 'business'],
    [5_000_000, 'business'],
    [5_000_001, 'contact'],
  ])('%i → %s', (requests, plan) => expect(recommendPlan(requests)).toBe(plan))
})

describe('PLANS', () => {
  it('every plan has a positive request limit', () => {
    for (const p of PLANS) expect(p.requests).toBeGreaterThan(0)
  })
})

describe('sliderToVisitors', () => {
  it('maps the ends to the bounds', () => {
    expect(sliderToVisitors(0, 100)).toBe(VISITORS_MIN)
    expect(sliderToVisitors(100, 100)).toBe(VISITORS_MAX)
  })
  it('clamps out-of-range positions', () => {
    expect(sliderToVisitors(-5, 100)).toBe(VISITORS_MIN)
    expect(sliderToVisitors(500, 100)).toBe(VISITORS_MAX)
  })
  it('is monotonic and rounds to two significant figures', () => {
    let prev = 0
    for (let i = 0; i <= 100; i++) {
      const v = sliderToVisitors(i, 100)
      expect(v).toBeGreaterThanOrEqual(prev)
      expect(Number(v.toPrecision(2))).toBe(v)
      prev = v
    }
  })
})
