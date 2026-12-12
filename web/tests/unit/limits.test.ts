import { describe, expect, it } from 'vitest'
import { COMPETITOR_LIMITS, LIMIT_POLICY, limitPolicySentence } from '~/data/landing/limits'

describe('limitPolicySentence', () => {
  it('returns the agreed policy wording', () => {
    expect(limitPolicySentence()).toBe(
      'Warnings at 80% and 100% of your monthly requests. At 110%, Free is soft-blocked and paid plans get 3 days\' grace first. Nothing is deleted, tracking resumes when you upgrade or the month resets, and you\'re never billed for overage.',
    )
  })

  it('is built from the policy constant', () => {
    expect(LIMIT_POLICY.status).toBe('at launch')
    expect(COMPETITOR_LIMITS).toHaveLength(4)
  })
})
