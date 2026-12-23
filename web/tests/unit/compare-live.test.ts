import { describe, expect, it } from 'vitest'
import { compareTable } from '~/data/landing/compare'
import { PLANS } from '~/data/landing/plans'

describe('the compare table follows the price list', () => {
  it('shows the Free plan\'s requests and the cheapest plan for about 500k from the plans it is given', () => {
    const plans = PLANS.map(p => (p.code === 'free' ? { ...p, requests: 25_000 } : p.code === 'pro' ? { ...p, bdtMonth: 799 } : p))
    const table = compareTable(plans)
    expect(table.rows.find(r => r.id === 'freeTier')!.cells[0]).toEqual({ key: 'requestsPerMonth', params: { n: '25k' } })
    expect(table.rows.find(r => r.id === 'around500k')!.cells[0]).toEqual({ key: 'planPrice', params: { plan: 'Pro', price: '৳799' } })
  })

  it('keeps the competitors\' published figures', () => {
    const cells = compareTable(PLANS.map(p => ({ ...p, requests: p.requests * 2 }))).rows.find(r => r.id === 'freeTier')!.cells
    expect(cells.slice(1)).toEqual([
      { key: 'requestsPerMonth', params: { n: '10k' } },
      { key: 'requestsPerMonth', params: { n: '10k' } },
      { key: 'eventsPerMonth', params: { n: '15k' } },
    ])
  })
})
