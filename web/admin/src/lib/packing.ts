import type { PackingRule } from './orders'

/** One carton of the buyer's rule in one colour, as quantity-grid cells keyed `colour:size`. */
export function ruleContents(rule: PackingRule, colourId: number, sizeId: number | null): Record<string, string> {
  if (rule.method === 'solid') {
    return sizeId === null ? {} : { [`${colourId}:${sizeId}`]: String(rule.pieces_per_carton) }
  }

  const set = rule.size_ratio.reduce((sum, r) => sum + r.quantity, 0)
  const sets = set > 0 ? Math.floor(rule.pieces_per_carton / set) : 0

  return Object.fromEntries(rule.size_ratio.map((r) => [`${colourId}:${r.size_id}`, String(r.quantity * sets)]))
}
