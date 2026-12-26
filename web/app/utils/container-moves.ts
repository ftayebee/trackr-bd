import type { Container, ContainerMove } from '~/utils/types'

/** The words and rules for pausing, resuming and moving a container, shared by the list and the container page. */

const IN_FLIGHT: ContainerMove['status'][] = ['queued', 'checking', 'switching']
export const moveInFlight = (c: Container): boolean => !!c.move && IN_FLIGHT.includes(c.move.status)

/** A moved container whose domains still wait on their DNS change, also when a later move failed meanwhile. */
export const awaitingDns = (c: Container): boolean => c.move?.status === 'awaiting_dns' || c.resume_blocked === 'dns_pending'

/** "data.a.com", "data.a.com and sst.b.com", "a, b and c". */
function pendingHosts(move?: ContainerMove | null): string {
  const hosts = (move?.pending_domains ?? []).map(d => d.host)
  if (!hosts.length) return 'your domain'
  return hosts.length === 1 ? hosts[0]! : `${hosts.slice(0, -1).join(', ')} and ${hosts.at(-1)}`
}

export function moveMessage(move: ContainerMove): string {
  const to = move.to.name
  switch (move.status) {
    case 'switching': return `Moving to ${to}: switching addresses…`
    case 'awaiting_dns': return `Moved to ${to}. Update DNS for ${pendingHosts(move)}, then resume.`
    case 'failed': return move.error ? `The move to ${to} failed: ${move.error}` : `The move to ${to} failed.`
    default: return `Moving to ${to}: checking the destination…`
  }
}

/** Why a paused container can't be resumed now; null when it can. */
export function resumeBlocked(c: Container): string | null {
  if (c.can_resume) return null
  if (c.resume_blocked === 'move_in_progress') return 'Wait for the move to finish.'
  if (c.resume_blocked === 'dns_pending') return `Update DNS for ${pendingHosts(c.move)} first.`
  return 'This container can\'t be resumed right now.'
}

/** In a region that takes no new containers: the only kind whose region is shown and can be changed. */
export const regionRetired = (c: Container): boolean => c.region?.active === false

/** Why a container's region can't be changed now; null when it can. */
export function changeRegionBlocked(c: Container): string | null {
  if (c.status === 'awaiting_config') return 'Add the GTM config first.'
  if (c.status === 'disabled') return 'This container is disabled.'
  if (c.status !== 'paused') return 'Pause the container first.'
  return moveInFlight(c) ? 'A move is already running.' : null
}

/** Milliseconds between reloads of the list; 0 = nothing is changing. */
export function pollDelay(list: Container[]): number {
  if (list.some(c => c.status === 'provisioning' || moveInFlight(c))) return 5_000
  return list.some(awaitingDns) ? 15_000 : 0
}

/** The line under the "Running" count. */
export function runningHint(list: Container[]): string {
  const paused = list.filter(c => c.status === 'paused').length
  const other = list.filter(c => c.status !== 'running' && c.status !== 'paused').length
  const parts = [paused && `${paused} paused`, other && `${other} ${other === 1 ? 'needs' : 'need'} attention`].filter(Boolean)
  return parts.join(' · ') || 'All healthy'
}
