import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Modal } from '../components/ConfirmDialog'
import { body, digits, useData } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { today } from '../lib/orders'

interface Station {
  key: string
  label: string
  check: boolean
  on_line: boolean
  user_id: number | null
  user_name: string | null
}

interface Overview {
  stations: Station[]
  orders: { id: number; number: string; stations: string[] }[]
  lines: { id: number; code: string; name: string }[]
  users: { id: number; name: string }[]
}

interface Defect {
  id: number
  process: string
  quantity: number
  reworked: number
  recovered: number
  scrapped: number
  open: number
  parts: string[]
}

interface StationData {
  processes: { key: string; label: string }[]
  days: { work_date: string; in: number; out: number }[]
  checks: { id: number; work_date: string; line_code: string | null; checked: number; good: number; defective: number; defects: Defect[] }[]
}

export function StationsPage() {
  const can = useAuth((s) => s.can)
  const overview = useData<Overview>(['stations'], '/v1/stations')
  const [station, setStation] = useState('')
  const [order, setOrder] = useState('')

  if (overview.isError) return <p role="alert" className="text-danger">Could not load the stations.</p>
  const view = overview.data
  if (!view) return <p className="text-ink-muted">Loading...</p>

  const chosen = view.stations.find((s) => s.key === station)
  const orders = view.orders.filter((o) => o.stations.includes(station))

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Finishing stations</h1>
      <div className="grid gap-3 sm:grid-cols-3">
        <FormField label="Station" name="station" type="select" value={station} options={view.stations.map((s) => ({ value: s.key, label: s.label }))} onChange={(v) => { setStation(String(v)); setOrder('') }} />
        <FormField label="Order" name="order" type="select" value={order} options={orders.map((o) => ({ value: o.id, label: o.number }))} onChange={(v) => setOrder(String(v))} />
        {chosen && can('stations.assign') ? <Assign key={`${chosen.key}${chosen.user_id}`} station={chosen} users={view.users} /> : chosen?.user_name && <p className="self-end pb-2 text-ink-muted">Recorded by {chosen.user_name}</p>}
      </div>
      {chosen && order && <StationRecord key={`${station}:${order}`} station={chosen} orderId={Number(order)} lines={view.lines} />}
    </section>
  )
}

function Assign({ station, users }: { station: Station; users: Overview['users'] }) {
  const save = useSave((userId: string) => api.request('PUT', `/v1/stations/${station.key}/user` as never, { body: { user_id: userId ? Number(userId) : null } as never }), 'Saved')

  return <FormField label="Recorded by (one user)" name="user_id" type="select" value={String(station.user_id ?? '')} options={users.map((u) => ({ value: u.id, label: u.name }))} onChange={(v) => save.mutate(String(v))} />
}

