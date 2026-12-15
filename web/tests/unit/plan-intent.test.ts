import { describe, expect, it } from 'vitest'
import { afterSignupPath, intentFromQuery, methodForCurrency, signupLink, upgradeQuery } from '~/utils/plan-intent'

const pro = { plan: 'pro', interval: 'year', currency: 'USD' } as const

describe('pricing table sign-up links', () => {
  it('keeps Free on the plain sign-up page', () => {
    expect(signupLink('free', 'year', 'USD')).toBe('/register')
  })

  it('carries a paid plan, its billing period and currency', () => {
    expect(signupLink('pro', 'year', 'USD')).toBe('/register?plan=pro&interval=year&currency=USD')
    expect(signupLink('plus', 'month', 'BDT')).toBe('/register?plan=plus&interval=month&currency=BDT')
  })
})

describe('reading the choice back from the address', () => {
  it('reads a paid plan', () => {
    expect(intentFromQuery({ plan: 'pro', interval: 'year', currency: 'USD' })).toEqual(pro)
  })

  it('fills in month and taka when they are missing', () => {
    expect(intentFromQuery({ plan: 'plus' })).toEqual({ plan: 'plus', interval: 'month', currency: 'BDT' })
  })

  it('ignores Free, junk and anything malformed', () => {
    expect(intentFromQuery({})).toBeNull()
    expect(intentFromQuery({ plan: 'free' })).toBeNull()
    expect(intentFromQuery({ plan: 'pro', interval: 'week' })).toBeNull()
    expect(intentFromQuery({ plan: 'pro', currency: 'EUR' })).toBeNull()
    expect(intentFromQuery({ plan: ['pro'] })).toBeNull()
    expect(intentFromQuery({ plan: 'PRO<script>' })).toBeNull()
  })
})

describe('where a new account goes', () => {
  it('follows an explicit redirect first, such as an invitation', () => {
    expect(afterSignupPath({ redirect: '/invitations/abc', site: 'shop.com', intent: pro })).toBe('/invitations/abc')
  })

  it('sends a customer with a chosen plan to create their container', () => {
    expect(afterSignupPath({ site: 'shop.com', intent: pro })).toBe('/app/containers/new?site=shop.com')
    expect(afterSignupPath({ intent: pro })).toBe('/app/containers/new')
  })

  it('keeps the old behaviour otherwise', () => {
    expect(afterSignupPath({ site: 'shop.com', intent: null })).toBe('/app/containers/new?site=shop.com')
    expect(afterSignupPath({ intent: null })).toBe('/app')
  })
})

describe('opening the plan picker on a container', () => {
  it('pre-sets the chosen plan', () => {
    expect(upgradeQuery(pro)).toEqual({ upgrade: 'pro', interval: 'year', currency: 'USD' })
  })

  it('just opens the picker without a choice', () => {
    expect(upgradeQuery(null)).toEqual({ upgrade: '1' })
  })
})

describe('payment method for the chosen currency', () => {
  const eps = { key: 'eps', currency: 'BDT' }
  const stripe = { key: 'stripe', currency: 'USD' }

  it('picks the first method in that currency', () => {
    expect(methodForCurrency([eps, stripe], 'USD')).toBe('stripe')
    expect(methodForCurrency([stripe, eps], 'BDT')).toBe('eps')
  })

  it('falls back to the first method when none matches', () => {
    expect(methodForCurrency([eps], 'USD')).toBe('eps')
  })

  it('has nothing to pick when no method is on', () => {
    expect(methodForCurrency([], 'BDT')).toBeNull()
  })
})
