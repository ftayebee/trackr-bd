import { describe, expect, it } from 'vitest'
import { verifyLinkState } from '../../app/utils/verify-link'

const link = { id: '3', hash: 'abc', expires: '1797169716', signature: 'sig' }

describe('verifyLinkState', () => {
  it('needs all four link parts', () => {
    expect(verifyLinkState({ ...link, signature: undefined }, null)).toBe('invalid')
  })

  it('sends a signed-out reader to sign in first', () => {
    expect(verifyLinkState(link, null)).toBe('sign-in')
  })

  it('spots a link meant for another account', () => {
    expect(verifyLinkState(link, { id: 9, email_verified: false })).toBe('wrong-account')
  })

  it('shows an already-verified account as done instead of calling the API', () => {
    expect(verifyLinkState(link, { id: 3, email_verified: true })).toBe('done')
  })

  it('verifies an unverified account', () => {
    expect(verifyLinkState(link, { id: 3, email_verified: false })).toBe('verify')
  })
})
