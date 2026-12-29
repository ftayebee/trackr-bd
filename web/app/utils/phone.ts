/**
 * Bangladeshi mobile numbers, the only ones SMS is sent to. "01712-345678", "8801712345678" and
 * "+880 1712 345678" all become "+8801712345678"; anything else is null. Same rule as the API's PhoneNumber.
 */
export function normalizePhone(input: string): string | null {
  let digits = input.trim().replace(/[\s\-().]/g, '').replace(/^\++/, '')
  if (!/^\d+$/.test(digits)) return null
  if (digits.startsWith('880')) digits = digits.slice(3)
  else if (digits.startsWith('0')) digits = digits.slice(1)
  else return null
  const phone = `+880${digits}`
  return /^\+8801[3-9]\d{8}$/.test(phone) ? phone : null
}
