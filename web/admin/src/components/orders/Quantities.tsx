import { useState, type KeyboardEvent } from 'react'
import { api } from '../../api'
import { cell, fromMatrix, toMatrix, total, type Order } from '../../lib/orders'
import { IconButton } from '../IconButton'
import { Section, td, th, useAll, useSave } from './shared'

/**
 * Colour x size grid. Tab goes across; Enter and the up/down arrows move within a size; Ctrl+Enter saves.
 * Remount (change `key`) to reload it from the server.
 */
export function Quantities({ order, editable }: { order: Order; editable: boolean }) {
  const colours = useAll('colours')
  const allSizes = useAll('sizes')
  const [matrix, setMatrix] = useState(() => toMatrix(order.lines))
  const [chosen, setChosen] = useState<number[]>(() => [...new Set(order.lines.map((l) => l.colour_id))])

  // Active sizes, plus any the order already uses; an order that can no longer change shows only the latter.
  const used = new Set(order.lines.map((l) => l.size_id))
  const sizes = allSizes.filter((s) => used.has(s.id) || (editable && s.is_active))
  const sizeIds = sizes.map((s) => s.id)

  const save = useSave(() => api.request('PUT', `/v1/orders/${order.id}/lines` as never, { body: { lines: fromMatrix(matrix, chosen, sizeIds) } as never }), 'Quantities saved')

  const move = (event: KeyboardEvent<HTMLInputElement>, row: number, column: number) => {
    if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) return
    const step = event.key === 'Enter' || event.key === 'ArrowDown' ? 1 : event.key === 'ArrowUp' ? -1 : 0
    if (step === 0) return
    event.preventDefault()
    const next = event.currentTarget.closest('table')?.querySelector<HTMLInputElement>(`input[data-cell="${row + step}:${column}"]`)
    next?.focus()
    next?.select()
  }

  const sum = (colourIds: number[], ids: number[]) => total(matrix, colourIds, ids)

  return (
    <Section title="Quantities">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
        onKeyDown={(e) => {
          if (editable && e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault()
            save.mutate()
          }
        }}
      >
        <div className="overflow-x-auto">
          <table>
            <thead>
              <tr>
                <th className={th}>Colour</th>
                {sizes.map((s) => (
                  <th key={s.id} className={`${th} text-center`}>
                    {s.code}
                  </th>
                ))}
                <th className={`${th} text-right`}>Total</th>
                <th />
              </tr>
            </thead>
            <tbody>
              {chosen.map((colourId, row) => {
                const colour = colours.find((c) => c.id === colourId)

                return (
                  <tr key={colourId} className="border-t border-line">
                    <th scope="row" className={`${td} text-left font-normal`}>
                      {colour?.name}
                    </th>
                    {sizes.map((s, column) => (
                      <td key={s.id} className="px-1 py-1 text-center">
                        {editable ? (
                          <input
                            className="field w-20 text-right"
                            inputMode="numeric"
                            data-cell={`${row}:${column}`}
                            aria-label={`${colour?.name} ${s.code}`}
                            value={matrix[cell(colourId, s.id)] ?? ''}
                            onKeyDown={(e) => move(e, row, column)}
                            onChange={(e) => setMatrix((m) => ({ ...m, [cell(colourId, s.id)]: e.target.value.replace(/\D/g, '') }))}
                          />
                        ) : (
                          (matrix[cell(colourId, s.id)] ?? '-')
                        )}
                      </td>
                    ))}
                    <td className={`${td} text-right font-semibold`}>{sum([colourId], sizeIds)}</td>
                    <td className={td}>{editable && <IconButton variant="row-danger" icon="trash" label={`Remove ${colour?.name}`} onClick={() => setChosen((all) => all.filter((id) => id !== colourId))} />}</td>
                  </tr>
                )
              })}
            </tbody>
            <tfoot>
              <tr className="border-t border-line font-semibold">
                <th scope="row" className={`${td} text-left`}>
                  Total
                </th>
                {sizes.map((s) => (
                  <td key={s.id} className={`${td} text-center`}>
                    {sum(chosen, [s.id])}
                  </td>
                ))}
                <td className={`${td} text-right`}>{sum(chosen, sizeIds)}</td>
                <td />
              </tr>
            </tfoot>
          </table>
        </div>

        {editable && (
          <div className="flex flex-wrap justify-between gap-2">
            <select className="field w-auto" aria-label="Add colour" value="" onChange={(e) => e.target.value && setChosen((all) => [...all, Number(e.target.value)])}>
              <option value="">Add colour...</option>
              {colours
                .filter((c) => c.is_active && !chosen.includes(c.id))
                .map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.name}
                  </option>
                ))}
            </select>
            <IconButton showText type="submit" variant="primary" icon="save" label="Save quantities" disabled={save.isPending} />
          </div>
        )}
      </form>
    </Section>
  )
}
