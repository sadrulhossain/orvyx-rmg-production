import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField } from '../components/FormField'
import { HourChart, type Hour } from '../components/HourChart'
import { Section, td, th } from '../components/orders/shared'
import { age, percent, type Live, type LiveLine } from '../lib/live'

/** The figures of one day, asked again at the interval the API gives. */
export function useLive(date: string, sectionId: string | null = null) {
  return useQuery({
    queryKey: ['live', date, sectionId],
    queryFn: async () => ((await api.request('GET', '/v1/analytics' as never, { query: { date: date || undefined, section_id: sectionId ?? undefined } as never })) as { data: Live }).data,
    refetchInterval: (query) => (query.state.data?.refresh_seconds ?? 30) * 1000,
  })
}

export function LivePage() {
  const can = useAuth((s) => s.can)
  const [date, setDate] = useState('')
  const [line, setLine] = useState<LiveLine | null>(null)
  const live = useLive(date)

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-end justify-between gap-2">
        <h1 className="text-2xl font-semibold">Live dashboard</h1>
        <div className="w-44">
          <FormField label="Date" name="date" type="date" value={date || (live.data?.date ?? '')} onChange={(v) => setDate(String(v))} />
        </div>
      </header>
      {live.isError && (
        <p role="alert" className="text-danger">
          Could not load the figures. What is shown may be old.
        </p>
      )}
      {live.data?.sections.length === 0 && <p className="text-ink-muted">No lines to show.</p>}

      {live.data && live.data.bottlenecks.length > 0 && (
        <Section title="Work piling up">
          <ul>
            {live.data.bottlenecks.map((b) => (
              <li key={b.order_id}>
                <span className="font-semibold">{b.order_number}</span>
                {`: ${b.stage} holds ${b.holding} of ${b.ordered} pieces.`}
              </li>
            ))}
          </ul>
          {can('floor_tracking.view') && (
            <Link to="/floor" className="underline">
              Work in progress by stage
            </Link>
          )}
        </Section>
      )}

      {live.data?.sections.map((section) => (
        <Section
          key={section.id}
          title={section.name}
          actions={
            <>
              <span className="text-ink-muted">{`${section.output} pieces, ${percent(section.attainment)} of target, ${section.dhu ?? '-'} defects per 100, right first time ${percent(section.right_first_time)}`}</span>
              <Link to={`/wall?section=${section.id}`} className="btn btn-secondary">
                Wall board
              </Link>
            </>
          }
        >
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['Line', 'Passed', 'Of target', 'Per hour now', 'Per hour needed', 'Defects per 100', 'Right first time', 'Last entry'].map((h) => (
                    <th key={h} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {section.lines.map((l) => (
                  <tr key={l.id} className="border-t border-line">
                    <td className={td}>
                      <button type="button" className="underline" aria-expanded={line?.id === l.id} onClick={() => setLine(line?.id === l.id ? null : l)}>
                        {l.code}
                      </button>{' '}
                      <span className="text-ink-muted">{l.name}</span>
                    </td>
                    <td className={td}>{l.output}</td>
                    <td className={`${td} font-semibold ${l.behind ? 'text-danger' : ''}`}>{`${percent(l.attainment)}${l.behind ? ' behind' : ''}`}</td>
                    <td className={td}>{l.current_per_hour ?? '-'}</td>
                    <td className={td}>{l.required_per_hour ?? '-'}</td>
                    <td className={td}>{l.dhu ?? '-'}</td>
                    <td className={td}>{percent(l.right_first_time)}</td>
                    <td className={td}>{age(l.last_entry_at)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {line && section.lines.some((l) => l.id === line.id) && <LineHours line={line} date={live.data.date} refresh={live.data.refresh_seconds} />}
        </Section>
      ))}
    </section>
  )
}

function LineHours({ line, date, refresh }: { line: LiveLine; date: string; refresh: number }) {
  const hours = useQuery({
    queryKey: ['live', 'line', line.id, date],
    queryFn: async () => ((await api.request('GET', `/v1/analytics/lines/${line.id}` as never, { query: { date } as never })) as { data: Hour[] }).data,
    refetchInterval: refresh * 1000,
  })

  return (
    <div className="border-t border-line pt-3">
      <h3 className="font-semibold">{`${line.code} on ${date}`}</h3>
      {hours.data?.length === 0 && <p className="text-ink-muted">Nothing recorded.</p>}
      {hours.data && hours.data.length > 0 && <HourChart hours={hours.data} />}
    </div>
  )
}
