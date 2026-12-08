import { useRef, useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { body, ContextFields, digits, emptyContext, focusField, hourLabel, useData, useFloorOptions, type Context, type FloorOptions } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'

interface Day {
  targets: { order_number: string; stage: string; hourly_target: number }[]
  hours: { hour: number; order_number: string; stage: string; in: number; out: number; rejected: number; reworked: number }[]
  entries: { id: number; hour: number; order_number: string; stage: string; bundle: number | null; operator: string | null; in: number; out: number }[]
}

interface ProgressRow {
  key: string
  label: string
  outsourced: boolean
  in: number
  out: number
  rejected: number
  reworked: number
  in_rework: number
  wip: number
  waiting: number | null
}

export function FloorPage() {
  const can = useAuth((s) => s.can)
  const options = useFloorOptions()
  const [values, setValues] = useState(() => ({ ...emptyContext(), quantity_in: '', quantity_out: '' }))

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Floor tracking</h1>
      {options.isError && (
        <p role="alert" className="text-danger">
          Could not load the floor.
        </p>
      )}
      {options.data?.lines.length === 0 && <p className="text-ink-muted">You are not assigned to a line. Ask the planner to add you under Line staff.</p>}
      {options.data && <CountForm options={options.data} values={values} setValues={setValues} canRecord={can('floor_tracking.create')} />}
      {values.line_id && <LineDay lineId={values.line_id} date={values.work_date} />}
      <Progress />
    </section>
  )
}

type Values = Context & { quantity_in: string; quantity_out: string }

function CountForm({ options, values, setValues, canRecord }: { options: FloorOptions; values: Values; setValues: (update: (v: Values) => Values) => void; canRecord: boolean }) {
  const form = useRef<HTMLFormElement>(null)
  const change = (next: Partial<Values>) => setValues((v) => ({ ...v, ...next }))
  const save = useSave(
    () => api.request('POST', '/v1/floor/counts' as never, { body: body(values) }),
    'Count recorded',
    () => {
      change({ quantity_in: '', quantity_out: '', bundle_code: '' })
      focusField(form.current, 'bundle_code')
    },
  )

  return (
    <Section title={canRecord ? 'Record a count' : 'Choose a line'}>
      <form
        ref={form}
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          if (canRecord) save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-4">
          <ContextFields options={options} values={values} onChange={change} stages={(s) => s.type !== 'cutting' && s.type !== 'packing' && !s.outsourced} />
          <FormField label="Pieces received" name="quantity_in" value={values.quantity_in} onChange={(v) => change({ quantity_in: digits(v) })} />
          <FormField label="Good pieces passed" name="quantity_out" value={values.quantity_out} onChange={(v) => change({ quantity_out: digits(v) })} />
        </div>
        {canRecord && (
          <div className="flex justify-end">
            <IconButton showText type="submit" variant="primary" icon="plus" label="Record" disabled={save.isPending} />
          </div>
        )}
      </form>
    </Section>
  )
}

function LineDay({ lineId, date }: { lineId: string; date: string }) {
  const can = useAuth((s) => s.can)
  const day = useData<Day>(['floor-hours'], '/v1/floor/hours', { line_id: lineId, date }, date !== '')
  const remove = useSave((id: number) => api.request('DELETE', `/v1/floor/counts/${id}` as never), 'Count removed')
  const target = (order: string, stage: string) => day.data?.targets.find((t) => t.order_number === order && t.stage === stage)?.hourly_target

  if (!day.data) return null

  return (
    <>
      <Section title="Output by the hour" actions={<span className="text-ink-muted">{day.data.targets.map((t) => `${t.order_number} ${t.stage}: ${t.hourly_target} an hour`).join('; ') || 'No target for this day'}</span>}>
        {day.data.hours.length === 0 ? (
          <p className="text-ink-muted">Nothing recorded.</p>
        ) : (
          <Table head={['Hour', 'Order', 'Stage', 'Received', 'Passed', 'Target', 'Rejected', 'Rework']}>
            {day.data.hours.map((h) => {
              const goal = target(h.order_number, h.stage)

              return (
                <tr key={`${h.hour}-${h.order_number}-${h.stage}`} className="border-t border-line">
                  <td className={td}>{hourLabel(h.hour)}</td>
                  <td className={td}>{h.order_number}</td>
                  <td className={td}>{h.stage}</td>
                  <td className={td}>{h.in}</td>
                  <td className={`${td} font-semibold ${goal !== undefined && h.out < goal ? 'text-danger' : ''}`}>{h.out}</td>
                  <td className={td}>{goal ?? '-'}</td>
                  <td className={td}>{h.rejected}</td>
                  <td className={td}>{h.reworked}</td>
                </tr>
              )
            })}
          </Table>
        )}
      </Section>

      {day.data.entries.length > 0 && (
        <Section title="Entries">
          <Table head={['Hour', 'Order', 'Stage', 'Bundle', 'Operator', 'Received', 'Passed', '']}>
            {day.data.entries.map((e) => (
              <tr key={e.id} className="border-t border-line">
                <td className={td}>{hourLabel(e.hour)}</td>
                <td className={td}>{e.order_number}</td>
                <td className={td}>{e.stage}</td>
                <td className={td}>{e.bundle ?? '-'}</td>
                <td className={td}>{e.operator ?? '-'}</td>
                <td className={td}>{e.in}</td>
                <td className={td}>{e.out}</td>
                <td className={`${td} text-right`}>{can('floor_tracking.delete') && <IconButton variant="row-danger" icon="trash" label={`Remove entry ${e.id}`} disabled={remove.isPending} onClick={() => remove.mutate(e.id)} />}</td>
              </tr>
            ))}
          </Table>
        </Section>
      )}
    </>
  )
}

function Progress() {
  const [orderId, setOrderId] = useState('')
  const orders = useData<{ id: number; number: string; style_code: string; delivery_date: string; ordered: number }[]>(['floor-orders'], '/v1/floor/orders')
  const rows = useData<ProgressRow[]>(['progress', orderId], `/v1/orders/${orderId}/progress`, undefined, orderId !== '')

  return (
    <Section title="Work in progress">
      <div className="max-w-sm">
        <FormField label="Order in production" name="progress_order" type="select" value={orderId} options={orders.data?.map((o) => ({ value: o.id, label: `${o.number} (${o.ordered} pcs, due ${o.delivery_date})` }))} onChange={(v) => setOrderId(String(v))} />
      </div>
      {orderId && rows.data && (
        <Table head={['Stage', 'Waiting', 'Received', 'Passed', 'In progress', 'In rework', 'Rejected', 'Sent back in all']}>
          {rows.data.map((r) => (
            <tr key={r.key} className="border-t border-line">
              <td className={td}>
                {r.label}
                {r.outsourced && <span className="text-ink-muted"> (outside)</span>}
              </td>
              <td className={td}>{r.waiting ?? '-'}</td>
              <td className={td}>{r.in}</td>
              <td className={td}>{r.out}</td>
              <td className={`${td} font-semibold`}>{r.wip}</td>
              <td className={td}>{r.in_rework}</td>
              <td className={td}>{r.rejected}</td>
              <td className={td}>{r.reworked}</td>
            </tr>
          ))}
        </Table>
      )}
    </Section>
  )
}

function Table({ head, children }: { head: string[]; children: React.ReactNode }) {
  return (
    <div className="overflow-x-auto">
      <table className="w-full">
        <thead>
          <tr>
            {head.map((h, i) => (
              <th key={i} className={th}>
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>{children}</tbody>
      </table>
    </div>
  )
}
