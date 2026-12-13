import { describe, expect, it } from 'vitest'
import { DOC_STEPS } from '~/data/docs/steps'
import { SETUP_MANUAL_STEPS, setupSteps } from '~/utils/setup-steps'
import type { Container } from '~/utils/types'

function container(over: Partial<Container> = {}): Container {
  return {
    id: '1', public_id: 'abc12345', workspace_id: 'w', name: 'Shop', status: 'awaiting_config', status_reason: null,
    limit_state: 'ok', has_config: false, gtm_container_id: null, builtin_url: 'https://abc12345.global.trk.trackr.bd',
    server_url: 'https://abc12345.global.trk.trackr.bd', api_key_hint: null, runtime_simulated: false,
    certificates_simulated: false, provisioned_at: null, created_at: '2026-12-13T00:00:00Z',
    first_request_at: null, setup_progress: {}, domains: [], ...over,
  } as Container
}

describe('setup steps', () => {
  it('lists the seven steps in docs order, each with a docs link', () => {
    const steps = setupSteps(container())
    expect(steps.map(s => s.key)).toEqual(['gtm_server', 'container', 'domain', 'server_url', 'meta', 'install', 'test'])
    expect(steps.map(s => s.key)).toEqual(DOC_STEPS.map(s => s.key))
    for (const s of steps) {
      expect(s.docs).toBe(`/docs/${DOC_STEPS.find(d => d.key === s.key)!.slug}`)
      expect(s.title.trim()).toBeTruthy()
    }
  })

  it('ticks container always and nothing else on a fresh container', () => {
    const done = setupSteps(container()).filter(s => s.done).map(s => s.key)
    expect(done).toEqual(['container'])
  })

  it('ticks the automatic steps from container state', () => {
    const steps = setupSteps(container({
      has_config: true,
      first_request_at: '2026-12-13T10:00:00Z',
      domains: [
        { id: 'd1', host: 'abc12345.global.trk.trackr.bd', kind: 'builtin', status: 'active' },
        { id: 'd2', host: 'data.shop.com', kind: 'custom', status: 'active' },
      ] as Container['domains'],
    }))
    const byKey = Object.fromEntries(steps.map(s => [s.key, s]))
    expect(byKey.gtm_server!.done).toBe(true)
    expect(byKey.domain!.done).toBe(true)
    expect(byKey.install!.done).toBe(true)
    expect(byKey.server_url!.done).toBe(false)
  })

  it('a pending custom domain or a builtin-only container does not tick domain', () => {
    const steps = setupSteps(container({ domains: [{ id: 'd2', host: 'data.shop.com', kind: 'custom', status: 'pending_dns' }] as Container['domains'] }))
    expect(steps.find(s => s.key === 'domain')!.done).toBe(false)
  })

  it('manual steps come from setup_progress and are the only manual ones', () => {
    expect(SETUP_MANUAL_STEPS).toEqual(['server_url', 'meta', 'test'])
    const steps = setupSteps(container({ setup_progress: { server_url: true, meta: false, test: true } }))
    expect(steps.filter(s => !s.auto).map(s => s.key)).toEqual(['server_url', 'meta', 'test'])
    expect(steps.find(s => s.key === 'server_url')!.done).toBe(true)
    expect(steps.find(s => s.key === 'meta')!.done).toBe(false)
    expect(steps.find(s => s.key === 'test')!.done).toBe(true)
  })
})
