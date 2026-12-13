export interface VerifyLink { id?: string, hash?: string, expires?: string, signature?: string }
export type VerifyLinkState = 'invalid' | 'sign-in' | 'wrong-account' | 'done' | 'verify'

/**
 * What the /verify-email page does with a link, before any API call. An already-verified account
 * is shown as done: its old link would fail the signature check and wrongly read as "expired".
 */
export function verifyLinkState(link: VerifyLink, user: { id: number | string, email_verified: boolean } | null): VerifyLinkState {
  if (!link.id || !link.hash || !link.expires || !link.signature) return 'invalid'
  if (!user) return 'sign-in'
  if (String(user.id) !== link.id) return 'wrong-account'
  return user.email_verified ? 'done' : 'verify'
}
