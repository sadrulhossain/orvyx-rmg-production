import { describe, expect, it } from 'vitest'
import { fromMatrix, statusMoves, toMatrix, total, trimDecimal, type Catalogs } from './orders'

describe('quantity grid', () => {
  const lines = [
    { colour_id: 1, size_id: 2, quantity: 30 },
    { colour_id: 1, size_id: 3, quantity: 12 },
  ]

  it('round-trips the order lines and leaves out blank and zero cells', () => {
    const matrix = { ...toMatrix(lines), '4:2': '', '4:3': '0' }

    expect(fromMatrix(matrix, [1, 4], [2, 3])).toEqual(lines)
    expect(total(matrix, [1, 4], [2, 3])).toBe(42)
  })

  it('drops the quantities of a removed colour', () => {
    expect(fromMatrix(toMatrix(lines), [4], [2, 3])).toEqual([])
  })
})

describe('status buttons', () => {
  const catalogs = {
    order_statuses: [
      { value: 'confirmed', label: 'Confirmed', next: ['planned', 'cancelled'] },
      { value: 'delivered', label: 'Delivered', next: ['closed'] },
    ],
  } as Catalogs

  it('never offers "planned": saving the plan sets it', () => {
    expect(statusMoves(catalogs, 'confirmed', () => true).map((m) => m.value)).toEqual(['cancelled'])
  })

  it('offers closing only with orders.close', () => {
    expect(statusMoves(catalogs, 'delivered', (p) => p === 'orders.update')).toEqual([])
    expect(statusMoves(catalogs, 'delivered', (p) => p === 'orders.close')).toEqual([{ value: 'closed', label: 'Approve closing' }])
  })
})

describe('decimals', () => {
  it('trims trailing zeros without touching whole numbers', () => {
    expect(trimDecimal('12.5000')).toBe('12.5')
    expect(trimDecimal('3.0000')).toBe('3')
    expect(trimDecimal('100')).toBe('100')
  })
})
