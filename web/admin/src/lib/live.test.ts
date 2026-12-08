import { describe, expect, it } from 'vitest'
import { age, axisTop, percent } from './live'

describe('live figures', () => {
  it('says how old the last entry is', () => {
    const now = Date.parse('2026-12-08T10:00:00Z')

    expect(age(null, now)).toBe('No entry')
    expect(age('2026-12-08T09:35:00Z', now)).toBe('25 min ago')
    expect(age('2026-12-08T07:30:00Z', now)).toBe('2 h ago')
  })

  it('rounds the axis up and shows a missing figure as a dash', () => {
    expect(axisTop([0])).toBe(1)
    expect(axisTop([34, 30])).toBe(40)
    expect(percent(null)).toBe('-')
  })
})
