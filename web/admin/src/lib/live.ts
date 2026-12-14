/** Shapes and pure helpers of the live dashboard and wall board. */

export interface LiveLine {
  id: number
  code: string
  name: string
  hours_worked: number
  output: number
  expected: number
  attainment: number | null
  behind: boolean
  current_per_hour: string | null
  required_per_hour: string | null
  dhu: number | null
  right_first_time: number | null
  last_entry_at: string | null
}

export interface LiveSection {
  id: number
  name: string
  output: number
  attainment: number | null
  dhu: number | null
  right_first_time: number | null
  behind: number
  lines: LiveLine[]
}

export interface Live {
  date: string
  refresh_seconds: number
  sections: LiveSection[]
  bottlenecks: { order_id: number; order_number: string; stage: string; holding: number; ordered: number }[]
}

export const percent = (value: number | null) => (value === null ? '-' : `${value}%`)

/** How old the last entry is, so stale figures are not read as current. */
export function age(at: string | null, now = Date.now()): string {
  if (at === null) return 'No entry'
  const minutes = Math.max(0, Math.round((now - new Date(at).getTime()) / 60_000))

  if (minutes < 1) return 'Just now'
  if (minutes < 60) return `${minutes} min ago`

  return `${Math.floor(minutes / 60)} h ago`
}

/** A round number at or above the largest value, for the top of a chart's axis. */
export function axisTop(values: number[]): number {
  const largest = Math.max(1, ...values)
  const step = 10 ** Math.floor(Math.log10(largest))

  return Math.ceil(largest / step) * step
}
