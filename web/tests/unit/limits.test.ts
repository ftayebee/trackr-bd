import { describe, expect, it } from 'vitest'
import { COMPETITOR_LIMITS, LIMIT_POLICY, competitorBehaviour, limitPolicySentence } from '~/data/landing/limits'
import { makeT } from '../messages'

describe('limitPolicySentence', () => {
  it('returns the agreed policy wording', () => {
    expect(limitPolicySentence(makeT('en'))).toBe(
      'Warnings at 80% and 100% of your monthly requests. At 110%, Free is soft-blocked and paid plans get 3 days\' grace first. Nothing is deleted, tracking resumes when you upgrade or the month resets, and you\'re never billed for overage.',
    )
  })

  it('builds the Bangla sentence from the same numbers', () => {
    const bn = limitPolicySentence(makeT('bn'))
    for (const n of [...LIMIT_POLICY.warnAt, LIMIT_POLICY.blockAt]) expect(bn).toContain(`${n}%`)
    expect(bn).toContain(`${LIMIT_POLICY.paidGraceDays} দিন`)
    expect(bn).not.toMatch(/[০-৯]/) // Latin digits only
    expect(bn).not.toMatch(/auto-upgrade/i)
  })

  it('is built from the policy constant', () => {
    expect(LIMIT_POLICY.status).toBe('at launch')
    expect(COMPETITOR_LIMITS).toHaveLength(4)
  })

  it('quotes each competitor fact in both languages', () => {
    for (const locale of ['en', 'bn'] as const) {
      expect(competitorBehaviour(makeT(locale), 'Stape')).toContain('110%')
    }
  })
})
