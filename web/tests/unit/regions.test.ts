import { describe, expect, it } from 'vitest'
import { REGIONS } from '~/data/landing/regions'
import { LOCALES, MESSAGES } from '../messages'

describe('landing regions', () => {
  it('lists Global first, worldwide', () => {
    expect(REGIONS[0]).toEqual({ code: 'global', location: 'Worldwide' })
  })

  it.each(LOCALES)('%s names every region', (locale) => {
    const names = (MESSAGES[locale] as { regions: Record<string, string> }).regions
    for (const r of REGIONS) {
      expect(names[r.code]?.trim(), `${locale}: regions.${r.code}`).toBeTruthy()
    }
  })
})
