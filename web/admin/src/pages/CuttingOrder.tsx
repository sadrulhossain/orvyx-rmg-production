import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { ConfirmDialog } from '../components/ConfirmDialog'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { toast } from '../components/Toast'
import { pieceList, today, trimDecimal } from '../lib/orders'
import type { BundleRow } from './Tickets'

interface Roll {
  roll_number: string
  shade_lot: string
  plies: number | string
  fabric_used: string
}

interface Lay {
  fabric_cut: string | null
  id: number
  number: number
  status: 'draft' | 'cut'
  line_id: number | null
  line_code: string | null
  material_id: number
  material_code: string
  unit_code: string
  colour_id: number
  colour_name: string
  ratio: { size_id: number; pieces: number }[]
  marker_length: string
  marker_efficiency: string | null
  lay_date: string
  notes: string | null
  rolls: Roll[]
  plies: number
  pieces: number
  bundles: number
}

interface CuttingView {
  order: { id: number; number: string; status: string; style_code: string; approval: { date: string; reference: string; by: string } | null }
  materials: { id: number; code: string; name: string; unit_code: string }[]
  colours: { id: number; name: string }[]
  sizes: { id: number; code: string }[]
  tables: { id: number; code: string; name: string }[]
  lays: Lay[]
  counts: { colour_id: number; size_id: number; ordered: number; cut: number }[]
  fabric: { material_id: number; code: string; name: string; unit_code: string; allowed: string; used: string; balance: string; cut: string; wastage_percent: string | null; allowance_percent: string }[]
}

type Action = { title: string; message: string; label: string; method: 'POST' | 'DELETE'; path: string; done: string; danger?: boolean }

