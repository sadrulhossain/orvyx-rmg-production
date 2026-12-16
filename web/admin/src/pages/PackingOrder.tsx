import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { ConfirmDialog, Modal } from '../components/ConfirmDialog'
import { body, digits, HOURS, useData } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { fromMatrix, today, total, type PackingRule } from '../lib/orders'
import { ruleContents } from '../lib/packing'

interface Delivery {
  id: number
  delivery_date: string
  destination: string
  returns: { id: number; return_date: string; quantity: number; reason: string }[]
}

interface View {
  order: { id: number; number: string; status: string; style_code: string }
  rule: (PackingRule & { method_label: string }) | null
  colours: { id: number; name: string }[]
  sizes: { id: number; code: string }[]
  counts: { colour_id: number; size_id: number; ordered: number; packed: number }[]
  packing_lines: { id: number; code: string; name: string }[]
  cartons: { id: number; number: number; pieces: number; follows_rule: boolean; contents: string; weight_kg: string | null; dimensions: string | null; packing_list_id: number | null }[]
  lists: { id: number; number: number; cartons: number; pieces: number; delivery: Delivery | null }[]
}

type Action = { title: string; message: string; label: string; method: 'POST' | 'DELETE'; path: string; danger?: boolean }

export function PackingOrderPage() {
  const { id } = useParams()
  const can = useAuth((s) => s.can)
  const query = useData<View>(['cartons', id], `/v1/orders/${id}/cartons`)
  const [action, setAction] = useState<Action | null>(null)
  const [dispatching, setDispatching] = useState<number | null>(null)
  const [returning, setReturning] = useState<number | null>(null)
  const run = useSave((a: Action) => api.request(a.method, a.path as never), 'Done', () => setAction(null))

  if (query.isError)
    return (
      <p role="alert" className="text-danger">
        Could not load the packing record.
      </p>
    )
  const view = query.data
  if (!view) return <p className="text-ink-muted">Loading...</p>

  const { order } = view
  const packing = order.status === 'in_production'
  const unlisted = view.cartons.filter((c) => c.packing_list_id === null)

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-end justify-between gap-2">
        <div>
          <Link to="/packing" className="text-sm text-ink-muted hover:text-ink">
            Packing and delivery
          </Link>
          <h1 className="text-2xl font-semibold">{order.number}</h1>
          <p className="text-ink-muted">
            Style {order.style_code}.{' '}
            {view.rule ? `${view.rule.method_label}, ${view.rule.pieces_per_carton} pieces per carton. ${view.rule.instructions ?? ''}` : 'No packing rule.'}
          </p>
        </div>
        {can('cartons.update') && packing && view.cartons.length > 0 && (
          <IconButton showText variant="primary" icon="check" label="Mark packed" onClick={() => setAction({ title: 'Mark packed', message: 'No more cartons can be added unless packing is reopened.', label: 'Mark packed', method: 'POST', path: `/v1/orders/${order.id}/packed` })} />
        )}
        {can('cartons.update') && order.status === 'packed' && (
          <IconButton showText variant="secondary" icon="pencil" label="Reopen packing" onClick={() => setAction({ title: 'Reopen packing', message: 'The order goes back into production.', label: 'Reopen', method: 'DELETE', path: `/v1/orders/${order.id}/packed` })} />
        )}
      </header>

      <Section title="Packed against ordered">
        <div className="overflow-x-auto">
          <table>
            <thead>
              <tr>
                <th className={th}>Colour</th>
                {view.sizes.map((s) => (
                  <th key={s.id} className={`${th} text-center`}>
                    {s.code}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {view.colours.map((c) => (
                <tr key={c.id} className="border-t border-line">
                  <th scope="row" className={`${td} text-left font-normal`}>
                    {c.name}
                  </th>
                  {view.sizes.map((s) => {
                    const count = view.counts.find((x) => x.colour_id === c.id && x.size_id === s.id)

                    return (
                      <td key={s.id} className={`${td} text-center ${count && count.packed >= count.ordered ? 'font-semibold' : ''}`}>
                        {count ? `${count.packed} / ${count.ordered}` : '-'}
                      </td>
                    )
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      {packing && can('cartons.create') && <PackForm view={view} />}

      <Section title="Packing lists and deliveries">
        {can('cartons.update') && unlisted.length > 0 && <ListForm orderId={order.id} unlisted={unlisted.map((c) => c.number)} />}
        {view.lists.length === 0 && <p className="text-ink-muted">No packing lists yet.</p>}
        <ul className="divide-y divide-line">
          {view.lists.map((list) => (
            <li key={list.id} className="space-y-1 py-2">
              <div className="flex flex-wrap items-center justify-between gap-2">
                <p>
                  <span className="font-semibold">{`List ${list.number}`}</span>
                  <span className="text-ink-muted">{`: ${list.cartons} cartons, ${list.pieces} pieces. ${list.delivery ? `Left on ${list.delivery.delivery_date} to ${list.delivery.destination}.` : 'Still in the factory.'}`}</span>
                </p>
                <div className="flex flex-wrap items-center gap-2">
                  <Link to={`/packing-lists/${list.id}/print`} className="btn btn-secondary">
                    Packing list
                  </Link>
                  {list.delivery && (
                    <Link to={`/packing-lists/${list.id}/delivery-note`} className="btn btn-secondary">
                      Delivery note
                    </Link>
                  )}
                  {!list.delivery && can('deliveries.create') && <IconButton showText variant="primary" icon="check" label="Dispatch" onClick={() => setDispatching(list.id)} />}
                  {list.delivery && can('deliveries.update') && <IconButton showText variant="secondary" icon="plus" label="Buyer return" onClick={() => setReturning(list.delivery!.id)} />}
                  {list.delivery && can('deliveries.delete') && (
                    <IconButton variant="row-danger" icon="x" label={`Remove delivery of list ${list.number}`} onClick={() => setAction({ title: 'Remove delivery', message: 'The cartons count as still in the factory.', label: 'Remove', method: 'DELETE', path: `/v1/deliveries/${list.delivery!.id}`, danger: true })} />
                  )}
                  {!list.delivery && can('cartons.delete') && (
                    <IconButton variant="row-danger" icon="trash" label={`Delete list ${list.number}`} onClick={() => setAction({ title: 'Delete packing list', message: 'Its cartons stay packed and can be listed again.', label: 'Delete', method: 'DELETE', path: `/v1/packing-lists/${list.id}`, danger: true })} />
                  )}
                </div>
              </div>
              {list.delivery?.returns.map((r) => (
                <p key={r.id} className="flex items-center gap-2 text-danger">
                  {`Returned ${r.quantity} on ${r.return_date}: ${r.reason}`}
                  {can('deliveries.delete') && <IconButton variant="row-danger" icon="trash" label={`Delete return of ${r.return_date}`} onClick={() => setAction({ title: 'Delete return', message: `${r.quantity} pieces, ${r.reason}.`, label: 'Delete', method: 'DELETE', path: `/v1/buyer-returns/${r.id}`, danger: true })} />}
                </p>
              ))}
            </li>
          ))}
        </ul>
      </Section>

      <Section title={`Cartons (${view.cartons.length})`}>
        <div className="max-h-96 overflow-auto">
          <table className="w-full">
            <thead>
              <tr>
                {['Carton', 'Contents', 'Pieces', 'List', ''].map((h, i) => (
                  <th key={i} className={th}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {view.cartons.map((c) => (
                <tr key={c.id} className="border-t border-line">
                  <td className={td}>{c.number}</td>
                  <td className={td}>
                    {c.contents}
                    {!c.follows_rule && view.rule && <span className="text-ink-muted"> (not to the rule)</span>}
                    {(c.weight_kg || c.dimensions) && <span className="text-ink-muted">{` ${[c.weight_kg && `${Number(c.weight_kg)} kg`, c.dimensions].filter(Boolean).join(', ')}`}</span>}
                  </td>
                  <td className={td}>{c.pieces}</td>
                  <td className={td}>{view.lists.find((l) => l.id === c.packing_list_id)?.number ?? '-'}</td>
                  <td className={`${td} text-right`}>
                    {packing && c.packing_list_id === null && can('cartons.delete') && (
                      <IconButton variant="row-danger" icon="trash" label={`Remove carton ${c.number}`} disabled={run.isPending} onClick={() => run.mutate({ title: '', message: '', label: '', method: 'DELETE', path: `/v1/cartons/${c.id}` })} />
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <ConfirmDialog open={action !== null} title={action?.title ?? ''} message={action?.message ?? ''} confirmLabel={action?.label ?? 'Confirm'} danger={action?.danger} busy={run.isPending} onConfirm={() => action && run.mutate(action)} onCancel={() => setAction(null)} />
      <Modal open={dispatching !== null} title="Dispatch" onClose={() => setDispatching(null)}>
        {dispatching !== null && <DispatchForm listId={dispatching} onDone={() => setDispatching(null)} />}
      </Modal>
      <Modal open={returning !== null} title="Buyer return" onClose={() => setReturning(null)}>
        {returning !== null && <ReturnForm deliveryId={returning} onDone={() => setReturning(null)} />}
      </Modal>
    </section>
  )
}

function PackForm({ view }: { view: View }) {
  const [values, setValues] = useState({ line_id: view.packing_lines.length === 1 ? String(view.packing_lines[0].id) : '', work_date: today(), hour: String(new Date().getHours()), count: '1', weight_kg: '', dimensions: '' })
  const batches = view.rule?.method === 'batches'
  const [whole, setWhole] = useState(batches)
  const [fill, setFill] = useState({ colour_id: '', size_id: '' })
  const [matrix, setMatrix] = useState<Record<string, string>>({})
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const colourIds = view.colours.map((c) => c.id)
  const sizeIds = view.sizes.map((s) => s.id)

  const pick = (next: Partial<typeof fill>) => {
    const chosen = { ...fill, ...next }
    setFill(chosen)
    if (view.rule && chosen.colour_id) setMatrix(ruleContents(view.rule, Number(chosen.colour_id), chosen.size_id ? Number(chosen.size_id) : null))
  }

  const save = useSave(
    () => api.request('POST', `/v1/orders/${view.order.id}/cartons` as never, { body: { ...(body(values) as object), ...(whole ? { batches: true } : { lines: fromMatrix(matrix, colourIds, sizeIds) }) } as never }),
    'Cartons packed',
    () => change({ count: '1' }),
  )

  return (
    <Section title="Pack cartons">
      {view.packing_lines.length === 0 && <p className="text-ink-muted">You have no packing line. Add a line to a packing section, and yourself under Line staff.</p>}
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-4">
          <FormField label="Packing line" name="line_id" type="select" required value={values.line_id} options={view.packing_lines.map((l) => ({ value: l.id, label: `${l.code} - ${l.name}` }))} onChange={(v) => change({ line_id: String(v) })} />
          <FormField label="Date" name="work_date" type="date" required value={values.work_date} onChange={(v) => change({ work_date: String(v) })} />
          <FormField label="Hour" name="hour" type="select" required value={values.hour} options={HOURS} onChange={(v) => change({ hour: String(v) })} />
          <FormField label="Number of cartons" name="count" required value={values.count} onChange={(v) => change({ count: digits(v) })} />
          {view.rule && view.rule.method !== 'assorted' && !batches && <FormField label="Fill colour" name="fill_colour" type="select" value={fill.colour_id} options={view.colours.map((c) => ({ value: c.id, label: c.name }))} onChange={(v) => pick({ colour_id: String(v) })} />}
          {view.rule?.method === 'solid' && <FormField label="Fill size" name="fill_size" type="select" value={fill.size_id} options={view.sizes.map((s) => ({ value: s.id, label: s.code }))} onChange={(v) => pick({ size_id: String(v) })} />}
          <FormField label="Weight, kg (optional)" name="weight_kg" value={values.weight_kg} onChange={(v) => change({ weight_kg: String(v) })} />
          <FormField label="Size (optional)" name="dimensions" value={values.dimensions} onChange={(v) => change({ dimensions: String(v) })} />
        </div>
        {batches && (
          <label className="flex items-center gap-2">
            <input type="checkbox" checked={whole} onChange={(e) => setWhole(e.target.checked)} />
            One batch of each colour, by the order's size ratio. Untick for a short carton.
          </label>
        )}
        <fieldset className="overflow-x-auto" hidden={whole}>
          <legend className="mb-1 text-sm text-ink-muted">Pieces in each carton ({total(matrix, colourIds, sizeIds)})</legend>
          <table>
            <thead>
              <tr>
                <th className={th}>Colour</th>
                {view.sizes.map((s) => (
                  <th key={s.id} className={`${th} text-center`}>
                    {s.code}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {view.colours.map((c) => (
                <tr key={c.id}>
                  <th scope="row" className={`${td} text-left font-normal`}>
                    {c.name}
                  </th>
                  {view.sizes.map((s) => (
                    <td key={s.id} className={td}>
                      <input className="field w-16" inputMode="numeric" aria-label={`${c.name} ${s.code}`} value={matrix[`${c.id}:${s.id}`] ?? ''} onChange={(e) => setMatrix((m) => ({ ...m, [`${c.id}:${s.id}`]: digits(e.target.value) }))} />
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
        </fieldset>
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="plus" label="Pack" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}

function ListForm({ orderId, unlisted }: { orderId: number; unlisted: number[] }) {
  const [range, setRange] = useState({ from: '', to: '' })
  const save = useSave(() => api.request('POST', `/v1/orders/${orderId}/packing-lists` as never, { body: body(range) }), 'Packing list made', () => setRange({ from: '', to: '' }))

  return (
    <form
      className="flex flex-wrap items-end gap-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <p className="text-ink-muted">{`${unlisted.length} cartons are not listed.`}</p>
      <div className="w-28">
        <FormField label="From carton" name="from" value={range.from} onChange={(v) => setRange((r) => ({ ...r, from: digits(v) }))} />
      </div>
      <div className="w-28">
        <FormField label="To carton" name="to" value={range.to} onChange={(v) => setRange((r) => ({ ...r, to: digits(v) }))} />
      </div>
      <IconButton showText type="submit" variant="primary" icon="plus" label="Make packing list" disabled={save.isPending} />
    </form>
  )
}

function DispatchForm({ listId, onDone }: { listId: number; onDone: () => void }) {
  const [values, setValues] = useState({ delivery_date: today(), destination: '', vehicle: '', driver: '', notes: '' })
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const save = useSave(() => api.request('POST', `/v1/packing-lists/${listId}/delivery` as never, { body: body(values) }), 'Dispatched', onDone)

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <FormField label="Date" name="delivery_date" type="date" required value={values.delivery_date} onChange={(v) => change({ delivery_date: String(v) })} />
      <FormField label="Destination" name="destination" required value={values.destination} onChange={(v) => change({ destination: String(v) })} />
      <FormField label="Vehicle" name="vehicle" value={values.vehicle} onChange={(v) => change({ vehicle: String(v) })} />
      <FormField label="Driver" name="driver" value={values.driver} onChange={(v) => change({ driver: String(v) })} />
      <FormField label="Notes" name="notes" value={values.notes} onChange={(v) => change({ notes: String(v) })} />
      <div className="flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onDone} />
        <IconButton showText type="submit" variant="primary" icon="check" label="Dispatch" disabled={save.isPending} />
      </div>
    </form>
  )
}

function ReturnForm({ deliveryId, onDone }: { deliveryId: number; onDone: () => void }) {
  const [values, setValues] = useState({ return_date: today(), quantity: '', reason: '' })
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const save = useSave(() => api.request('POST', `/v1/deliveries/${deliveryId}/returns` as never, { body: body(values) }), 'Return recorded', onDone)

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <FormField label="Date" name="return_date" type="date" required value={values.return_date} onChange={(v) => change({ return_date: String(v) })} />
      <FormField label="Pieces" name="quantity" required value={values.quantity} onChange={(v) => change({ quantity: digits(v) })} />
      <FormField label="Reason" name="reason" required value={values.reason} onChange={(v) => change({ reason: String(v) })} />
      <div className="flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onDone} />
        <IconButton showText type="submit" variant="primary" icon="check" label="Save" disabled={save.isPending} />
      </div>
    </form>
  )
}
