/**
 * A coupon code checked by the API: it discounts the first payment of a new subscription; renewals bill the plan's
 * price. Mirrors api/app/Models/Coupon.php (discountFor) and api/app/Services/Billing/Coupons.php (discount):
 * checkout works the discount out again and has the last word.
 */
export interface CouponInfo {
  code: string
  type: 'percent' | 'fixed'
  /** percent: 1 to 99; fixed: minor units of its currency. */
  value: number
  currency: 'BDT' | 'USD' | null
}

/**
 * What the coupon takes off a first payment of `amount` (minor units), or null when it cannot be used with it:
 * a fixed amount in another currency, or a discount that would leave nothing to pay.
 * A percentage of a taka price is rounded to whole taka.
 */
export function couponDiscount(coupon: CouponInfo, amount: number, currency: 'BDT' | 'USD'): number | null {
  let off: number
  if (coupon.type === 'fixed') {
    if (coupon.currency !== currency) return null
    off = coupon.value
  } else {
    const raw = amount * coupon.value / 100
    off = currency === 'BDT' ? Math.round(raw / 100) * 100 : Math.round(raw)
  }
  return off > 0 && off < amount ? off : null
}

/** "20% off" or "৳200 off". */
export function couponLabel(coupon: CouponInfo, fmt: (minor: number, currency: string) => string): string {
  return `${coupon.type === 'percent' ? `${coupon.value}%` : fmt(coupon.value, coupon.currency ?? 'BDT')} off`
}
