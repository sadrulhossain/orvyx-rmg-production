import { useState } from 'react'
import { api } from '../../api'
import type { Order } from '../../lib/orders'
import { FormField } from '../FormField'
import { IconButton } from '../IconButton'
import { Section, useAll, useCatalogs, useSave } from './shared'

export function Packing({ order, editable }: { order: Order; editable: boolean }) {
  const catalogs = useCatalogs()
  const allSizes = useAll('sizes')
  const rule = order.packing_rule
  const [method, setMethod] = useState(rule?.method ?? 'solid')
  const [pieces, setPieces] = useState(String(rule?.pieces_per_carton ?? ''))
  const [instructions, setInstructions] = useState(rule?.instructions ?? '')
  const [ratio, setRatio] = useState<Record<number, string>>(() => Object.fromEntries((rule?.size_ratio ?? []).map((r) => [r.size_id, String(r.quantity)])))

  // The ratio is entered for the sizes the order has.
  const ordered = new Set(order.lines.map((l) => l.size_id))
  const sizes = allSizes.filter((s) => ordered.has(s.id))

  const save = useSave(
    () =>
      api.request('PUT', `/v1/orders/${order.id}/packing` as never, {
        body: {
          method,
          pieces_per_carton: pieces || null,
          instructions: instructions || null,
          size_ratio: method === 'solid' || method === 'batches' ? undefined : sizes.filter((s) => Number(ratio[s.id]) > 0).map((s) => ({ size_id: s.id, quantity: Number(ratio[s.id]) })),
        } as never,
      }),
    'Packing rule saved',
  )

  if (!editable) {
    return (
      <Section title="Packing">
        {rule ? (
          <p>
            {catalogs?.packing_methods.find((m) => m.value === rule.method)?.label}, {rule.pieces_per_carton} pieces per carton
            {rule.size_ratio.length > 0 && ` (ratio ${rule.size_ratio.map((r) => `${allSizes.find((s) => s.id === r.size_id)?.code} ${r.quantity}`).join(', ')})`}.
            {rule.instructions && ` ${rule.instructions}`}
          </p>
        ) : (
          <p className="text-ink-muted">No packing rule.</p>
        )}
      </Section>
    )
  }

  return (
    <Section title="Packing">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-2">
          <FormField label="Method" name="method" type="select" value={method} options={catalogs?.packing_methods} onChange={(v) => setMethod(String(v))} />
          <FormField label="Pieces per carton" name="pieces_per_carton" value={pieces} onChange={(v) => setPieces(String(v).replace(/\D/g, ''))} />
        </div>
        {method !== 'solid' && method !== 'batches' && (
          <fieldset className="flex flex-wrap gap-3">
            <legend className="mb-1 text-sm text-ink-muted">Size ratio</legend>
            {sizes.map((s) => (
              <label key={s.id} className="flex items-center gap-1">
                {s.code}
                <input className="field w-16" inputMode="numeric" value={ratio[s.id] ?? ''} onChange={(e) => setRatio((r) => ({ ...r, [s.id]: e.target.value.replace(/\D/g, '') }))} />
              </label>
            ))}
            {sizes.length === 0 && <p className="text-ink-muted">Enter the quantities first.</p>}
          </fieldset>
        )}
        <FormField label="Instructions" name="instructions" type="textarea" value={instructions} onChange={(v) => setInstructions(String(v))} />
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="save" label="Save packing" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}
