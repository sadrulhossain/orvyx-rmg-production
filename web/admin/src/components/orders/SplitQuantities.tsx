import { useState } from 'react'
import { api } from '../../api'
import type { Order } from '../../lib/orders'
import { IconButton } from '../IconButton'
import { Section, td, th, useAll, useSave } from './shared'

/**
 * Sets the order quantity, its colours and the size ratio of one batch; the colour and size grid follows (equal
 * shares by colour). Fine adjustments are made in the grid below.
 */
export function SplitQuantities({ order }: { order: Order }) {
  const colours = useAll('colours')
  const sizes = useAll('sizes')
  const stored = Array.isArray(order.size_ratio) ? Object.fromEntries(order.size_ratio.map((r) => [r.size_id, r.pieces])) : order.size_ratio
  const [quantity, setQuantity] = useState(String(order.quantity || ''))
  const [chosen, setChosen] = useState<number[]>(() => [...new Set(order.lines.map((l) => l.colour_id))])
  const [ratio, setRatio] = useState<Record<number, string>>(() => Object.fromEntries(Object.entries(stored ?? {}).map(([k, v]) => [Number(k), String(v)])))

  const pieces = Object.values(ratio).reduce((sum, v) => sum + (Number(v) || 0), 0)

  const save = useSave(
    () =>
      api.request('PUT', `/v1/orders/${order.id}/split` as never, {
        body: {
          quantity: Number(quantity),
          colours: chosen.map((colour_id) => ({ colour_id })),
          size_ratio: Object.entries(ratio).filter(([, v]) => Number(v) > 0).map(([size_id, v]) => ({ size_id: Number(size_id), pieces: Number(v) })),
        } as never,
      }),
    'Quantities split',
  )

  return (
    <Section title="Split by colour and size ratio">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <label className="block">
          <span className="text-sm text-ink-muted">Order quantity</span>
          <input className="field w-40" inputMode="numeric" aria-label="Order quantity" value={quantity} onChange={(e) => setQuantity(e.target.value)} />
        </label>
        <fieldset className="flex flex-wrap gap-3">
          <legend className="text-sm text-ink-muted">Colours (equal shares)</legend>
          {colours.filter((c) => c.is_active || chosen.includes(c.id)).map((c) => (
            <label key={c.id} className="flex items-center gap-1">
              <input type="checkbox" checked={chosen.includes(c.id)} onChange={(e) => setChosen((all) => (e.target.checked ? [...all, c.id] : all.filter((x) => x !== c.id)))} />
              {c.name}
            </label>
          ))}
        </fieldset>
        <div className="overflow-x-auto">
          <table>
            <thead>
              <tr>
                {sizes.filter((s) => s.is_active).map((s) => (
                  <th key={s.id} className={th}>
                    {s.code}
                  </th>
                ))}
                <th className={th}>Pieces in a batch</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                {sizes.filter((s) => s.is_active).map((s) => (
                  <td key={s.id} className={td}>
                    <input className="field w-16" inputMode="numeric" aria-label={`Ratio ${s.code}`} value={ratio[s.id] ?? ''} onChange={(e) => setRatio((all) => ({ ...all, [s.id]: e.target.value }))} />
                  </td>
                ))}
                <td className={td}>{pieces}</td>
              </tr>
            </tbody>
          </table>
        </div>
        <IconButton showText type="submit" variant="primary" icon="save" label="Split quantities" disabled={save.isPending} />
      </form>
    </Section>
  )
}
