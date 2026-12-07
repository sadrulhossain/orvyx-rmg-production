import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../../api'
import { useAuth } from '../../auth/store'
import { trimDecimal } from '../../lib/orders'
import { IconButton } from '../IconButton'
import { Section, td, th, useAll, useSave } from './shared'

interface BreakdownView {
  stages: { key: string; label: string }[]
  lines: { operation_id: number; operation_code: string; operation_name: string; stage_key: string; smv: string }[]
  total_smv: string
}

/** A style's operations and standard minutes: what hourly line targets are worked out from. */
export function Breakdown({ styleId }: { styleId: number }) {
  const query = useQuery({
    queryKey: ['breakdown', styleId],
    queryFn: async () => ((await api.request('GET', `/v1/styles/${styleId}/operations` as never)) as { data: BreakdownView }).data,
  }).data

  return query ? <Editor key={JSON.stringify(query.lines)} styleId={styleId} view={query} /> : null
}

function Editor({ styleId, view }: { styleId: number; view: BreakdownView }) {
  const can = useAuth((s) => s.can)
  const editable = can('operations.update') && can('operations.view')
  const [rows, setRows] = useState(() => view.lines.map((l) => ({ stage_key: l.stage_key, operation_id: String(l.operation_id), smv: trimDecimal(l.smv) })))
  const change = (index: number, patch: Partial<(typeof rows)[number]>) => setRows((all) => all.map((r, i) => (i === index ? { ...r, ...patch } : r)))

  const save = useSave(
    () => api.request('PUT', `/v1/styles/${styleId}/operations` as never, { body: { lines: rows.map((r) => ({ stage_key: r.stage_key || null, operation_id: r.operation_id || null, smv: r.smv || null })) } as never }),
    'Operations saved',
  )

  return (
    <Section title="Operations" actions={<span className="text-ink-muted">{trimDecimal(view.total_smv)} standard minutes per piece</span>}>
      {!editable ? (
        <ul className="divide-y divide-line">
          {view.lines.map((l) => (
            <li key={`${l.stage_key}:${l.operation_id}`} className="py-1">
              {view.stages.find((s) => s.key === l.stage_key)?.label}: {l.operation_code} - {l.operation_name}, {trimDecimal(l.smv)} min
            </li>
          ))}
          {view.lines.length === 0 && <li className="text-ink-muted">No operations yet.</li>}
        </ul>
      ) : (
        <Form view={view} rows={rows} change={change} setRows={setRows} onSave={() => save.mutate()} saving={save.isPending} />
      )}
    </Section>
  )
}

type Draft = { stage_key: string; operation_id: string; smv: string }

function Form({ view, rows, change, setRows, onSave, saving }: { view: BreakdownView; rows: Draft[]; change: (i: number, patch: Partial<Draft>) => void; setRows: React.Dispatch<React.SetStateAction<Draft[]>>; onSave: () => void; saving: boolean }) {
  const operations = useAll<{ id: number; code: string; name: string; smv: string }>('operations')

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        onSave()
      }}
    >
      <table className="w-full">
        <thead>
          <tr>
            {['Stage', 'Operation', 'Standard minutes', ''].map((h, i) => (
              <th key={i} className={th}>
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row, i) => (
            <tr key={i} className="border-t border-line">
              <td className={td}>
                <select className="field" aria-label="Stage" value={row.stage_key} onChange={(e) => change(i, { stage_key: e.target.value })}>
                  <option value="">-</option>
                  {view.stages.map((s) => (
                    <option key={s.key} value={s.key}>
                      {s.label}
                    </option>
                  ))}
                </select>
              </td>
              <td className={td}>
                <select className="field" aria-label="Operation" value={row.operation_id} onChange={(e) => change(i, { operation_id: e.target.value, smv: '' })}>
                  <option value="">-</option>
                  {operations.map((o) => (
                    <option key={o.id} value={o.id}>
                      {o.code} - {o.name}
                    </option>
                  ))}
                </select>
              </td>
              <td className={td}>
                <input className="field w-28" inputMode="decimal" aria-label="Standard minutes" placeholder={trimDecimal(operations.find((o) => String(o.id) === row.operation_id)?.smv)} value={row.smv} onChange={(e) => change(i, { smv: e.target.value })} />
              </td>
              <td className={td}>
                <IconButton variant="row-danger" icon="trash" label="Remove operation" onClick={() => setRows((all) => all.filter((_, x) => x !== i))} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
      <div className="flex justify-between gap-2">
        <IconButton showText variant="secondary" icon="plus" label="Add operation" onClick={() => setRows((all) => [...all, { stage_key: all.at(-1)?.stage_key ?? '', operation_id: '', smv: '' }])} />
        <IconButton showText type="submit" variant="primary" icon="save" label="Save operations" disabled={saving} />
      </div>
    </form>
  )
}
