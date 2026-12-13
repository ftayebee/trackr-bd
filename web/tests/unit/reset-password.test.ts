import { describe, expect, it } from 'vitest'
import { isDeadResetLink, submitPasswordReset } from '~/utils/reset-password'

const form = { token: 't', email: 'ada@example.com', password: 'brand-new-password-42', password_confirmation: 'brand-new-password-42' }
const conflict = Object.assign(new Error('signed in'), { status: 409, data: { signed_in: true } })

function fakeApi(responses: Record<string, unknown[]>) {
  const calls: string[] = []
  const call = async (path: string) => {
    calls.push(path)
    const next = responses[path]!.shift()
    if (next instanceof Error) throw next
    return next
  }
  return { call, calls }
}

describe('password reset from the emailed link', () => {
  it('resets straight away when signed out', async () => {
    const api = fakeApi({ '/auth/reset-password': [{ message: 'ok' }] })
    await submitPasswordReset(api.call, form)
    expect(api.calls).toEqual(['/auth/reset-password'])
  })

  it('signs this browser out and retries when it is still signed in', async () => {
    const api = fakeApi({ '/auth/reset-password': [conflict, { message: 'ok' }], '/auth/logout': [undefined] })
    let signedOut = false
    await submitPasswordReset(api.call, form, () => { signedOut = true })
    expect(api.calls).toEqual(['/auth/reset-password', '/auth/logout', '/auth/reset-password'])
    expect(signedOut).toBe(true)
  })

  it('passes other errors through (an expired link stays an error)', async () => {
    const expired = Object.assign(new Error('expired'), { status: 422, data: { errors: { email: ['This password reset token is invalid.'] } } })
    const api = fakeApi({ '/auth/reset-password': [expired] })
    await expect(submitPasswordReset(api.call, form)).rejects.toBe(expired)
    expect(api.calls).toEqual(['/auth/reset-password'])
  })

  it('does not loop when the retry is refused too', async () => {
    const api = fakeApi({ '/auth/reset-password': [conflict, conflict], '/auth/logout': [undefined] })
    await expect(submitPasswordReset(api.call, form)).rejects.toBe(conflict)
    expect(api.calls).toHaveLength(3)
  })
})

describe('dead reset link', () => {
  it('is recognised from the API\'s reason', () => {
    expect(isDeadResetLink({ status: 422, data: { reason: 'invalid_link', errors: { email: ['…'] } } })).toBe(true)
  })

  it('is not a weak password, a throttle or a network error', () => {
    expect(isDeadResetLink({ status: 422, data: { errors: { password: ['Too short.'] } } })).toBe(false)
    expect(isDeadResetLink({ status: 429, data: {} })).toBe(false)
    expect(isDeadResetLink(new Error('offline'))).toBe(false)
  })
})
