import { describe, expect, it } from 'vitest'
import { grid, money, trim } from './quotations'

describe('quotation helpers', () => {
  it('formats amounts', () => {
    expect(money('4.2042')).toBe('4.20')
    expect(trim('36.5000')).toBe('36.50')
    expect(trim('0.0200')).toBe('0.02')
    expect(trim('4.2042')).toBe('4.2042')
  })

  it('builds the colour by size grid with totals', () => {
    const g = grid([
      { colour: 'Red', size: 'S', quantity: 2 },
      { colour: 'Red', size: 'M', quantity: 3 },
      { colour: 'Blue', size: 'M', quantity: 4 },
    ])

    expect(g.sizes).toEqual(['S', 'M'])
    expect(g.rows).toEqual([
      { colour: 'Red', cells: [2, 3], total: 5 },
      { colour: 'Blue', cells: [0, 4], total: 4 },
    ])
    expect(g.totals).toEqual([2, 7])
  })
})
