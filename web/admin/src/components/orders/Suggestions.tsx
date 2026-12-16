import { useState } from 'react'
import { api } from '../../api'
import { useAuth } from '../../auth/store'
import { useData } from '../floor/shared'
import { HourChart } from '../HourChart'
import { IconButton } from '../IconButton'
import { td, th, useSave } from './shared'

interface Lines {
  rate: number
  orders: number
  lines_needed: number
  lines_with_ramp: number | null
}

interface ProcessRow {
  process_key: string
  name: string
  mmp: number | null
  orders: number
  allocated: number
  needed: number | null
  difference: number | null
  balance: number | null
  capacity: number | null
  efficiency: number | null
  observed_efficiency: number | null
}

interface SetupSuggestion {
  id: number
  line_code: string
  target_per_hour: number | null
  rate: { value: number; orders: number; difference: number | null } | null
  processes: ProcessRow[]
  capacity: number | null
  bottleneck: string | null
  cumulative: { day: number; date: string; expected: number; actual: number | null }[]
}

interface OrderSuggestions {
  garment_type: string
  lines: (Lines & { chosen: number }) | null
  setups: SetupSuggestion[]
}

/** What a value rests on: finished orders, or what the planner typed. */
const basis = (orders: number) => (orders === 0 ? 'typed by the planner' : `from ${orders} finished order${orders === 1 ? '' : 's'}`)
const signed = (n: number) => (n > 0 ? `+${n}` : String(n))
const show = (n: number | null, unit = '') => (n === null ? '-' : `${n}${unit}`)

function LinesText({ lines, chosen }: { lines: Lines; chosen: number | null }) {
  const needed = lines.lines_with_ramp ?? lines.lines_needed

  return (
    <p>
      Suggested lines: <strong>{lines.lines_needed}</strong> at {lines.rate} an hour per line ({basis(lines.orders)})
      {lines.lines_with_ramp !== null && `, ${lines.lines_with_ramp} counting the ramp-up`}.
      {chosen !== null && ` Chosen: ${chosen}, difference ${signed(Math.round((needed - chosen) * 100) / 100)}.`}
    </p>
  )
}

/** Suggestions beside the planner's line setup. Shows nothing until there is data; changes nothing. */
export function OrderSuggestions({ orderId }: { orderId: number }) {
  const view = useData<OrderSuggestions>(['suggestions', orderId], `/v1/orders/${orderId}/suggestions`).data
  if (!view) return null

  return (
    <div className="space-y-3">
      {view.lines && <LinesText lines={view.lines} chosen={view.lines.chosen} />}
      {view.setups.map((s) => (
        <Setup key={s.id} setup={s} />
      ))}
      <PlannerValues garmentType={view.garment_type} />
    </div>
  )
}

