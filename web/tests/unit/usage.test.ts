import { describe, expect, it } from 'vitest'
import type { Usage } from '~/utils/types'
import { accountUsage } from '~/utils/usage'

const usage = (own: number): Usage => ({
  requests: 1492, container_requests: own, limit: 500_000, percent: 0, state: 'ok',
  window_started_at: null, window_ends_at: null, grace_ends_at: null,
})

describe('accountUsage', () => {
  it('counts the shared pool once, however many containers carry it', () => {
    const list = [{ usage: usage(678) }, { usage: usage(814) }]
    expect(accountUsage(list)?.requests).toBe(1492)
    expect(list.reduce((n, c) => n + c.usage.container_requests!, 0)).toBe(1492)
  })

  it('is null without usage', () => {
    expect(accountUsage([])).toBeNull()
    expect(accountUsage([{}])).toBeNull()
  })
})
