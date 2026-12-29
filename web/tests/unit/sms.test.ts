import { describe, expect, it } from 'vitest'
import { smsParts } from '../../app/utils/sms'

describe('smsParts', () => {
  it('counts a short English text as one SMS of up to 160 characters', () => {
    expect(smsParts('Trackr BD: your email is not confirmed yet.')).toEqual({ length: 43, parts: 1, unicode: false })
    expect(smsParts('a'.repeat(160)).parts).toBe(1)
  })

  it('splits a long English text into parts of 153', () => {
    expect(smsParts('a'.repeat(161)).parts).toBe(2)
    expect(smsParts('a'.repeat(306)).parts).toBe(2)
    expect(smsParts('a'.repeat(307)).parts).toBe(3)
  })

  it('counts Bangla as Unicode: 70 characters in one SMS, then parts of 67', () => {
    expect(smsParts('আপনার ইমেইল নিশ্চিত হয়নি')).toMatchObject({ parts: 1, unicode: true })
    expect(smsParts('ক'.repeat(70)).parts).toBe(1)
    expect(smsParts('ক'.repeat(71)).parts).toBe(2)
    expect(smsParts('ক'.repeat(135)).parts).toBe(3)
  })

  it('treats one Bangla letter in an English text as Unicode', () => {
    expect(smsParts(`${'a'.repeat(70)}ক`)).toEqual({ length: 71, parts: 2, unicode: true })
  })

  it('counts nothing for an empty text', () => {
    expect(smsParts('')).toEqual({ length: 0, parts: 0, unicode: false })
  })
})