function StationRecord({ station, orderId, lines }: { station: Station; orderId: number; lines: Overview['lines'] }) {
  const can = useAuth((s) => s.can)
  const record = useData<StationData>(['station', station.key, orderId], `/v1/stations/${station.key}/orders/${orderId}`)
  const [resolving, setResolving] = useState<Defect | null>(null)
  const remove = useSave((id: number) => api.request('DELETE', `/v1/qc-checks/${id}` as never), 'Check removed')

  if (record.isError) return <p role="alert" className="text-danger">Could not load the record.</p>
  const data = record.data
  if (!data) return <p className="text-ink-muted">Loading...</p>

  if (!station.check) {
    return (
      <>
        {can('stations.record') && <CountForm station={station} orderId={orderId} />}
        <Section title="By day">
          <table>
            <thead>
              <tr>
                {['Date', 'In', 'Out'].map((h) => (
                  <th key={h} className={th}>{h}</th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.days.map((d) => (
                <tr key={d.work_date} className="border-t border-line">
                  <td className={td}>{d.work_date}</td>
                  <td className={td}>{d.in}</td>
                  <td className={td}>{d.out}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Section>
      </>
    )
  }

  return (
    <>
      {can('stations.record') && <CheckForm station={station} orderId={orderId} lines={lines} processes={data.processes} />}
      <Section title="Checks">
        {data.checks.length === 0 && <p className="text-ink-muted">No checks yet.</p>}
        <ul className="divide-y divide-line">
          {data.checks.map((c) => (
            <li key={c.id} className="space-y-1 py-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="font-semibold">
                  {c.work_date}
                  {c.line_code && `, line ${c.line_code}`}: {c.checked} checked, {c.good} good, {c.defective} defective
                </p>
                {can('stations.record') && <IconButton variant="row-danger" icon="trash" label={`Remove check of ${c.work_date}`} disabled={remove.isPending} onClick={() => remove.mutate(c.id)} />}
              </div>
              {c.defects.map((d) => (
                <div key={d.id} className="flex flex-wrap items-center gap-2 pl-4">
                  <p>
                    {d.quantity} from {d.process}: {d.reworked} reworked, {d.recovered} recovered, {d.scrapped} scrapped, {d.open} open
                    {d.parts.length > 0 && `. Faulty parts: ${d.parts.join(', ')}`}
                  </p>
                  {can('stations.record') && d.open > 0 && <IconButton showText variant="secondary" icon="check" label="Outcome" onClick={() => setResolving(d)} />}
                </div>
              ))}
            </li>
          ))}
        </ul>
      </Section>
      <Modal open={resolving !== null} title={resolving ? `Defective pieces from ${resolving.process}` : ''} onClose={() => setResolving(null)}>
        {resolving && <OutcomeForm defect={resolving} processes={data.processes} onDone={() => setResolving(null)} />}
      </Modal>
    </>
  )
}

function CountForm({ station, orderId }: { station: Station; orderId: number }) {
  const [values, setValues] = useState({ work_date: today(), in: '', out: '' })
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const save = useSave(
    () => api.request('PUT', `/v1/stations/${station.key}/counts` as never, { body: { order_id: orderId, work_date: values.work_date, in: Number(values.in || 0), out: Number(values.out || 0) } as never }),
    'Saved',
  )

  return (
    <Section title="Pieces in and out">
      <form
        className="flex flex-wrap items-end gap-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <FormField label="Date" name="work_date" type="date" required value={values.work_date} onChange={(v) => change({ work_date: String(v) })} />
        <FormField label="Pieces in" name="in" value={values.in} onChange={(v) => change({ in: digits(v) })} />
        <FormField label="Pieces out" name="out" value={values.out} onChange={(v) => change({ out: digits(v) })} />
        <IconButton showText type="submit" variant="primary" icon="save" label="Save the day" disabled={save.isPending} />
      </form>
      <p className="text-sm text-ink-muted">Saving a day again replaces its figures.</p>
    </Section>
  )
}

function CheckForm({ station, orderId, lines, processes }: { station: Station; orderId: number; lines: Overview['lines']; processes: StationData['processes'] }) {
  const [values, setValues] = useState({ line_id: lines.length === 1 ? String(lines[0]!.id) : '', work_date: today(), checked: '' })
  const [defects, setDefects] = useState<{ [process: string]: string }>({})
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const defective = Object.values(defects).reduce((sum, v) => sum + Number(v || 0), 0)
  const save = useSave(
    () =>
      api.request('POST', `/v1/stations/${station.key}/checks` as never, {
        body: {
          ...(body(values) as object),
          order_id: orderId,
          line_id: station.on_line && values.line_id ? Number(values.line_id) : null,
          defects: Object.entries(defects).filter(([, v]) => Number(v) > 0).map(([process, v]) => ({ process, quantity: Number(v) })),
        } as never,
      }),
    'Check recorded',
    () => {
      change({ checked: '' })
      setDefects({})
    },
  )

  return (
    <Section title="Record a check">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-3">
          {station.on_line && <FormField label="Sewing line" name="line_id" type="select" required value={values.line_id} options={lines.map((l) => ({ value: l.id, label: `${l.code} - ${l.name}` }))} onChange={(v) => change({ line_id: String(v) })} />}
          <FormField label="Date" name="work_date" type="date" required value={values.work_date} onChange={(v) => change({ work_date: String(v) })} />
          <FormField label="Pieces checked" name="checked" required value={values.checked} onChange={(v) => change({ checked: digits(v) })} />
        </div>
        <fieldset className="flex flex-wrap gap-3">
          <legend className="mb-1 text-sm text-ink-muted">Defective pieces by the process at fault</legend>
          {processes.map((p) => (
            <label key={p.key} className="block">
              <span className="block text-sm">{p.label}</span>
              <input className="field w-24" inputMode="numeric" aria-label={`Defective from ${p.label}`} value={defects[p.key] ?? ''} onChange={(e) => setDefects((d) => ({ ...d, [p.key]: digits(e.target.value) }))} />
            </label>
          ))}
        </fieldset>
        <p>
          Good: {Math.max(Number(values.checked || 0) - defective, 0)}, defective: {defective}
        </p>
        <IconButton showText type="submit" variant="primary" icon="plus" label="Record check" disabled={save.isPending} />
      </form>
    </Section>
  )
}

function OutcomeForm({ defect, processes, onDone }: { defect: Defect; processes: StationData['processes']; onDone: () => void }) {
  const empty = { part: '', process: '', quantity: '' }
  const [values, setValues] = useState({ work_date: today(), reworked: '', recovered: '', scrapped: '' })
  const [parts, setParts] = useState([empty])
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const setPart = (i: number, next: Partial<typeof empty>) => setParts((all) => all.map((p, n) => (n === i ? { ...p, ...next } : p)))
  const save = useSave(
    () =>
      api.request('POST', `/v1/qc-defects/${defect.id}/outcomes` as never, {
        body: { ...(body(values) as object), parts: parts.filter((p) => p.part !== '').map((p) => ({ part: p.part, process: p.process, quantity: Number(p.quantity || 0) })) } as never,
      }),
    'Saved',
    onDone,
  )

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <p className="text-ink-muted">{defect.open} pieces are open.</p>
      <FormField label="Date" name="work_date" type="date" required value={values.work_date} onChange={(v) => change({ work_date: String(v) })} />
      <div className="grid grid-cols-3 gap-3">
        <FormField label="Reworked" name="reworked" value={values.reworked} onChange={(v) => change({ reworked: digits(v) })} />
        <FormField label="Recovered" name="recovered" value={values.recovered} onChange={(v) => change({ recovered: digits(v) })} />
        <FormField label="Scrapped" name="scrapped" value={values.scrapped} onChange={(v) => change({ scrapped: digits(v) })} />
      </div>
      <fieldset className="space-y-2">
        <legend className="text-sm text-ink-muted">Faulty parts left over</legend>
        {parts.map((p, i) => (
          <div key={i} className="grid grid-cols-[2fr_2fr_1fr] gap-2">
            <input className="field" aria-label={`Part ${i + 1}`} placeholder="Part" value={p.part} onChange={(e) => setPart(i, { part: e.target.value })} />
            <select className="field" aria-label={`Process of part ${i + 1}`} value={p.process} onChange={(e) => setPart(i, { process: e.target.value })}>
              <option value="">Process</option>
              {processes.map((x) => (
                <option key={x.key} value={x.key}>{x.label}</option>
              ))}
            </select>
            <input className="field" aria-label={`Quantity of part ${i + 1}`} placeholder="Quantity" inputMode="numeric" value={p.quantity} onChange={(e) => setPart(i, { quantity: digits(e.target.value) })} />
          </div>
        ))}
        <IconButton showText variant="secondary" icon="plus" label="Add part" onClick={() => setParts((all) => [...all, empty])} />
      </fieldset>
      <div className="flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onDone} />
        <IconButton showText type="submit" variant="primary" icon="save" label="Save" disabled={save.isPending} />
      </div>
    </form>
  )
}
