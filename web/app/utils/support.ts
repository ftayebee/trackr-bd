/** Where customers get help: the public guide, plus email and WhatsApp when the admin set them. */
export interface SupportLinks { docs: string, email?: string, whatsapp?: string }

export function supportLinks(company: { support_email?: string | null, whatsapp?: string | null } | null | undefined): SupportLinks {
  const out: SupportLinks = { docs: '/docs' }
  const email = company?.support_email?.trim()
  if (email) out.email = `mailto:${email}`
  const digits = (company?.whatsapp ?? '').replace(/\D/g, '')
  if (digits) out.whatsapp = `https://wa.me/${digits}`
  return out
}
