import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../../api'
import { useAuth } from '../../auth/store'
import { today, trimDecimal, type Order } from '../../lib/orders'
import { ConfirmDialog } from '../ConfirmDialog'
import { FormField } from '../FormField'
import { IconButton } from '../IconButton'
import { Section, td, th, useSave } from './shared'

interface PlanDates {
  batch_size: number
  material_need_by: string
  cutting_start: string
  sewing_start: string | null
  finishing_start: string | null
}

interface PlanView {
  plan: PlanDates | null
  default_batch_size: number
  batches: number
  materials: { material_id: number; code: string; name: string; unit_code: string; required_quantity: string; raw_quantity: string | null; rounding_loss: string; purchase_quantity: string | null; purchase_unit_code: string | null; received_quantity: string; shortage_quantity: string }[]
  receipts: { id: number; material_code: string; quantity: string; received_on: string; note: string | null }[]
}

const DATES = [
  ['material_need_by', 'Material needed by'],
  ['cutting_start', 'Cutting starts'],
  ['sewing_start', 'Sewing starts'],
  ['finishing_start', 'Finishing starts'],
] as const

/** Order plan, material readiness and batches. */
export function Plan({ order }: { order: Order }) {
  const view = useQuery({
    queryKey: ['plan', order.id],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${order.id}/plan` as never)) as { data: PlanView }).data,
  }).data

  if (!view) return null

  return (
    <>
      <PlanForm key={JSON.stringify(view.plan)} order={order} view={view} />
      <Materials order={order} view={view} />
      {view.batches > 0 && <Batches orderId={order.id} />}
    </>
  )
}

function PlanForm({ order, view }: { order: Order; view: PlanView }) {
  const can = useAuth((s) => s.can)
  const [values, setValues] = useState<Record<string, string>>(() => ({
    batch_size: String(view.plan?.batch_size ?? view.default_batch_size),
    ...Object.fromEntries(DATES.map(([name]) => [name, view.plan?.[name] ?? ''])),
  }))
  const [removing, setRemoving] = useState(false)
  const set = (name: string, value: unknown) => setValues((v) => ({ ...v, [name]: String(value) }))

  const save = useSave(
    () => api.request('PUT', `/v1/orders/${order.id}/plan` as never, { body: Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v || null])) as never }),
    'Order planned',
  )
  const remove = useSave(() => api.request('DELETE', `/v1/orders/${order.id}/plan` as never), 'Plan removed', () => setRemoving(false))

  const editable = ['confirmed', 'planned'].includes(order.status) && can(view.plan ? 'order_plans.update' : 'order_plans.create')

  return (
    <Section title="Order plan" actions={order.status === 'planned' && can('order_plans.delete') && <IconButton showText variant="secondary" icon="trash" label="Remove plan" onClick={() => setRemoving(true)} />}>
      {order.status === 'draft' && <p className="text-ink-muted">Confirm the order to plan it.</p>}

      {editable ? (
        <form
          className="space-y-3"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            save.mutate()
          }}
        >
          <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <FormField label="Batch size" name="batch_size" value={values.batch_size} onChange={(v) => set('batch_size', String(v).replace(/\D/g, ''))} />
            {DATES.map(([name, label]) => (
              <FormField key={name} label={label} name={name} type="date" value={values[name]} onChange={(v) => set(name, v)} />
            ))}
          </div>
          <div className="flex justify-end">
            <IconButton showText type="submit" variant="primary" icon="save" label={view.plan ? 'Update plan' : 'Plan order'} disabled={save.isPending} />
          </div>
        </form>
      ) : (
        view.plan && (
          <dl className="flex flex-wrap gap-x-8 gap-y-2">
            {[['Batch size', view.plan.batch_size], ...DATES.map(([name, label]) => [label, view.plan![name] ?? '-'])].map(([label, value]) => (
              <div key={label}>
                <dt className="text-sm text-ink-muted">{label}</dt>
                <dd>{value}</dd>
              </div>
            ))}
          </dl>
        )
      )}

      <ConfirmDialog
        open={removing}
        title="Remove plan"
        message="The requirements and batches are removed and the order goes back to confirmed. Material received is kept."
        confirmLabel="Remove plan"
        danger
        busy={remove.isPending}
        onConfirm={() => remove.mutate()}
        onCancel={() => setRemoving(false)}
      />
    </Section>
  )
}

function Materials({ order, view }: { order: Order; view: PlanView }) {
  const can = useAuth((s) => s.can)
  const empty = { material_id: '', quantity: '', received_on: today(), note: '' }
  const [entry, setEntry] = useState(empty)
  const set = (name: keyof typeof empty, value: unknown) => setEntry((v) => ({ ...v, [name]: String(value) }))

  // The form keeps the date, so a delivery of several materials is typed one after another.
  const receive = useSave(
    () => api.request('POST', `/v1/orders/${order.id}/receipts` as never, { body: { ...entry, note: entry.note || null } as never }),
    'Material received',
    () => setEntry((v) => ({ ...empty, received_on: v.received_on })),
  )
  const remove = useSave((id: number) => api.request('DELETE', `/v1/receipts/${id}` as never), 'Receipt deleted')

  const materials = [...new Map(order.bom_lines.map((l) => [l.material_id, `${l.material_code} - ${l.material_name} (${l.unit_code})`]))]
  const open = !['draft', 'delivered', 'closed', 'cancelled'].includes(order.status)

  return (
    <Section title="Material readiness">
      {view.materials.length > 0 && (
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr>
                <th className={th}>Material</th>
                <th className={`${th} text-right`}>Required</th>
                <th className={`${th} text-right`}>Received</th>
                <th className={`${th} text-right`}>Short</th>
              </tr>
            </thead>
            <tbody>
              {view.materials.map((m) => (
                <tr key={m.material_id} className="border-t border-line">
                  <td className={td}>
                    {m.code} - {m.name}
                  </td>
                  <td className={`${td} text-right`}>
                    {trimDecimal(m.required_quantity)} {m.unit_code}
                    {m.purchase_quantity && (
                      <span className="block text-sm text-ink-muted">
                        {trimDecimal(m.purchase_quantity)} {m.purchase_unit_code}
                      </span>
                    )}
                    {Number(m.rounding_loss) > 0 && <span className="block text-sm text-ink-muted">{trimDecimal(m.rounding_loss)} lost to rounding</span>}
                  </td>
                  <td className={`${td} text-right`}>{trimDecimal(m.received_quantity)}</td>
                  <td className={`${td} text-right ${Number(m.shortage_quantity) > 0 ? 'font-semibold text-danger' : 'text-ink-muted'}`}>{Number(m.shortage_quantity) > 0 ? trimDecimal(m.shortage_quantity) : 'Ready'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {open && can('material_readiness.create') && (
        <form
          className="grid items-end gap-3 sm:grid-cols-[2fr_1fr_1fr_2fr_auto]"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            receive.mutate()
          }}
        >
          <FormField label="Material" name="material_id" type="select" value={entry.material_id} options={materials.map(([value, label]) => ({ value, label }))} onChange={(v) => set('material_id', v)} />
          <FormField label="Quantity received" name="quantity" value={entry.quantity} onChange={(v) => set('quantity', v)} />
          <FormField label="Date" name="received_on" type="date" value={entry.received_on} onChange={(v) => set('received_on', v)} />
          <FormField label="Note" name="note" value={entry.note} onChange={(v) => set('note', v)} />
          <IconButton showText type="submit" variant="primary" icon="plus" label="Record" disabled={receive.isPending} />
        </form>
      )}

      {view.receipts.length > 0 && (
        <ul className="divide-y divide-line">
          {view.receipts.map((r) => (
            <li key={r.id} className="flex items-center justify-between gap-2 py-1">
              <span>
                {r.received_on}: {r.material_code}, {trimDecimal(r.quantity)} <span className="text-ink-muted">{r.note}</span>
              </span>
              {can('material_readiness.delete') && !['closed', 'cancelled'].includes(order.status) && <IconButton variant="row-danger" icon="trash" label="Delete receipt" disabled={remove.isPending} onClick={() => remove.mutate(r.id)} />}
            </li>
          ))}
        </ul>
      )}
    </Section>
  )
}

interface BatchPage {
  data: { number: number; colour: string; size: string | null; quantity: number }[]
  meta: { current_page: number; last_page: number; total: number }
}

function Batches({ orderId }: { orderId: number }) {
  const [page, setPage] = useState(1)
  const list = useQuery({
    queryKey: ['batches', orderId, page],
    placeholderData: keepPreviousData,
    queryFn: async () => (await api.request('GET', `/v1/orders/${orderId}/batches` as never, { query: { page } as never })) as BatchPage,
  }).data

  if (!list) return null

  return (
    <Section title={`Batches (${list.meta.total})`}>
      <table className="w-full">
        <thead>
          <tr>
            {['Batch', 'Colour', 'Size', 'Pieces'].map((h) => (
              <th key={h} className={th}>
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {list.data.map((b) => (
            <tr key={b.number} className="border-t border-line">
              <td className={td}>{b.number}</td>
              <td className={td}>{b.colour}</td>
              <td className={td}>{b.size ?? 'By ratio'}</td>
              <td className={td}>{b.quantity}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {list.meta.last_page > 1 && (
        <nav className="flex items-center justify-end gap-3" aria-label="Batch pages">
          <IconButton variant="secondary" icon="chevron-left" label="Previous" disabled={page <= 1} onClick={() => setPage(page - 1)} />
          <span className="text-ink-muted">
            {list.meta.current_page} / {list.meta.last_page}
          </span>
          <IconButton variant="secondary" icon="chevron-right" label="Next" disabled={page >= list.meta.last_page} onClick={() => setPage(page + 1)} />
        </nav>
      )}
    </Section>
  )
}
