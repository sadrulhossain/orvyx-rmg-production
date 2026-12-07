import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { today } from '../lib/orders'

interface Allocation {
  id: number
  order_id: number
  order_number: string
  style_code: string
  stage: string
  quantity: number
  start_date: string
  end_date: string
  hourly_target: number
  late: boolean
  overlaps: boolean
}

interface Board {
  default_efficiency_percent: number
  lines: { id: number; code: string; name: string; section_name: string; stage_type: string; workers: number; allocations: Allocation[] }[]
  orders: { id: number; number: string; delivery_date: string; quantity: number; stages: { key: string; label: string; type: string }[] }[]
}

export function LineLoadingPage() {
  const can = useAuth((s) => s.can)
  const [from, setFrom] = useState(today)
  const board = useQuery({
    queryKey: ['line-board', from],
    queryFn: async () => ((await api.request('GET', '/v1/line-allocations' as never, { query: { from: from || undefined } as never })) as { data: Board }).data,
  })
  const remove = useSave((id: number) => api.request('DELETE', `/v1/line-allocations/${id}` as never), 'Taken off the line')

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-end justify-between gap-2">
        <h1 className="text-2xl font-semibold">Line loading</h1>
        <div className="w-44">
          <FormField label="Show work from" name="from" type="date" value={from} onChange={(v) => setFrom(String(v))} />
        </div>
      </header>

      {board.isError && (
        <p role="alert" className="text-danger">
          Could not load the board.
        </p>
      )}

      {board.data && can('line_loading.create') && <LoadForm board={board.data} />}

      {board.data?.lines.length === 0 && <p className="text-ink-muted">No active lines. Add sections and lines under Floor setup.</p>}

      {board.data?.lines.map((line) => (
        <Section key={line.id} title={`${line.code} - ${line.name}`} actions={<span className="text-ink-muted">{`${line.section_name}, ${line.workers} workers`}</span>}>
          {line.allocations.length === 0 ? (
            <p className="text-ink-muted">Free.</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead>
                  <tr>
                    {['Order', 'Stage', 'Pieces', 'Target per hour', 'From', 'To', '', ''].map((h, i) => (
                      <th key={i} className={th}>
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {line.allocations.map((a) => (
                    <tr key={a.id} className="border-t border-line">
                      <td className={td}>
                        {can('orders.view') ? (
                          <Link to={`/orders/${a.order_id}`} className="underline">
                            {a.order_number}
                          </Link>
                        ) : (
                          a.order_number
                        )}{' '}
                        <span className="text-ink-muted">{a.style_code}</span>
                      </td>
                      <td className={td}>{a.stage}</td>
                      <td className={td}>{a.quantity}</td>
                      <td className={`${td} font-semibold`}>{a.hourly_target}</td>
                      <td className={td}>{a.start_date}</td>
                      <td className={td}>{a.end_date}</td>
                      <td className={`${td} text-danger`}>{[a.late && 'Ends after delivery', a.overlaps && 'Shares days'].filter(Boolean).join(', ')}</td>
                      <td className={`${td} text-right`}>{can('line_loading.delete') && <IconButton variant="row-danger" icon="trash" label={`Take ${a.order_number} off ${line.code}`} disabled={remove.isPending} onClick={() => remove.mutate(a.id)} />}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Section>
      ))}
    </section>
  )
}

function LoadForm({ board }: { board: Board }) {
  const empty = { order_id: '', stage_key: '', line_id: '', quantity: '', start_date: today(), efficiency_percent: String(board.default_efficiency_percent), hourly_target: '' }
  const [values, setValues] = useState(empty)
  const set = (name: keyof typeof empty, value: unknown) => setValues((v) => ({ ...v, [name]: String(value) }))

  const order = board.orders.find((o) => String(o.id) === values.order_id)
  const stage = order?.stages.find((s) => s.key === values.stage_key)
  const lines = board.lines.filter((l) => !stage || l.stage_type === stage.type)

  const save = useSave(
    () => api.request('POST', '/v1/line-allocations' as never, { body: Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v || null])) as never }),
    'Loaded on the line',
    () => setValues((v) => ({ ...v, line_id: '', quantity: '', hourly_target: '' })),
  )

  return (
    <Section title="Load an order">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-4">
          <FormField
            label="Order"
            name="order_id"
            type="select"
            value={values.order_id}
            options={board.orders.map((o) => ({ value: o.id, label: `${o.number} (${o.quantity} pcs, due ${o.delivery_date})` }))}
            onChange={(v) => setValues((x) => ({ ...x, order_id: String(v), stage_key: '', line_id: '', quantity: String(board.orders.find((o) => String(o.id) === v)?.quantity ?? '') }))}
          />
          <FormField label="Stage" name="stage_key" type="select" value={values.stage_key} options={order?.stages.map((s) => ({ value: s.key, label: s.label }))} onChange={(v) => setValues((x) => ({ ...x, stage_key: String(v), line_id: '' }))} />
          <FormField label="Line" name="line_id" type="select" value={values.line_id} options={lines.map((l) => ({ value: l.id, label: `${l.code} - ${l.name}` }))} onChange={(v) => set('line_id', v)} />
          <FormField label="Pieces" name="quantity" value={values.quantity} onChange={(v) => set('quantity', String(v).replace(/\D/g, ''))} />
          <FormField label="Start date" name="start_date" type="date" value={values.start_date} onChange={(v) => set('start_date', v)} />
          <FormField label="Efficiency %" name="efficiency_percent" value={values.efficiency_percent} onChange={(v) => set('efficiency_percent', v)} />
          <FormField label="Target per hour" name="hourly_target" value={values.hourly_target} hint="Blank: worked out from the style's standard minutes." onChange={(v) => set('hourly_target', String(v).replace(/\D/g, ''))} />
        </div>
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="plus" label="Load" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}
