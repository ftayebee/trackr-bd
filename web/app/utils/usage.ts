import type { Container, Usage } from '~/utils/types'

/** The account's shared request pool. Every container carries the same one, so take it once: never add them up. */
export function accountUsage(containers: Pick<Container, 'usage'>[]): Usage | null {
  return containers.find(c => c.usage)?.usage ?? null
}
