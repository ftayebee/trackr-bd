import { describe, expect, it } from 'vitest'
import { afterSignupPath, firstContainerName, payFirstPath, intentFromQuery, intentSummary, offeredIntent, methodForCurrency, signupLink, upgradeQuery } from '~/utils/plan-intent'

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
    expect(intentFromQuery({ plan: 'pro', interval: 'half' })).toEqual({ plan: 'pro', interval: 'half', currency: 'BDT' })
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

describe('paying straight after sign-up', () => {
  it('names the first container after the site, else a plain default', () => {
    expect(firstContainerName('shop.com')).toBe('shop.com')
    expect(firstContainerName('')).toBe('My container')
  })

  it('opens payment for the chosen plan on that container', () => {
    expect(payFirstPath('abc123', pro)).toEqual({ path: '/app/containers/abc123', query: { upgrade: 'pro', interval: 'year', currency: 'USD' } })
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

describe('the note naming the chosen plan', () => {
  it('names the plan and its price for the period', () => {
    expect(intentSummary({ plan: 'pro', interval: 'month', currency: 'BDT' })).toBe('Pro · ৳999/month')
    expect(intentSummary({ plan: 'pro', interval: 'year', currency: 'BDT' })).toBe('Pro · ৳9,950/year')
    expect(intentSummary({ plan: 'pro', interval: 'quarter', currency: 'BDT' })).toBe('Pro · ৳2,847/3 months')
    expect(intentSummary({ plan: 'plus', interval: 'month', currency: 'USD' })).toBe('Plus · $19/month')
  })

  it('prefers the live price list', () => {
    const catalog = { pro: { bdt: { month: 1200, year: null }, usd: { month: null, year: null } } }
    expect(intentSummary({ plan: 'pro', interval: 'month', currency: 'BDT' }, catalog)).toBe('Pro · ৳1,200/month')
  })

  it('has nothing to say about an unknown plan', () => {
    expect(intentSummary({ plan: 'nope', interval: 'month', currency: 'BDT' })).toBeNull()
  })
})

describe('the choice as it can still be bought', () => {
  const periods = [{ interval: 'month', months: 1, discount: 0 }, { interval: 'quarter', months: 3, discount: 10 }] as const

  it('takes USD as taka when USD is off, and a period no longer offered as monthly', () => {
    const billing = { usd: false, periods: [...periods] }
    expect(offeredIntent({ plan: 'pro', interval: 'year', currency: 'USD' }, billing)).toEqual({ plan: 'pro', interval: 'month', currency: 'BDT' })
    expect(offeredIntent({ plan: 'pro', interval: 'quarter', currency: 'USD' }, billing)).toEqual({ plan: 'pro', interval: 'quarter', currency: 'BDT' })
    expect(offeredIntent({ plan: 'pro', interval: 'quarter', currency: 'USD' }, { usd: true, periods: [...periods] })).toEqual({ plan: 'pro', interval: 'month', currency: 'USD' })
  })

  it('prices the summary with the admin\'s discounts', () => {
    expect(intentSummary({ plan: 'pro', interval: 'quarter', currency: 'BDT' }, undefined, [...periods])).toBe('Pro · ৳2,697/3 months')
  })
})
