import { describe, expect, it } from 'vitest'
import { barGeometry, fmtCount, niceMax, projectMonthEnd, shortDay, sinceDay } from '~/utils/usage-charts'

const DAY = 86_400_000
const d0 = new Date('2026-12-01T00:00:00Z')
const after = (days: number) => new Date(d0.getTime() + days * DAY)

describe('projectMonthEnd', () => {
  it('carries the pace so far to the end of the window', () => {
    expect(projectMonthEnd(1000, d0, after(30), after(10))).toBe(3000)
  })
  it('is null until one full day has passed', () => {
    expect(projectMonthEnd(50, d0, after(30), after(0.99))).toBeNull()
    expect(projectMonthEnd(50, d0, after(30), after(1))).toBe(1500)
  })
  it('is the count itself once the window is over', () => {
    expect(projectMonthEnd(1000, d0, after(30), after(31))).toBe(1000)
  })
  it('is 0 with no requests', () => expect(projectMonthEnd(0, d0, after(30), after(10))).toBe(0))
  it('is null for an empty or invalid window', () => {
    expect(projectMonthEnd(10, d0, d0, after(10))).toBeNull()
    expect(projectMonthEnd(10, new Date(''), after(30), after(10))).toBeNull()
  })
})

describe('niceMax', () => {
  it.each([[0, 1], [1, 1], [3, 5], [5, 5], [6, 10], [11, 20], [37, 50], [1000, 1000], [1001, 2000], [2_400_000, 5_000_000]])('%i → %i', (max, nice) => {
    expect(niceMax(max)).toBe(nice)
  })
  it('falls back to 1 for a value that cannot be a scale', () => {
    expect(niceMax(-4)).toBe(1)
    expect(niceMax(Number.NaN)).toBe(1)
  })
})

describe('barGeometry', () => {
  it('draws bars against the niceMax scale, standing on the baseline', () => {
    const [a, b, zero] = barGeometry([25, 50, 0], 30, 100)
    expect(a).toEqual({ x: 1, y: 50, w: 8, h: 50 })
    expect(b).toEqual({ x: 11, y: 0, w: 8, h: 100 })
    expect(zero).toEqual({ x: 21, y: 100, w: 8, h: 0 })
  })
  it('gives every bar height 0, never NaN, when all values are zero', () => {
    const bars = barGeometry([0, 0, 0], 300, 100)
    expect(bars.map(b => b.h)).toEqual([0, 0, 0])
    expect(bars.flatMap(b => [b.x, b.y, b.w, b.h]).every(Number.isFinite)).toBe(true)
  })
  it('centres a single value in the width, no thicker than 24px', () => {
    expect(barGeometry([10], 300, 100)).toEqual([{ x: 138, y: 0, w: 24, h: 100 }])
  })
  it('returns no bars for no values', () => expect(barGeometry([], 300, 100)).toEqual([]))
  it('keeps 90 bars on a phone visible, inside the plot and apart', () => {
    const bars = barGeometry(Array.from({ length: 90 }, (_, i) => i + 1), 250, 100)
    expect(Math.min(...bars.map(b => b.w))).toBeGreaterThan(1)
    bars.slice(1).forEach((b, i) => expect(b.x).toBeGreaterThan(bars[i]!.x + bars[i]!.w))
    expect(bars[0]!.x).toBeGreaterThanOrEqual(0)
    expect(bars[89]!.x + bars[89]!.w).toBeLessThanOrEqual(250)
  })
  it('keeps a tiny value beside a huge one visible', () => {
    expect(barGeometry([1, 1_000_000], 100, 100)[0]).toMatchObject({ y: 99, h: 1 })
  })
  it('never has a negative width when the plot has none', () => {
    expect(barGeometry([1, 2], 0, 100).map(b => b.w)).toEqual([0, 0])
  })
})

describe('shortDay', () => {
  it('writes a UTC day', () => {
    expect(shortDay('2026-11-27')).toBe('27 Nov')
    expect(shortDay('2026-09-01')).toBe('1 Sep')
    expect(shortDay('2026-12-26T23:30:00Z')).toBe('26 Dec')
  })
  it('is empty for an invalid date', () => expect(shortDay('nope')).toBe(''))
})

describe('sinceDay', () => {
  const now = new Date('2026-12-26T12:00:00Z')
  it('is the short day within the current UTC year', () => expect(sinceDay('2026-09-03T10:00:00Z', now)).toBe('3 Sep'))
  it('adds the year when it is another one', () => {
    expect(sinceDay('2025-09-03T10:00:00Z', now)).toBe('3 Sep 2025')
    expect(sinceDay('2026-12-31T23:30:00Z', new Date('2027-01-01T00:30:00Z'))).toBe('31 Dec 2026')
  })
  it('is empty for an invalid date', () => expect(sinceDay('nope', now)).toBe(''))
})

describe('fmtCount', () => {
  it.each([[0, '0'], [999, '999'], [48731, '48,731'], [1234567, '1,234,567']])('%i → %s', (n, text) => {
    expect(fmtCount(n)).toBe(text)
  })
})
