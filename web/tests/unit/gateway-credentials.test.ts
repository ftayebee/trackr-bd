import { describe, expect, it } from 'vitest'
import { credentialsBody } from '~/utils/gateway-credentials'
import type { GatewayField } from '~/utils/admin-types'

const field = (name: string, over: Partial<GatewayField> = {}): GatewayField => ({
  name, label: name, env: name.toUpperCase(), secret: true, set: false, source: null, hint: '', value: '', ...over,
})

describe('gateway keys form → request body', () => {
  it('sends only what was typed, trimmed', () => {
    const fields = [field('app_key'), field('app_secret'), field('username', { secret: false })]
    expect(credentialsBody(fields, { app_key: '  key-1 ', app_secret: '', username: 'merchant' }, [])).toEqual({
      values: { app_key: 'key-1', username: 'merchant' }, clear: [],
    })
  })

  it('keeps a saved secret when its field is left blank', () => {
    const fields = [field('password', { set: true, source: 'panel', hint: '3333' })]
    expect(credentialsBody(fields, { password: '' }, [])).toEqual({ values: {}, clear: [] })
  })

  it('clears a secret only when Remove was pressed, even if something was typed', () => {
    const fields = [field('password', { set: true, source: 'panel' })]
    expect(credentialsBody(fields, { password: 'typed' }, ['password'])).toEqual({ values: {}, clear: ['password'] })
  })

  it('clears a saved ID that was emptied, but not one that only comes from .env', () => {
    const fields = [
      field('store_id', { secret: false, set: true, source: 'panel', value: 'store-1' }),
      field('merchant_id', { secret: false, set: true, source: 'env' }),
    ]
    expect(credentialsBody(fields, { store_id: '', merchant_id: '' }, [])).toEqual({ values: {}, clear: ['store_id'] })
  })

  it('does not resend an unchanged ID', () => {
    const fields = [field('store_id', { secret: false, set: true, source: 'panel', value: 'store-1' })]
    expect(credentialsBody(fields, { store_id: 'store-1' }, [])).toEqual({ values: {}, clear: [] })
  })

  it('adds the sandbox flag when given', () => {
    expect(credentialsBody([], {}, [], false)).toEqual({ values: {}, clear: [], sandbox: false })
  })

  it('sends the mode back to the .env setting when asked', () => {
    expect(credentialsBody([], {}, [], null)).toEqual({ values: {}, clear: ['sandbox'] })
  })
})
