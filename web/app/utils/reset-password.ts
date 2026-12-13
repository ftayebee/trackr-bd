export interface ResetForm {
  token: string
  email: string
  password: string
  password_confirmation: string
}

type Call = (path: string, opts: { method: 'POST', body?: Record<string, any> }) => Promise<unknown>

const status = (e: any): number => e?.status ?? e?.response?.status ?? 0

/**
 * Sends the new password from the emailed reset link. The API only resets for signed-out visitors and answers 409
 * to a browser that is still signed in (often a different account), so sign that browser out and try once more.
 * Any other error (an expired link, a weak password) is passed back for the form to show.
 */
export async function submitPasswordReset(call: Call, form: ResetForm, onSignedOut: () => void | Promise<void> = () => {}): Promise<void> {
  const reset = () => call('/auth/reset-password', { method: 'POST', body: { ...form } })
  try {
    await reset()
  } catch (e) {
    if (status(e) !== 409) throw e
    await call('/auth/logout', { method: 'POST' })
    await onSignedOut()
    await reset()
  }
}

/** The API's answer for a link that was used, is over 60 minutes old, or was replaced by a newer reset email. */
export function isDeadResetLink(e: any): boolean {
  return status(e) === 422 && e?.data?.reason === 'invalid_link'
}
