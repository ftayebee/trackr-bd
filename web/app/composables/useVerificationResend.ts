/** Sends the verification email again (Fortify throttles it; the server's message is shown on 429). */
export function useVerificationResend() {
  const toast = useToast()
  const sending = ref(false)

  async function resend(): Promise<boolean> {
    sending.value = true
    try {
      await api('/auth/email/verification-notification', { method: 'POST' })
      toast.ok('Verification email sent.')
      return true
    } catch (e) {
      const err = toApiError(e)
      toast.bad(err.status === 429 ? 'Too many emails sent. Wait a minute and try again.' : err.message)
      return false
    } finally {
      sending.value = false
    }
  }

  return { resend, sending }
}
