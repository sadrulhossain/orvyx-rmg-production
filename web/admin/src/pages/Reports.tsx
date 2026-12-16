import { useState } from 'react'
import { FormField } from '../components/FormField'
import { useData } from '../components/floor/shared'
import { Section, td, th } from '../components/orders/shared'
import { toast } from '../components/Toast'
import { downloadFile } from '../lib/csv'

interface Report {
  from: string
  to: string
  columns: string[]
  rows: (string | number | null)[][]
}

const REPORTS = [
  { value: 'production', label: 'Production' },
  { value: 'quality', label: 'Quality' },
  { value: 'fabric', label: 'Fabric utilisation' },
  { value: 'stations', label: 'Work in progress by station (now)' },
  { value: 'rework', label: 'Defects, rework and recovery' },
]

export function ReportsPage() {
  const [name, setName] = useState('production')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const query: Record<string, string> = {}
  if (from) query.from = from
  if (to) query.to = to
  const report = useData<Report>(['reports', name, from, to], `/v1/reports/${name}`, query)

  const download = () => {
    void downloadFile(`/v1/reports/${name}/export?${new URLSearchParams(query)}`, `${name}.csv`).catch(() => toast.error('Could not export'))
  }

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Reports</h1>
      <div className="flex flex-wrap items-end gap-3">
        <div className="w-56">
          <FormField label="Report" name="report" type="select" options={REPORTS} value={name} onChange={(v) => setName(String(v))} />
        </div>
        <div className="w-44">
          <FormField label="From" name="from" type="date" value={from || (report.data?.from ?? '')} onChange={(v) => setFrom(String(v))} />
        </div>
        <div className="w-44">
          <FormField label="To" name="to" type="date" value={to || (report.data?.to ?? '')} onChange={(v) => setTo(String(v))} />
        </div>
        <button type="button" className="btn btn-secondary" onClick={download}>
          Export CSV
        </button>
      </div>
      {report.isError && (
        <p role="alert" className="text-danger">
          Could not load the report. A period can be up to 92 days.
        </p>
      )}
      {report.data && (
        <Section title={REPORTS.find((r) => r.value === name)!.label}>
          {report.data.rows.length === 0 ? (
            <p className="text-ink-muted">Nothing in this period.</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead>
                  <tr>
                    {report.data.columns.map((h) => (
                      <th key={h} className={th}>
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {report.data.rows.map((row, i) => (
                    <tr key={i} className="border-t border-line">
                      {row.map((cell, j) => (
                        <td key={j} className={td}>
                          {cell ?? '-'}
                        </td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Section>
      )}
    </section>
  )
}
