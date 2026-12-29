import { describe, expect, it } from 'vitest'
import { normalizePhone } from '~/utils/phone'

describe('normalizePhone', () => {
  it.each([
    '01712345678', '01712-345678', '8801712345678', '+880 1712 345678', '(+880) 1712-345678', '  01712345678  ',
  ])('%s → +8801712345678', input => expect(normalizePhone(input)).toBe('+8801712345678'))

  it.each([
    ['017123', 'too short'],
    ['017123456789', 'too long'],
    ['+14155550100', 'another country'],
    ['01212345678', 'not a mobile prefix'],
    ['0171234567a', 'letters'],
    ['', 'empty'],
  ])('%s is refused (%s)', input => expect(normalizePhone(input)).toBeNull())
})
