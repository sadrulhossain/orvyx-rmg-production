import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../../api'
import { IconButton } from '../IconButton'
import { Section, td, th, useAll, useSave } from './shared'
import { OrderSuggestions } from './Suggestions'

interface Process {
  process_key: string
  name: string
  complicated: boolean
  delicate: boolean
  operators?: number
  machines?: { machine_type: string; quantity: number }[]
}

interface Setup {
  id: number
  line_id: number
  line_code: string
  start_date: string
  end_date: string
  target_override: number | null
  target_per_hour: number | null
  machines: number
  machine_capacity: number
  processes: Process[]
  moves: { effective_from: string; reason: string }[]
}

interface View {
  processes: Process[]
  target: { quantity: number; days: number; hours: number; lines: number; unrounded: string | null; rounded: number | null }
  floor: { capacity_by_area: number; capacity_by_lines: number; lines: number; machines_per_line: number }
  templates: { id: number; name: string }[]
  setups: Setup[]
}

type Draft = Record<string, { operators: string; machines: string; delicate: boolean }>

/** "Machine A: 2, Machine B: 1" <-> [{machine_type, quantity}]. Machine types are free labels. */
const parseMachines = (text: string) =>
  text
    .split(',')
    .map((part) => part.trim())
    .filter(Boolean)
    .map((part) => {
      const [type, quantity] = part.split(':').map((s) => s.trim())

      return { machine_type: type ?? '', quantity: Number(quantity ?? 1) || 1 }
    })
const formatMachines = (machines: { machine_type: string; quantity: number }[] = []) => machines.map((m) => `${m.machine_type}: ${m.quantity}`).join(', ')

