import { describe, expect, it } from 'vitest'
import { supportLinks } from '~/utils/support'

describe('support links', () => {
  it('builds docs, mailto and wa.me links', () => {
    expect(supportLinks({ support_email: 'support@trackr.bd', whatsapp: '+880 1711 000000' })).toEqual({
      docs: '/docs',
      email: 'mailto:support@trackr.bd',
      whatsapp: 'https://wa.me/8801711000000',
    })
  })

  it('leaves out what is not set', () => {
    expect(supportLinks({ support_email: '', whatsapp: null })).toEqual({ docs: '/docs' })
    expect(supportLinks(null)).toEqual({ docs: '/docs' })
    expect(supportLinks({ support_email: 'a@b.co', whatsapp: '   ' })).toEqual({ docs: '/docs', email: 'mailto:a@b.co' })
  })
})
