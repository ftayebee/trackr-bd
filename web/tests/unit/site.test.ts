import { describe, expect, it } from 'vitest'
import { normalizeSite } from '~/utils/landing/site'

describe('normalizeSite', () => {
  it.each([
    ['shop.com', 'shop.com'],
    ['  Shop.COM  ', 'shop.com'],
    ['https://www.shop.com/path?x=1', 'shop.com'],
    ['http://shop.com:8080/', 'shop.com'],
    ['data.shop.co.uk.', 'data.shop.co.uk'],
    ['দোকান.বাংলা', 'xn--p5b7ah1gxc.xn--54b7fta0cc'],
  ])('%s → %s', (input, site) => expect(normalizeSite(input)).toEqual({ ok: true, site }))

  it.each([
    ['', 'empty'], ['   ', 'empty'],
    ['me@shop.com', 'email'],
    ['localhost', 'invalid'], ['shop', 'invalid'], ['http://', 'invalid'], ['sh op.com', 'invalid'], ['192.168.1.1', 'invalid'],
  ])('%s → %s', (input, reason) => expect(normalizeSite(input)).toEqual({ ok: false, reason }))
})