function Setup({ setup }: { setup: SetupSuggestion }) {
  const { rate, processes, cumulative } = setup
  if (rate === null && processes.length === 0) return null

  return (
    <div className="space-y-2 rounded-lg border border-line p-3">
      <h3 className="font-semibold">{`Suggestions for ${setup.line_code}`}</h3>
      {rate && (
        <p>
          Normal output {rate.value} an hour ({basis(rate.orders)}).
          {rate.difference !== null && ` Target ${setup.target_per_hour}, difference ${signed(rate.difference)}.`}
        </p>
      )}
      {setup.capacity !== null && <p>{`Line capacity ${setup.capacity} an hour; likely bottleneck: ${setup.bottleneck}.`}</p>}
      {processes.length > 0 && (
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr>
                {['Process', 'Machine-minutes', 'Rests on', 'Machines chosen', 'Needed', 'Difference', 'Needed / chosen', 'Capacity an hour', 'Efficiency', 'Observed'].map((h) => (
                  <th key={h} className={th}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {processes.map((p) => (
                <tr key={p.process_key} className="border-t border-line">
                  <td className={td}>{p.name}</td>
                  <td className={td}>{show(p.mmp)}</td>
                  <td className={td}>{p.mmp === null ? '-' : basis(p.orders)}</td>
                  <td className={td}>{p.allocated}</td>
                  <td className={td}>{show(p.needed)}</td>
                  <td className={td}>{p.difference === null ? '-' : signed(p.difference)}</td>
                  <td className={td}>{show(p.balance)}</td>
                  <td className={td}>{show(p.capacity)}</td>
                  <td className={td}>{show(p.efficiency, '%')}</td>
                  <td className={td}>{show(p.observed_efficiency, '%')}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {cumulative.length > 0 && (
        <HourChart
          caption="Cumulative pieces by day. Bars are what was made; the dark line is what the ramp-up and normal output expect."
          hours={cumulative.map((d) => ({ hour: d.day, output: d.actual ?? 0, target: d.expected }))}
          label={(day) => `Day ${day}`}
        />
      )}
    </div>
  )
}

/** A quotation's normal rate and lines beside what finished orders suggest. */
export function QuotationSuggestion({ quotationId }: { quotationId: number }) {
  const data = useData<(Lines & { chosen_rate: number | null; chosen_lines: number | null }) | null>(['suggestions', 'quotation', quotationId], `/v1/quotations/${quotationId}/suggestions`).data
  if (!data) return null

  return (
    <div>
      <LinesText lines={data} chosen={data.chosen_lines} />
      {data.chosen_rate !== null && <p className="text-ink-muted">{`Normal rate typed here: ${data.chosen_rate}, difference ${signed(Math.round((data.rate - data.chosen_rate) * 100) / 100)}.`}</p>}
    </div>
  )
}

interface Value {
  subject: string
  value: number
  learned: number | null
  typed: number | null
  orders: number
}

interface Values {
  processes: { process_key: string; name: string }[]
  rate: Omit<Value, 'subject'> | null
  mmp: Value[]
  smv: Value[]
  ramp: Value[]
}

const KINDS = [
  { value: 'rate', label: 'Normal output an hour' },
  { value: 'mmp', label: 'Machine-minutes a piece' },
  { value: 'smv', label: 'Standard minutes (optional)' },
  { value: 'ramp', label: 'Ramp-up, percent of target' },
]

/** The planner types over a learned value; an empty value goes back to the learned one. */
function PlannerValues({ garmentType }: { garmentType: string }) {
  const can = useAuth((s) => s.can)
  const data = useData<Values>(['planner-values', garmentType], '/v1/planner-values', { garment_type: garmentType }).data
  const [form, setForm] = useState({ kind: 'rate', subject: '', value: '' })
  const save = useSave(
    () =>
      api.request('PUT', '/v1/planner-values' as never, {
        body: { garment_type: garmentType, kind: form.kind, subject: form.subject, value: form.value === '' ? null : Number(form.value) } as never,
      }),
    'Saved',
    () => setForm((f) => ({ ...f, value: '' })),
  )
  if (!data) return null

  const name = (key: string) => data.processes.find((p) => p.process_key === key)?.name ?? key
  const rows = [
    ...(data.rate ? [{ ...data.rate, label: KINDS[0]!.label }] : []),
    ...data.mmp.map((v) => ({ ...v, label: `Machine-minutes, ${name(v.subject)}` })),
    ...data.smv.map((v) => ({ ...v, label: `Standard minutes, ${name(v.subject)}` })),
    ...data.ramp.map((v) => ({ ...v, label: `Ramp-up day ${v.subject}, percent` })),
  ]
  const perProcess = form.kind === 'mmp' || form.kind === 'smv'

  return (
    <details>
      <summary className="cursor-pointer font-semibold">Planner values for this garment type</summary>
      <div className="mt-2 space-y-2">
        {rows.length === 0 && <p className="text-ink-muted">Nothing learned or typed yet.</p>}
        <ul className="text-sm">
          {rows.map((r) => (
            <li key={r.label}>
              {`${r.label}: ${r.value} (${r.typed === null ? basis(r.orders) : r.learned === null ? 'typed' : `typed; learned ${r.learned} from ${r.orders}`})`}
            </li>
          ))}
        </ul>
        {can('line_plans.update') && (
          <form
            className="flex flex-wrap items-end gap-2"
            noValidate
            onSubmit={(e) => {
              e.preventDefault()
              save.mutate()
            }}
          >
            <select className="field" aria-label="Value to type" value={form.kind} onChange={(e) => setForm({ kind: e.target.value, subject: '', value: '' })}>
              {KINDS.map((k) => (
                <option key={k.value} value={k.value}>
                  {k.label}
                </option>
              ))}
            </select>
            {perProcess && (
              <select className="field" aria-label="Process" value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })}>
                <option value="">Process</option>
                {data.processes.map((p) => (
                  <option key={p.process_key} value={p.process_key}>
                    {p.name}
                  </option>
                ))}
              </select>
            )}
            {form.kind === 'ramp' && <input className="field w-24" inputMode="numeric" aria-label="Day" placeholder="Day" value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })} />}
            <input className="field w-28" inputMode="decimal" aria-label="Value" placeholder="Value" value={form.value} onChange={(e) => setForm({ ...form, value: e.target.value })} />
            <IconButton showText type="submit" variant="secondary" icon="save" label="Save value" disabled={save.isPending || (form.kind !== 'rate' && form.subject === '')} />
          </form>
        )}
      </div>
    </details>
  )
}
