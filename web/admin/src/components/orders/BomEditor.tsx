import { useState } from 'react'
import { api } from '../../api'
import { trimDecimal, type BomLine } from '../../lib/orders'
import { IconButton } from '../IconButton'
import { Section, td, th, useAll, useSave, type Coded } from './shared'

type Draft = { key: number; material_id: string; colour_id: string; size_id: string; consumption: string; wastage_percent: string; notes: string }

type Material = Coded & { unit_code: string; wastage_percent: string }

let nextKey = 1

const toDraft = (l: BomLine): Draft => ({
  key: nextKey++,
  material_id: String(l.material_id),
  colour_id: String(l.colour_id ?? ''),
  size_id: String(l.size_id ?? ''),
  consumption: trimDecimal(l.consumption),
  wastage_percent: trimDecimal(l.wastage_percent),
  notes: l.notes ?? '',
})

/**
 * The bill of materials of a style or an order, saved as a whole to `${endpoint}/bom`.
 * Remount (change `key`) to reload it from the server.
 */
export function BomEditor({ endpoint, lines, editable, extra }: { endpoint: string; lines: BomLine[]; editable: boolean; extra?: React.ReactNode }) {
  const materials = useAll<Material>('materials')
  const colours = useAll('colours')
  const sizes = useAll('sizes')
  const [rows, setRows] = useState<Draft[]>(() => lines.map(toDraft))
  const [added, setAdded] = useState<number | null>(null)

  const set = (key: number, field: keyof Draft, value: string) => setRows((all) => all.map((r) => (r.key === key ? { ...r, [field]: value } : r)))
  const add = () => {
    const row: Draft = { key: nextKey++, material_id: '', colour_id: '', size_id: '', consumption: '', wastage_percent: '', notes: '' }
    setRows((all) => [...all, row])
    setAdded(row.key)
  }

  const save = useSave(
    () =>
      api.request('PUT', `${endpoint}/bom` as never, {
        body: {
          lines: rows.map((r) => ({
            material_id: r.material_id || null,
            colour_id: r.colour_id || null,
            size_id: r.size_id || null,
            consumption: r.consumption || null,
            wastage_percent: r.wastage_percent || null,
            notes: r.notes || null,
          })),
        } as never,
      }),
    'Bill of materials saved',
  )

  const name = (list: Coded[], id: number | null) => (id === null ? 'All' : (list.find((x) => x.id === id)?.name ?? id))

  if (!editable) {
    return (
      <Section title="Bill of materials" actions={extra}>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr>
                {['Material', 'Colour', 'Size', 'Per piece', 'Wastage %', 'Notes'].map((h) => (
                  <th key={h} className={th}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {lines.map((l) => (
                <tr key={`${l.material_id}:${l.colour_id}:${l.size_id}`} className="border-t border-line">
                  <td className={td}>
                    {l.material_code} - {l.material_name}
                  </td>
                  <td className={td}>{name(colours, l.colour_id)}</td>
                  <td className={td}>{name(sizes, l.size_id)}</td>
                  <td className={td}>
                    {trimDecimal(l.consumption)} {l.unit_code}
                  </td>
                  <td className={td}>{trimDecimal(l.wastage_percent)}</td>
                  <td className={td}>{l.notes}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {lines.length === 0 && <p className="text-ink-muted">No materials yet.</p>}
      </Section>
    )
  }

  const select = (row: Draft, field: 'colour_id' | 'size_id', label: string, list: Coded[]) => (
    <select className="field" aria-label={label} value={row[field]} onChange={(e) => set(row.key, field, e.target.value)}>
      <option value="">All</option>
      {list.map((x) => (
        <option key={x.id} value={x.id}>
          {x.name}
        </option>
      ))}
    </select>
  )

  return (
    <Section title="Bill of materials" actions={extra}>
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="overflow-x-auto">
          <table className="w-full min-w-3xl">
            <thead>
              <tr>
                {['Material', 'Colour', 'Size', 'Per piece', 'Wastage %', 'Notes', ''].map((h, i) => (
                  <th key={i} className={th}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {rows.map((row) => {
                const material = materials.find((m) => String(m.id) === row.material_id)

                return (
                  <tr key={row.key} className="border-t border-line">
                    <td className={`${td} min-w-52`}>
                      <select className="field" aria-label="Material" autoFocus={row.key === added} value={row.material_id} onChange={(e) => set(row.key, 'material_id', e.target.value)}>
                        <option value="">-</option>
                        {materials.map((m) => (
                          <option key={m.id} value={m.id}>
                            {m.code} - {m.name}
                          </option>
                        ))}
                      </select>
                    </td>
                    <td className={td}>{select(row, 'colour_id', 'Colour', colours)}</td>
                    <td className={td}>{select(row, 'size_id', 'Size', sizes)}</td>
                    <td className={td}>
                      <span className="flex items-center gap-1">
                        <input className="field w-24" inputMode="decimal" aria-label="Per piece" value={row.consumption} onChange={(e) => set(row.key, 'consumption', e.target.value)} />
                        <span className="text-ink-muted">{material?.unit_code}</span>
                      </span>
                    </td>
                    <td className={td}>
                      <input className="field w-20" inputMode="decimal" aria-label="Wastage %" placeholder={trimDecimal(material?.wastage_percent)} value={row.wastage_percent} onChange={(e) => set(row.key, 'wastage_percent', e.target.value)} />
                    </td>
                    <td className={td}>
                      <input className="field" aria-label="Notes" value={row.notes} onChange={(e) => set(row.key, 'notes', e.target.value)} />
                    </td>
                    <td className={td}>
                      <IconButton variant="row-danger" icon="trash" label="Remove line" onClick={() => setRows((all) => all.filter((r) => r.key !== row.key))} />
                    </td>
                  </tr>
                )
              })}
            </tbody>
          </table>
        </div>
        <div className="flex justify-between gap-2">
          <IconButton showText variant="secondary" icon="plus" label="Add material" onClick={add} />
          <IconButton showText type="submit" variant="primary" icon="save" label="Save materials" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}
