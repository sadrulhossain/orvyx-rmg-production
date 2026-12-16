/** Shapes and pure helpers of the style and order screens. */

export interface Option {
  value: string
  label: string
}

export interface Catalogs {
  garment_types: Option[]
  order_statuses: (Option & { next: string[] })[]
  packing_methods: Option[]
  document_kinds: Option[]
  bom_bases: Option[]
  roundings: Option[]
  currencies: Option[]
  max_upload_mb: number
}

export interface BomLine {
  material_id: number
  material_code?: string
  material_name?: string
  unit_code?: string
  colour_id: number | null
  size_id: number | null
  basis: string
  consumption: string
  wastage_percent: string | null
  rounding: string
  by_colour_set: boolean
  notes: string | null
}

export interface DocumentFile {
  id: number
  kind_label: string
  name: string
  size: number
}

export interface OrderLine {
  colour_id: number
  size_id: number
  quantity: number
}

export interface PackingRule {
  method: string
  pieces_per_carton: number
  size_ratio: { size_id: number; quantity: number }[]
  instructions: string | null
}

export interface Style {
  id: number
  code: string
  name: string
  buyer_id: number
  buyer_name: string
  garment_type: string
  garment_type_label: string
  description: string | null
  is_active: boolean
  fabric_composition: { fibre: string; percent: number }[]
  bom_lines: BomLine[]
  documents: DocumentFile[]
}

export interface Order {
  approval_date: string | null
  approval_reference: string | null
  approved_by: string | null
  id: number
  unit_price: string | null
  production_days: number | null
  number: string
  buyer_name: string
  style_id: number
  style_code: string
  buyer_po: string | null
  order_date: string
  delivery_date: string
  status: string
  status_label: string
  is_abnormal: boolean
  currency: string
  exchange_rate: string
  size_ratio: { size_id: number; pieces: number }[] | Record<string, number>
  notes: string | null
  quantity: number
  editable: boolean
  certification_codes: string[]
  lines: OrderLine[]
  bom_lines: BomLine[]
  packing_rule: PackingRule | null
  documents: DocumentFile[]
}

/** Quantities of the colour x size grid, keyed "colour:size", kept as typed. */
export type Matrix = Record<string, string>

export const cell = (colour: number, size: number) => `${colour}:${size}`

export function toMatrix(lines: OrderLine[]): Matrix {
  return Object.fromEntries(lines.map((l) => [cell(l.colour_id, l.size_id), String(l.quantity)]))
}

/** Empty and zero cells are not order lines. Anything else is sent for the API to judge. */
export function fromMatrix(matrix: Matrix, colours: number[], sizes: number[]): OrderLine[] {
  return colours.flatMap((colour_id) =>
    sizes.flatMap((size_id) => {
      const quantity = Number(matrix[cell(colour_id, size_id)] || 0)

      return quantity === 0 ? [] : [{ colour_id, size_id, quantity }]
    }),
  )
}

export function total(matrix: Matrix, colours: number[], sizes: number[]): number {
  return fromMatrix(matrix, colours, sizes).reduce((sum, l) => sum + (Number.isFinite(l.quantity) ? l.quantity : 0), 0)
}

/**
 * Where an order may go from here, as buttons. `planned` is set by saving the plan, never by hand; closing needs its
 * own permission.
 */
export function statusMoves(catalogs: Catalogs | undefined, status: string, can: (permission: string) => boolean): Option[] {
  const next = catalogs?.order_statuses.find((s) => s.value === status)?.next ?? []

  // Saving the plan, the packing screen and the deliveries set the others.
  return next
    .filter((to) => !['planned', 'packed', 'delivered'].includes(to) && !(status === 'packed' && to === 'in_production') && can(to === 'closed' ? 'orders.close' : 'orders.update'))
    .map((to) => ({ value: to, label: STATUS_ACTIONS[to] ?? to }))
}

const STATUS_ACTIONS: Record<string, string> = {
  confirmed: 'Confirm',
  in_production: 'Start production',
  closed: 'Approve closing',
  cancelled: 'Cancel order',
}

/** "12.5000" -> "12.5", "3.0000" -> "3". Display only: the value stays an exact decimal string. */
export function trimDecimal(value: string | null | undefined): string {
  if (!value) return ''

  return value.includes('.') ? value.replace(/0+$/, '').replace(/\.$/, '') : value
}

export function fileSize(bytes: number): string {
  return bytes < 1024 * 1024 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1024 / 1024).toFixed(1)} MB`
}

/** Today in the computer's own time zone, as a date input value. */
export function today(): string {
  const d = new Date()

  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

/** Piece numbers as typed, "3, 7 12"; null when none. */
export const pieceList = (text: string) => {
  const numbers = text.split(/[^0-9]+/).filter(Boolean).map(Number)

  return numbers.length > 0 ? numbers : null
}
