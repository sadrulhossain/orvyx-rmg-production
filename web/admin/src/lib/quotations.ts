/** Shapes and pure helpers of the quotation screens. */

export interface Totals {
  goods: string
  manufacturing: string
  profit: string
  batch_price: string
  unit_price: string
  quoted_unit_price: string
  quoted_batch_price: string
  order_value: string
}

export interface GoodsLine {
  material_id: number | null
  description: string
  unit_label: string | null
  quantity: string
  unit_price: string
  amount?: string
}

export interface Quotation {
  id: number
  number: string
  status: string
  status_label: string
  style_code: string
  style_name: string
  buyer_name: string
  order_id: number | null
  order_number: string | null
  currency: string
  order_quantity: number
  production_days: number
  lines_required: number | null
  normal_rate: number | null
  profit_amount: string | null
  profit_percent: string | null
  notes: string | null
  batches: number
  totals: Totals
  totals_bdt: Totals
  hours: number
  lines_needed: string | null
  capacity: number | null
  goods: GoodsLine[]
  lumps: { description: string; amount: string }[]
  costs: { key: string; label: string; amount: string }[]
  colours: { colour_id: number; quantity: number | null }[]
  size_ratio: { size_id: number; pieces: number }[]
  breakdown: { colour: string; size: string; quantity: number }[]
}

/** A stored amount (four decimals) as typed: trailing zeros dropped, at least two decimals kept. */
export const trim = (amount: string) => amount.replace(/(\.\d\d\d*?)0+$/, '$1')

/** An amount for reading: two decimals. */
export const money = (amount: string) => Number(amount).toFixed(2)

/** The breakdown as a colour by size grid, in the order the rows come. */
export function grid(rows: Quotation['breakdown']) {
  const sizes = [...new Set(rows.map((r) => r.size))]
  const colours = [...new Set(rows.map((r) => r.colour))]

  return {
    sizes,
    rows: colours.map((colour) => {
      const cells = sizes.map((size) => rows.find((r) => r.colour === colour && r.size === size)?.quantity ?? 0)

      return { colour, cells, total: cells.reduce((a, b) => a + b, 0) }
    }),
    totals: sizes.map((size) => rows.filter((r) => r.size === size).reduce((a, r) => a + r.quantity, 0)),
  }
}
