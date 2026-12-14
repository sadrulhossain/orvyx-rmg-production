import { useQuery } from '@tanstack/react-query'
import { useState, type KeyboardEvent } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Section, td, th, useSave } from '../components/orders/shared'
import { today } from '../lib/orders'

interface Column {
  hour: number
  kind: 'regular' | 'break' | 'overtime'
}

interface Report {
  order_id: number
  order_number: string
  line_id: number
  line_code: string
  calendar: Column[]
  days: { day: number; date: string; cells: Record<string, { id: number; quantity: number }> | []; total: number }[]
  summary: {
    expected: number
    total_output: number
    remaining: number
    total_hours: number
    hours_spent: number
    remaining_hours: number
    target_per_hour: string | null
    target_override: number | null
    current_per_hour: string | null
    required_per_hour: string | null
  }
}

interface Daily {
  date: string
  calendar: Column[]
  lines: { line_id: number; line_code: string; cells: Record<string, number> | []; total: number }[]
  total: number
}

interface Choice {
  id: number
  order_id: number
  order_number: string
  line_id: number
  line_code: string
  start_date: string
  end_date: string
}

const label = (hour: number) => `${String(hour).padStart(2, '0')}:00`
const cellOf = <T,>(cells: Record<string, T> | [], hour: number): T | undefined => (Array.isArray(cells) ? undefined : cells[String(hour)])

