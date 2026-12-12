import { describe, expect, it } from 'vitest'
import { nextTabIndex } from '~/utils/landing/tabs'

describe('nextTabIndex', () => {
  it('wraps forward from the last tab', () => expect(nextTabIndex(2, 'ArrowRight', 3)).toBe(0))
  it('wraps backward from the first tab', () => expect(nextTabIndex(0, 'ArrowLeft', 3)).toBe(2))
  it('moves with ArrowDown and ArrowUp', () => {
    expect(nextTabIndex(0, 'ArrowDown', 3)).toBe(1)
    expect(nextTabIndex(1, 'ArrowUp', 3)).toBe(0)
  })
  it('Home goes to the first tab', () => expect(nextTabIndex(1, 'Home', 3)).toBe(0))
  it('End goes to the last tab', () => expect(nextTabIndex(1, 'End', 3)).toBe(2))
  it('ignores other keys', () => expect(nextTabIndex(1, 'a', 3)).toBeNull())
})
