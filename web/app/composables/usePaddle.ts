import type { CheckoutParams } from '~/utils/types'

type PaddleEvent = { name?: string }
interface PaddleGlobal {
  Environment: { set: (env: string) => void }
  Initialize: (opts: { token: string, eventCallback?: (e: PaddleEvent) => void }) => void
  Checkout: { open: (opts: Record<string, unknown>) => void, close: () => void }
}

let loading: Promise<PaddleGlobal> | null = null
let initializedWith = ''
let listener: ((e: PaddleEvent) => void) | null = null

function loadScript(): Promise<PaddleGlobal> {
  loading ??= new Promise((resolve, reject) => {
    const existing = (window as unknown as { Paddle?: PaddleGlobal }).Paddle
    if (existing) return resolve(existing)
    const s = document.createElement('script')
    s.src = 'https://cdn.paddle.com/paddle/v2/paddle.js'
    s.async = true
    s.onload = () => resolve((window as unknown as { Paddle: PaddleGlobal }).Paddle)
    s.onerror = () => { loading = null; reject(new Error('Could not load Paddle checkout. Check your connection or ad blocker.')) }
    document.head.appendChild(s)
  })
  return loading
}

/**
 * Paddle.js v2, loaded once. openCheckout resolves with "completed" when the customer pays, or
 * "closed" when they close the overlay; the subscription itself arrives by webhook.
 */
export function usePaddle() {
  async function openCheckout(p: CheckoutParams): Promise<'completed' | 'closed'> {
    const Paddle = await loadScript()
    if (initializedWith !== p.client_token) {
      if (p.environment === 'sandbox') Paddle.Environment.set('sandbox')
      Paddle.Initialize({ token: p.client_token, eventCallback: e => listener?.(e) })
      initializedWith = p.client_token
    }
    return new Promise((resolve) => {
      let done = false
      listener = (e) => {
        if (done) return
        if (e.name === 'checkout.completed') { done = true; resolve('completed'); setTimeout(() => Paddle.Checkout.close(), 1500) }
        if (e.name === 'checkout.closed') { done = true; resolve('closed') }
      }
      Paddle.Checkout.open({
        items: [{ priceId: p.price_id, quantity: 1 }],
        customer: { id: p.customer_id },
        customData: p.custom_data,
        ...(p.discount_id ? { discountId: p.discount_id } : {}),
        settings: { displayMode: 'overlay', theme: 'dark', allowLogout: false },
      })
    })
  }

  return { openCheckout }
}