/** The planner's line setup of an order: machines and operators for each process on each line. Nothing is calculated. */
export function LineSetupPlanner({ orderId, editable }: { orderId: number; editable: boolean }) {
  const lines = useAll<{ id: number; code: string; name: string; is_active: boolean }>('lines')
  const [lineId, setLineId] = useState('')
  const [from, setFrom] = useState('')
  const [to, setTo] = useState('')
  const [override, setOverride] = useState('')
  const [template, setTemplate] = useState('')
  const [draft, setDraft] = useState<Draft>({})
  const [effective, setEffective] = useState('')
  const [reason, setReason] = useState('')
  const [name, setName] = useState('')

  const view = useQuery({
    queryKey: ['line-setup', orderId],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${orderId}/line-setup` as never)) as { data: View }).data,
  }).data

  const save = useSave(
    () =>
      api.request('PUT', `/v1/orders/${orderId}/line-setup` as never, {
        body: {
          line_id: Number(lineId),
          start_date: from,
          end_date: to,
          target_override: override ? Number(override) : null,
          ...(template
            ? { template_id: Number(template) }
            : {
                processes: (view?.processes ?? []).flatMap((p) => {
                  const row = draft[p.process_key]
                  const machines = parseMachines(row?.machines ?? '')

                  return row && (Number(row.operators) > 0 || machines.length > 0) ? [{ process_key: p.process_key, operators: Number(row.operators) || 0, delicate: row.delicate, machines }] : []
                }),
              }),
          effective_from: effective || null,
          reason: reason || null,
        } as never,
      }),
    'Line setup saved',
  )
  const remove = useSave((id: number) => api.request('DELETE', `/v1/line-setups/${id}` as never), 'Taken off the line')
  const keep = useSave((id: number) => api.request('POST', `/v1/line-setups/${id}/template` as never, { body: { name } as never }), 'Template saved')

  if (!view) return null

  const edit = (setup: Setup) => {
    setLineId(String(setup.line_id))
    setFrom(setup.start_date)
    setTo(setup.end_date)
    setOverride(setup.target_override ? String(setup.target_override) : '')
    setTemplate('')
    setDraft(Object.fromEntries(setup.processes.map((p) => [p.process_key, { operators: String(p.operators ?? 0), machines: formatMachines(p.machines), delicate: p.delicate }])))
  }
  const set = (key: string, patch: Partial<Draft[string]>) => setDraft((all) => ({ ...all, [key]: { ...(all[key] ?? { operators: '', machines: '', delicate: false }), ...patch } }))
  const t = view.target

  return (
    <Section title="Line setup">
      <p className="text-ink-muted">
        Floor capacity: {view.floor.capacity_by_area} machines by area, {view.floor.capacity_by_lines} by lines ({view.floor.lines} lines of {view.floor.machines_per_line}).
        {t.unrounded && (
          <>
            {' '}
            Target per hour per line: {t.unrounded} (shown as {t.rounded}) = {t.quantity} pieces / ({t.days} days x {t.hours} hours x {t.lines} lines).
          </>
        )}
      </p>

      <OrderSuggestions orderId={orderId} />

      {view.setups.map((s) => (
        <div key={s.id} className="rounded-lg border border-line p-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <strong>
              {s.line_code}: {s.start_date} to {s.end_date}, {s.machines} of {s.machine_capacity} machines, {s.target_per_hour ?? '-'} an hour
            </strong>
            {editable && (
              <span className="flex gap-2">
                <IconButton variant="secondary" icon="pencil" label="Change this setup" onClick={() => edit(s)} />
                <IconButton variant="row-danger" icon="trash" label="Take off the line" onClick={() => remove.mutate(s.id)} />
              </span>
            )}
          </div>
          <table className="w-full">
            <thead>
              <tr>
                {['Process', 'Machines', 'Operators'].map((h) => (
                  <th key={h} className={th}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {s.processes.map((p) => (
                <tr key={p.process_key} className="border-t border-line">
                  <td className={td}>
                    {p.name}
                    {p.complicated && ' *'}
                    {p.delicate && <span className="ml-1 text-sm text-ink-muted">(delicate: expert workers, more machines)</span>}
                  </td>
                  <td className={td}>{formatMachines(p.machines)}</td>
                  <td className={td}>{p.operators}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {s.moves.length > 0 && (
            <ul className="mt-2 text-sm text-ink-muted">
              {s.moves.map((m, i) => (
                <li key={i}>
                  From {m.effective_from}: {m.reason}
                </li>
              ))}
            </ul>
          )}
          {editable && (
            <form
              className="mt-2 flex flex-wrap items-end gap-2"
              noValidate
              onSubmit={(e) => {
                e.preventDefault()
                keep.mutate(s.id)
              }}
            >
              <input className="field" aria-label="Template name" placeholder="Template name" value={name} onChange={(e) => setName(e.target.value)} />
              <IconButton showText type="submit" variant="secondary" icon="layers" label="Save as template" disabled={keep.isPending || !name} />
            </form>
          )}
        </div>
      ))}

      {editable && (
        <form
          className="space-y-3"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            save.mutate()
          }}
        >
          <div className="flex flex-wrap items-end gap-2">
            <select className="field" aria-label="Line" value={lineId} onChange={(e) => setLineId(e.target.value)}>
              <option value="">Line</option>
              {lines.filter((l) => l.is_active).map((l) => (
                <option key={l.id} value={l.id}>
                  {l.code} - {l.name}
                </option>
              ))}
            </select>
            <input className="field" type="date" aria-label="From" value={from} onChange={(e) => setFrom(e.target.value)} />
            <input className="field" type="date" aria-label="To" value={to} onChange={(e) => setTo(e.target.value)} />
            <input className="field w-32" inputMode="numeric" aria-label="Target per hour" placeholder={t.rounded ? `Target ${t.rounded}` : 'Target'} value={override} onChange={(e) => setOverride(e.target.value)} />
            <select className="field" aria-label="Template" value={template} onChange={(e) => setTemplate(e.target.value)}>
              <option value="">Enter by hand</option>
              {view.templates.map((tpl) => (
                <option key={tpl.id} value={tpl.id}>
                  Copy template: {tpl.name}
                </option>
              ))}
            </select>
          </div>
          {!template && (
            <table className="w-full">
              <thead>
                <tr>
                  {['Process', 'Machines (type: quantity, ...)', 'Operators', 'Delicate'].map((h) => (
                    <th key={h} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {view.processes.map((p) => (
                  <tr key={p.process_key} className="border-t border-line">
                    <td className={td}>
                      {p.name}
                      {p.complicated && ' *'}
                    </td>
                    <td className={td}>
                      <input className="field" aria-label={`Machines for ${p.name}`} placeholder="Machine A: 2, Machine B: 1" value={draft[p.process_key]?.machines ?? ''} onChange={(e) => set(p.process_key, { machines: e.target.value })} />
                    </td>
                    <td className={td}>
                      <input className="field w-20" inputMode="numeric" aria-label={`Operators for ${p.name}`} value={draft[p.process_key]?.operators ?? ''} onChange={(e) => set(p.process_key, { operators: e.target.value })} />
                    </td>
                    <td className={td}>
                      <input type="checkbox" aria-label={`${p.name} is delicate`} checked={draft[p.process_key]?.delicate ?? p.delicate} onChange={(e) => set(p.process_key, { delicate: e.target.checked })} />
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          <div className="flex flex-wrap items-end gap-2">
            <input className="field" type="date" aria-label="Change applies from" value={effective} onChange={(e) => setEffective(e.target.value)} />
            <input className="field min-w-64" aria-label="Reason for the change" placeholder="Reason, when changing a saved setup" value={reason} onChange={(e) => setReason(e.target.value)} />
            <IconButton showText type="submit" variant="primary" icon="save" label="Save line setup" disabled={save.isPending || !lineId || !from || !to} />
          </div>
        </form>
      )}
    </Section>
  )
}
