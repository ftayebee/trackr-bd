import { describe, expect, it } from 'vitest'
import { couponDiscount, type CouponInfo } from '~/utils/coupon'

const percent = (value: number): CouponInfo => ({ code: 'NEWYEAR27', type: 'percent', value, currency: null })
const fixed = (value: number, currency: 'BDT' | 'USD'): CouponInfo => ({ code: 'FLAT', type: 'fixed', value, currency })

describe('couponDiscount', () => {
  it('takes a percentage off, in whole taka for taka prices and in cents for USD', () => {
    expect(couponDiscount(percent(20), 89900, 'BDT')).toBe(18000) // 20% of ৳899 is ৳179.80: ৳180
    expect(couponDiscount(percent(20), 250000, 'BDT')).toBe(50000)
    expect(couponDiscount(percent(25), 2900, 'USD')).toBe(725)
  })

  it('takes a fixed amount off its own currency only', () => {
    expect(couponDiscount(fixed(30000, 'BDT'), 250000, 'BDT')).toBe(30000)
    expect(couponDiscount(fixed(30000, 'BDT'), 2900, 'USD')).toBeNull()
  })

  it('cannot leave nothing to pay', () => {
    expect(couponDiscount(fixed(250000, 'BDT'), 250000, 'BDT')).toBeNull()
    expect(couponDiscount(fixed(300000, 'BDT'), 250000, 'BDT')).toBeNull()
  })
})