export function CuttingOrderPage() {
  const { id } = useParams()
  const can = useAuth((s) => s.can)
  const [editing, setEditing] = useState<Lay | 'new' | null>(null)
  const [action, setAction] = useState<Action | null>(null)
  const query = useQuery({
    queryKey: ['cutting', id],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${id}/cutting` as never)) as { data: CuttingView }).data,
  })
  const run = useSave((a: Action) => api.request(a.method, a.path as never), 'Done', () => setAction(null))

  if (query.isError) return <p role="alert" className="text-danger">Could not load the cutting record.</p>
  const view = query.data
  if (!view) return <p className="text-ink-muted">Loading...</p>

  const approval = view.order.approval
  const open = ['planned', 'in_production'].includes(view.order.status)
  const startable = open && approval !== null
  const sizeCode = (sizeId: number) => view.sizes.find((s) => s.id === sizeId)?.code ?? sizeId

  return (
    <section className="space-y-4">
      <header>
        <Link to="/cutting" className="text-sm text-ink-muted hover:text-ink">
          Cutting
        </Link>
        <h1 className="text-2xl font-semibold">{view.order.number}</h1>
        <p className="text-ink-muted">
          Style {view.order.style_code}
          {approval && `, approved by ${approval.by} on ${approval.date} (${approval.reference})`}
        </p>
        {!approval && (
          <p role="alert" className="text-danger">
            Cutting starts once the buyer approval is recorded on the <Link to={`/orders/${view.order.id}`} className="underline">order</Link>.
          </p>
        )}
      </header>

      <Section title="Cut against ordered">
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
                      <td key={s.id} className={`${td} text-center ${count && count.cut >= count.ordered ? 'font-semibold' : ''}`}>
                        {count ? `${count.cut} / ${count.ordered}` : '-'}
                      </td>
                    )
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </Section>

      <Section title="Lays" actions={startable && can('cutting.create') && editing === null && <IconButton showText variant="primary" icon="plus" label="New lay" onClick={() => setEditing('new')} />}>
        {view.lays.length === 0 && <p className="text-ink-muted">No lays yet.</p>}
        <ul className="divide-y divide-line">
          {view.lays.map((lay) => (
            <li key={lay.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <div>
                <p className="font-semibold">
                  Lay {lay.number}: {lay.colour_name}, {lay.material_code} {lay.status === 'cut' ? `- cut into ${lay.bundles} bundles` : '- not cut'}
                </p>
                <p className="text-ink-muted">
                  {lay.lay_date}
                  {lay.line_code && `, table ${lay.line_code}`}, marker {lay.ratio.map((r) => `${sizeCode(r.size_id)} x${r.pieces}`).join(', ')} ({trimDecimal(lay.marker_length)} {lay.unit_code}
                  {lay.marker_efficiency && `, ${trimDecimal(lay.marker_efficiency)}% efficient`}), {lay.plies} plies from {lay.rolls.length} rolls, {lay.pieces} pieces
                </p>
              </div>
              <div className="flex flex-wrap items-center gap-2">
                {lay.status === 'draft' && startable && can('cutting.update') && (
                  <>
                    <IconButton variant="row" icon="pencil" label={`Edit lay ${lay.number}`} onClick={() => setEditing(lay)} />
                    <IconButton showText variant="primary" icon="check" label="Cut" onClick={() => setAction({ title: `Cut lay ${lay.number}`, message: `${lay.pieces} pieces will be bundled and numbered. The order goes into production.`, label: 'Cut', method: 'POST', path: `/v1/lays/${lay.id}/cut`, done: 'Lay cut' })} />
                  </>
                )}
                {lay.status === 'draft' && can('cutting.delete') && (
                  <IconButton variant="row-danger" icon="trash" label={`Delete lay ${lay.number}`} onClick={() => setAction({ title: `Delete lay ${lay.number}`, message: 'This cannot be undone.', label: 'Delete', method: 'DELETE', path: `/v1/lays/${lay.id}`, done: 'Lay deleted', danger: true })} />
                )}
                {lay.status === 'cut' && (
                  <>
                    <Link to={`/orders/${view.order.id}/tickets?lay=${lay.id}`} className="btn btn-secondary">
                      Tickets
                    </Link>
                    {open && can('cutting.delete') && (
                      <IconButton showText variant="secondary" icon="x" label="Reopen" onClick={() => setAction({ title: `Reopen lay ${lay.number}`, message: 'Its bundles are removed and any printed tickets become void.', label: 'Reopen', method: 'POST', path: `/v1/lays/${lay.id}/reopen`, done: 'Lay reopened', danger: true })} />
                    )}
                  </>
                )}
              </div>
            </li>
          ))}
        </ul>
        {editing !== null && <LayForm key={editing === 'new' ? 'new' : editing.id} view={view} lay={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
      </Section>

      {view.fabric.length > 0 && (
        <Section title="Fabric used against allowed">
          <table className="w-full">
            <thead>
              <tr>
                <th className={th}>Fabric</th>
                <th className={`${th} text-right`}>Allowed for pieces cut</th>
                <th className={`${th} text-right`}>Used</th>
                <th className={`${th} text-right`}>Saved (over)</th>
                <th className={`${th} text-right`}>Cut</th>
                <th className={`${th} text-right`}>Wastage (allowed)</th>
              </tr>
            </thead>
            <tbody>
              {view.fabric.map((f) => (
                <tr key={f.material_id} className="border-t border-line">
                  <td className={td}>
                    {f.code} - {f.name}
                  </td>
                  <td className={`${td} text-right`}>
                    {trimDecimal(f.allowed)} {f.unit_code}
                  </td>
                  <td className={`${td} text-right`}>{trimDecimal(f.used)}</td>
                  <td className={`${td} text-right ${Number(f.balance) < 0 ? 'font-semibold text-danger' : ''}`}>{Number(f.balance) < 0 ? `(${trimDecimal(f.balance.slice(1))})` : trimDecimal(f.balance)}</td>
                  <td className={`${td} text-right`}>{trimDecimal(f.cut)}</td>
                  <td className={`${td} text-right ${Number(f.wastage_percent) > Number(f.allowance_percent) ? 'font-semibold text-danger' : ''}`}>
                    {f.wastage_percent === null ? '-' : `${trimDecimal(f.wastage_percent)}%`} ({trimDecimal(f.allowance_percent)}%)
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </Section>
      )}

      {view.lays.some((l) => l.status === 'cut') && (
        <Section
          title="Panel replacement"
          actions={
            <Link to={`/orders/${view.order.id}/tickets`} className="btn btn-secondary">
              All tickets
            </Link>
          }
        >
          {can('cutting.update') ? <Replacement orderId={view.order.id} /> : <p className="text-ink-muted">You can view bundles but not record replacements.</p>}
        </Section>
      )}

      <ConfirmDialog
        open={action !== null}
        title={action?.title ?? ''}
        message={action?.message ?? ''}
        confirmLabel={action?.label ?? 'Confirm'}
        danger={action?.danger}
        busy={run.isPending}
        onConfirm={() => action && run.mutate(action)}
        onCancel={() => setAction(null)}
      />
    </section>
  )
}

const emptyRoll = (shade = ''): Roll => ({ roll_number: '', shade_lot: shade, plies: '', fabric_used: '' })

function LayForm({ view, lay, onClose }: { view: CuttingView; lay: Lay | null; onClose: () => void }) {
  const [values, setValues] = useState(() => ({
    material_id: String(lay?.material_id ?? (view.materials.length === 1 ? view.materials[0]!.id : '')),
    colour_id: String(lay?.colour_id ?? (view.colours.length === 1 ? view.colours[0]!.id : '')),
    line_id: String(lay?.line_id ?? ''),
    lay_date: lay?.lay_date ?? today(),
    marker_length: trimDecimal(lay?.marker_length),
    marker_efficiency: trimDecimal(lay?.marker_efficiency),
    // Left empty when it is just marker length x plies, so it follows a change of plies.
    fabric_cut: lay?.fabric_cut && Number(lay.fabric_cut) !== Number(lay.marker_length) * lay.plies ? trimDecimal(lay.fabric_cut) : '',
    notes: lay?.notes ?? '',
  }))
  const [ratio, setRatio] = useState<Record<number, string>>(() => Object.fromEntries((lay?.ratio ?? []).map((r) => [r.size_id, String(r.pieces)])))
  const [rolls, setRolls] = useState<Roll[]>(() => lay?.rolls.map((r) => ({ ...r, fabric_used: trimDecimal(r.fabric_used) })) ?? [emptyRoll()])
  const set = (name: keyof typeof values, value: unknown) => setValues((v) => ({ ...v, [name]: String(value) }))
  const setRoll = (index: number, name: keyof Roll, value: string) => setRolls((all) => all.map((r, i) => (i === index ? { ...r, [name]: value } : r)))

  const perPly = Object.values(ratio).reduce((sum, v) => sum + Number(v || 0), 0)
  const plies = rolls.reduce((sum, r) => sum + Number(r.plies || 0), 0)

  const save = useSave(
    () => {
      const body = {
        ...Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v || null])),
        ratio: view.sizes.filter((s) => Number(ratio[s.id]) > 0).map((s) => ({ size_id: s.id, pieces: Number(ratio[s.id]) })),
        rolls: rolls.map((r) => ({ ...r, plies: r.plies || null, fabric_used: r.fabric_used || null })),
      }

      return lay ? api.request('PUT', `/v1/lays/${lay.id}` as never, { body: body as never }) : api.request('POST', `/v1/orders/${view.order.id}/lays` as never, { body: body as never })
    },
    'Lay saved',
    onClose,
  )

  return (
    <form
      className="space-y-3 border-t border-line pt-3"
      aria-label={lay ? `Lay ${lay.number}` : 'New lay'}
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <div className="grid gap-3 sm:grid-cols-3">
        <FormField label="Fabric" name="material_id" type="select" required value={values.material_id} options={view.materials.map((m) => ({ value: m.id, label: `${m.code} - ${m.name} (${m.unit_code})` }))} onChange={(v) => set('material_id', v)} />
        <FormField label="Colour" name="colour_id" type="select" required value={values.colour_id} options={view.colours.map((c) => ({ value: c.id, label: c.name }))} onChange={(v) => set('colour_id', v)} />
        <FormField label="Cutting table" name="line_id" type="select" required value={values.line_id} options={view.tables.map((t) => ({ value: t.id, label: `${t.code} - ${t.name}` }))} onChange={(v) => set('line_id', v)} />
        <FormField label="Date" name="lay_date" type="date" required value={values.lay_date} onChange={(v) => set('lay_date', v)} />
        <FormField label="Marker length" name="marker_length" required value={values.marker_length} onChange={(v) => set('marker_length', v)} />
        <FormField label="Marker efficiency %" name="marker_efficiency" value={values.marker_efficiency} onChange={(v) => set('marker_efficiency', v)} />
        <FormField label="Fabric cut (empty: marker length x plies)" name="fabric_cut" value={values.fabric_cut} onChange={(v) => set('fabric_cut', v)} />
      </div>

      <fieldset className="flex flex-wrap gap-3">
        <legend className="mb-1 text-sm text-ink-muted">Marker: pieces of each size in one ply</legend>
        {view.sizes.map((s) => (
          <label key={s.id} className="flex items-center gap-1">
            {s.code}
            <input className="field w-16" inputMode="numeric" aria-label={`Marker ${s.code}`} value={ratio[s.id] ?? ''} onChange={(e) => setRatio((r) => ({ ...r, [s.id]: e.target.value.replace(/\D/g, '') }))} />
          </label>
        ))}
      </fieldset>

      <table className="w-full">
        <thead>
          <tr>
            {['Roll', 'Shade lot', 'Plies', 'Fabric used', ''].map((h, i) => (
              <th key={i} className={th}>
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rolls.map((roll, i) => (
            <tr key={i}>
              <td className={td}>
                <input className="field" aria-label="Roll number" autoFocus={i > 0 && roll.roll_number === ''} value={roll.roll_number} onChange={(e) => setRoll(i, 'roll_number', e.target.value)} />
              </td>
              <td className={td}>
                <input className="field" aria-label="Shade lot" value={roll.shade_lot} onChange={(e) => setRoll(i, 'shade_lot', e.target.value)} />
              </td>
              <td className={td}>
                <input className="field w-24" aria-label="Plies" inputMode="numeric" value={roll.plies} onChange={(e) => setRoll(i, 'plies', e.target.value.replace(/\D/g, ''))} />
              </td>
              <td className={td}>
                <input className="field w-28" aria-label="Fabric used" inputMode="decimal" value={roll.fabric_used} onChange={(e) => setRoll(i, 'fabric_used', e.target.value)} />
              </td>
              <td className={td}>{rolls.length > 1 && <IconButton variant="row-danger" icon="trash" label="Remove roll" onClick={() => setRolls((all) => all.filter((_, x) => x !== i))} />}</td>
            </tr>
          ))}
        </tbody>
      </table>

      <p>
        {plies} plies x {perPly} = <strong>{plies * perPly} pieces</strong>
      </p>

      <div className="flex flex-wrap justify-between gap-2">
        <IconButton showText variant="secondary" icon="plus" label="Add roll" onClick={() => setRolls((all) => [...all, emptyRoll(all.at(-1)?.shade_lot)])} />
        <div className="flex gap-2">
          <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onClose} />
          <IconButton showText type="submit" variant="primary" icon="save" label="Save lay" disabled={save.isPending} />
        </div>
      </div>
    </form>
  )
}

function Replacement({ orderId }: { orderId: number }) {
  const empty = { number: '', quantity: '', fabric_used: '', note: '', pieces: '' }
  const [entry, setEntry] = useState(empty)
  const set = (name: keyof typeof empty, value: unknown) => setEntry((v) => ({ ...v, [name]: String(value) }))
  const bundles = useQuery({
    queryKey: ['bundles', String(orderId), null],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${orderId}/bundles` as never)) as { data: BundleRow[] }).data,
  }).data
  const bundle = bundles?.find((b) => String(b.number) === entry.number)

  const save = useSave(
    () => api.request('POST', `/v1/bundles/${bundle!.id}/replacements` as never, { body: { quantity: entry.quantity || null, fabric_used: entry.fabric_used || null, note: entry.note || null, piece_numbers: pieceList(entry.pieces) } as never }),
    'Replacement recorded',
    () => setEntry(empty),
  )

  return (
    <form
      className="space-y-2"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        if (bundle) save.mutate()
        else toast.error('There is no bundle with that number.')
      }}
    >
      <div className="grid items-end gap-3 sm:grid-cols-[1fr_1fr_1fr_1fr_2fr_auto]">
        <FormField label="Bundle number" name="number" value={entry.number} onChange={(v) => set('number', String(v).replace(/\D/g, ''))} />
        <FormField label="Panels" name="quantity" value={entry.quantity} onChange={(v) => set('quantity', String(v).replace(/\D/g, ''))} />
        <FormField label="Piece numbers" name="pieces" value={entry.pieces} onChange={(v) => set('pieces', v)} />
        <FormField label="Fabric used" name="fabric_used" value={entry.fabric_used} onChange={(v) => set('fabric_used', v)} />
        <FormField label="Reason" name="note" value={entry.note} onChange={(v) => set('note', v)} />
        <IconButton showText type="submit" variant="primary" icon="plus" label="Record" disabled={save.isPending} />
      </div>
      {bundle && (
        <p className="text-ink-muted">
          Bundle {bundle.number}: {bundle.colour}, size {bundle.size}, shade {bundle.shade_lot}, pieces {bundle.first_piece} to {bundle.last_piece}, {bundle.replaced} panels replaced so far.
        </p>
      )}
    </form>
  )
}
