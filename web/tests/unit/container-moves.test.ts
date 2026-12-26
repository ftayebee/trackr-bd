import { describe, expect, it } from 'vitest'
import { changeRegionBlocked, moveInFlight, moveMessage, pollDelay, regionRetired, resumeBlocked, runningHint } from '~/utils/container-moves'
import type { Container, ContainerMove } from '~/utils/types'

const move = (over: Partial<ContainerMove> = {}): ContainerMove => ({
  id: 'm1', status: 'queued', from: { code: 'eu', name: 'Europe' }, to: { code: 'global', name: 'Asia' }, error: null, pending_domains: [],
  created_at: '2026-12-26T00:00:00Z', updated_at: '2026-12-26T00:00:00Z', ...over,
})
const domain = (host: string) => ({ id: host, host, status: 'pending_dns', record: { type: 'CNAME' as const, name: host, value: 'global.trk.example.com' } })
const c = (over: Partial<Container> = {}) => ({ status: 'running', ...over }) as Container

describe('a region move in words', () => {
  it('names the destination and the stage', () => {
    expect(moveMessage(move())).toBe('Moving to Asia: checking the destination…')
    expect(moveMessage(move({ status: 'checking' }))).toBe('Moving to Asia: checking the destination…')
    expect(moveMessage(move({ status: 'switching' }))).toBe('Moving to Asia: switching addresses…')
  })
  it('names every domain that still needs DNS', () => {
    expect(moveMessage(move({ status: 'awaiting_dns', pending_domains: [domain('data.a.com')] }))).toBe('Moved to Asia. Update DNS for data.a.com, then resume.')
    expect(moveMessage(move({ status: 'awaiting_dns', pending_domains: [domain('data.a.com'), domain('sst.b.com'), domain('t.c.com')] }))).toBe('Moved to Asia. Update DNS for data.a.com, sst.b.com and t.c.com, then resume.')
    expect(moveMessage(move({ status: 'awaiting_dns' }))).toBe('Moved to Asia. Update DNS for your domain, then resume.')
  })
  it('gives the reason of a failure, when there is one', () => {
    expect(moveMessage(move({ status: 'failed', error: 'It did not start.' }))).toBe('The move to Asia failed: It did not start.')
    expect(moveMessage(move({ status: 'failed' }))).toBe('The move to Asia failed.')
  })
})

describe('what blocks an action', () => {
  it('resume: a move, DNS, or nothing', () => {
    expect(resumeBlocked(c({ status: 'paused', can_resume: true, resume_blocked: null }))).toBeNull()
    expect(resumeBlocked(c({ status: 'paused', can_resume: false, resume_blocked: 'move_in_progress', move: move() }))).toBe('Wait for the move to finish.')
    expect(resumeBlocked(c({ status: 'paused', can_resume: false, resume_blocked: 'dns_pending', move: move({ status: 'awaiting_dns', pending_domains: [domain('data.a.com')] }) }))).toBe('Update DNS for data.a.com first.')
    expect(resumeBlocked(c({ status: 'paused' }))).toBe('This container can\'t be resumed right now.')
  })
  it('change region: only a paused container with no move running', () => {
    expect(changeRegionBlocked(c())).toBe('Pause the container first.')
    expect(changeRegionBlocked(c({ status: 'paused', move: move({ status: 'switching' }) }))).toBe('A move is already running.')
    for (const status of ['awaiting_dns', 'failed'] as const) expect(changeRegionBlocked(c({ status: 'paused', move: move({ status }) }))).toBeNull()
    expect(changeRegionBlocked(c({ status: 'paused' }))).toBeNull()
    // These two have no Pause button, so they are not told to press it.
    expect(changeRegionBlocked(c({ status: 'awaiting_config' }))).toBe('Add the GTM config first.')
    expect(changeRegionBlocked(c({ status: 'disabled' }))).toBe('This container is disabled.')
  })
})

describe('a retired region', () => {
  it('is one the API calls inactive; no flag and no region count as active', () => {
    const region = { id: 2, code: 'eu', name: 'Europe', location: 'Frankfurt', ingress_host: 'eu.trk.example.com' }
    expect(regionRetired(c({ region: { ...region, active: false } }))).toBe(true)
    expect(regionRetired(c({ region: { ...region, active: true } }))).toBe(false)
    expect(regionRetired(c({ region }))).toBe(false)
    expect(regionRetired(c())).toBe(false)
  })
})

describe('the list page', () => {
  it('polls fast while something is changing, slowly while DNS is awaited, else not', () => {
    expect(pollDelay([])).toBe(0)
    expect(pollDelay([c(), c({ status: 'paused', move: move({ status: 'failed' }) })])).toBe(0)
    expect(pollDelay([c({ status: 'paused', move: move({ status: 'awaiting_dns' }) })])).toBe(15_000)
    expect(pollDelay([c({ status: 'paused', move: move({ status: 'awaiting_dns' }) }), c({ status: 'provisioning' })])).toBe(5_000)
    expect(pollDelay([c({ status: 'paused', move: move() })])).toBe(5_000)
    // A later move failed while the first one's DNS change is still awaited: keep watching for it.
    expect(pollDelay([c({ status: 'paused', resume_blocked: 'dns_pending', move: move({ status: 'failed' }) })])).toBe(15_000)
    expect(moveInFlight(c())).toBe(false)
  })
  it('counts paused containers as paused, not as a problem', () => {
    expect(runningHint([c(), c()])).toBe('All healthy')
    expect(runningHint([c(), c({ status: 'paused' })])).toBe('1 paused')
    expect(runningHint([c({ status: 'paused' }), c({ status: 'paused' }), c({ status: 'error' })])).toBe('2 paused · 1 needs attention')
    expect(runningHint([c({ status: 'error' }), c({ status: 'awaiting_config' })])).toBe('2 need attention')
  })
})
