import { describe, expect, it } from 'vitest'
import { REQUEST_LOG_CAP, requestLogScope } from '~/utils/request-log'

describe('Requests panel scope', () => {
  it('says the log keeps the last 1,000 requests, up to the plan’s days', () => {
    expect(REQUEST_LOG_CAP).toBe(1000)
    expect(requestLogScope(10)).toBe('Last 1,000 requests, up to 10 days')
    expect(requestLogScope(3)).toBe('Last 1,000 requests, up to 3 days')
    expect(requestLogScope(1)).toBe('Last 1,000 requests, up to 1 day')
  })
})
