import { describe, expect, it } from 'vitest'
import { ruleContents } from './packing'

describe('a carton from the packing rule', () => {
  it('holds one size when packed solid', () => {
    const rule = { method: 'solid', pieces_per_carton: 24, size_ratio: [], instructions: null }

    expect(ruleContents(rule, 1, 3)).toEqual({ '1:3': '24' })
    expect(ruleContents(rule, 1, null)).toEqual({})
  })

  it('repeats the size ratio up to the carton size', () => {
    const rule = { method: 'size_ratio', pieces_per_carton: 12, size_ratio: [{ size_id: 2, quantity: 2 }, { size_id: 3, quantity: 1 }], instructions: null }

    expect(ruleContents(rule, 5, null)).toEqual({ '5:2': '8', '5:3': '4' })
  })
})
