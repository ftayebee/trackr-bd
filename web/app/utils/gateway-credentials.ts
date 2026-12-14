import type { GatewayField, PaymentGatewayRow } from '~/utils/admin-types'

export interface CredentialsBody {
  values: Record<string, string>
  clear: string[]
  sandbox?: boolean
}

/**
 * The gateway keys form as the API wants it. A blank secret keeps what is saved (it is never sent back to fill the
 * field); Remove clears it. A saved ID is shown in its field, so emptying it clears it; an unchanged one is not resent.
 * `sandbox`: true/false saves the mode, null goes back to the .env setting, undefined leaves it.
 */
export function credentialsBody(fields: GatewayField[], inputs: Record<string, string>, remove: string[], sandbox?: boolean | null): CredentialsBody {
  const body: CredentialsBody = { values: {}, clear: [] }
  for (const f of fields) {
    const typed = (inputs[f.name] ?? '').trim()
    if (remove.includes(f.name)) {
      body.clear.push(f.name)
    } else if (!f.secret && typed === '' && f.source === 'panel') {
      body.clear.push(f.name)
    } else if (typed !== '' && !(!f.secret && typed === f.value)) {
      body.values[f.name] = typed
    }
  }
  if (sandbox === null) body.clear.push('sandbox')
  else if (sandbox !== undefined) body.sandbox = sandbox
  return body
}

/** The page's cards (gateways the admin added) and what the Add form still offers, each in the API's order. */
export function splitGateways(rows: PaymentGatewayRow[]): { added: PaymentGatewayRow[], addable: PaymentGatewayRow[] } {
  return { added: rows.filter(g => g.added), addable: rows.filter(g => !g.added) }
}