/** The line-wise hourly production report, and every line's day side by side. Entry is keyboard first: Tab across, Enter down. */
export function HourlyReportPage() {
  const can = useAuth((s) => s.can)
  const [setupId, setSetupId] = useState('')
  const [date, setDate] = useState(today())
  const [tab, setTab] = useState<'line' | 'daily'>('line')

  const choices = useQuery({
    queryKey: ['hourly-choices'],
    queryFn: async () => ((await api.request('GET', '/v1/hourly-report' as never)) as { data: { setups: Choice[] } }).data.setups,
  }).data
  const report = useQuery({
    queryKey: ['hourly', setupId],
    enabled: setupId !== '',
    queryFn: async () => ((await api.request('GET', `/v1/hourly-report/${setupId}` as never)) as { data: Report }).data,
  }).data
  const daily = useQuery({
    queryKey: ['hourly-daily', date],
    enabled: tab === 'daily',
    queryFn: async () => ((await api.request('GET', '/v1/hourly-report/daily' as never, { query: { date } as never })) as { data: Daily }).data,
  }).data

  const save = useSave(({ day, hour, value }: { day: string; hour: number; value: string }) => api.request('POST', '/v1/hourly-counts' as never, { body: { order_id: report?.order_id, line_id: report?.line_id, work_date: day, hour, quantity: Number(value) } as never }), 'Saved')

  const move = (event: KeyboardEvent<HTMLInputElement>, row: number, column: number) => {
    if (event.key !== 'Enter') return
    event.preventDefault()
    const next = event.currentTarget.closest('table')?.querySelector<HTMLInputElement>(`input[data-cell="${row + 1}:${column}"]`)
    next?.focus()
    next?.select()
  }

  const s = report?.summary

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Hourly report</h1>
      <div className="flex gap-2" role="tablist">
        {(['line', 'daily'] as const).map((t) => (
          <button key={t} type="button" role="tab" aria-selected={tab === t} className={`btn ${tab === t ? 'btn-primary' : 'btn-secondary'}`} onClick={() => setTab(t)}>
            {t === 'line' ? 'Line report' : 'Daily line production'}
          </button>
        ))}
      </div>

      {tab === 'line' && (
        <>
          <select className="field max-w-md" aria-label="Order and line" value={setupId} onChange={(e) => setSetupId(e.target.value)}>
            <option value="">Choose an order and line</option>
            {choices?.map((c) => (
              <option key={c.id} value={c.id}>
                {c.order_number} on {c.line_code}, {c.start_date} to {c.end_date}
              </option>
            ))}
          </select>

          {report && s && (
            <Section title={`${report.order_number} on ${report.line_code}`}>
              <div className="overflow-x-auto">
                <table className="w-full">
                  <thead>
                    <tr>
                      <th className={th}>Day</th>
                      {report.calendar.map((c) => (
                        <th key={c.hour} className={th}>
                          {label(c.hour)}
                          {c.kind === 'overtime' && <span className="block text-xs">overtime</span>}
                        </th>
                      ))}
                      <th className={th}>Total</th>
                    </tr>
                  </thead>
                  <tbody>
                    {report.days.map((d, row) => (
                      <tr key={d.day} className="border-t border-line">
                        <td className={td}>
                          {d.day} <span className="text-ink-muted">{d.date}</span>
                        </td>
                        {report.calendar.map((c, column) => {
                          const cell = cellOf(d.cells, c.hour)

                          return c.kind === 'break' ? (
                            <td key={c.hour} className={`${td} bg-canvas text-center text-ink-muted`}>
                              Break
                            </td>
                          ) : (
                            <td key={c.hour} className={td}>
                              <input
                                className="field w-16"
                                inputMode="numeric"
                                aria-label={`${d.date} ${label(c.hour)}`}
                                data-cell={`${row}:${column}`}
                                disabled={!can('floor_tracking.create')}
                                defaultValue={cell?.quantity ?? ''}
                                key={`${d.date}${c.hour}${cell?.quantity}`}
                                onKeyDown={(e) => move(e, row, column)}
                                onBlur={(e) => {
                                  const value = e.currentTarget.value.trim()
                                  if (value !== '' && value !== String(cell?.quantity ?? '') && /^\d+$/.test(value)) save.mutate({ day: d.date, hour: c.hour, value })
                                }}
                              />
                            </td>
                          )
                        })}
                        <td className={`${td} font-semibold`}>{d.total}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
              <dl className="grid gap-x-8 gap-y-1 sm:grid-cols-3">
                {[
                  ['Expected output', s.expected],
                  ['Current total output', s.total_output],
                  ['Remaining output', s.remaining],
                  ['Total hours', s.total_hours],
                  ['Hours spent', s.hours_spent],
                  ['Remaining hours', s.remaining_hours],
                  ['Target output per hour', s.target_override ?? s.target_per_hour ?? '-'],
                  ['Current output per hour', s.current_per_hour ?? '-'],
                  ['Required output per hour', s.required_per_hour ?? '-'],
                ].map(([name, value]) => (
                  <div key={name} className="flex justify-between gap-2 border-b border-line py-1">
                    <dt className="text-ink-muted">{name}</dt>
                    <dd className="font-semibold">{value}</dd>
                  </div>
                ))}
              </dl>
              <p className="text-sm text-ink-muted">Overtime output is counted in the totals. Overtime hours are not counted as hours spent.</p>
            </Section>
          )}
        </>
      )}

      {tab === 'daily' && (
        <Section title="Daily line production">
          <input className="field w-48" type="date" aria-label="Date" value={date} onChange={(e) => setDate(e.target.value)} />
          {daily && (
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead>
                  <tr>
                    <th className={th}>Line</th>
                    {daily.calendar.map((c) => (
                      <th key={c.hour} className={th}>
                        {label(c.hour)}
                      </th>
                    ))}
                    <th className={th}>Total</th>
                  </tr>
                </thead>
                <tbody>
                  {daily.lines.map((l) => (
                    <tr key={l.line_id} className="border-t border-line">
                      <td className={td}>{l.line_code}</td>
                      {daily.calendar.map((c) => (
                        <td key={c.hour} className={td}>
                          {c.kind === 'break' ? 'Break' : (cellOf(l.cells, c.hour) ?? '')}
                        </td>
                      ))}
                      <td className={`${td} font-semibold`}>{l.total}</td>
                    </tr>
                  ))}
                  <tr className="border-t-2 border-line font-semibold">
                    <td className={td}>Total</td>
                    <td className={td} colSpan={daily.calendar.length}></td>
                    <td className={td}>{daily.total}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          )}
        </Section>
      )}
    </section>
  )
}
