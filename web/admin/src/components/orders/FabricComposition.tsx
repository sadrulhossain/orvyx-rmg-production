import { useState } from 'react'
import { api } from '../../api'
import { IconButton } from '../IconButton'
import { Section, useSave } from './shared'

type Row = { fibre: string; percent: string }

/** The fibres of the buyer's fabric, for example 80 percent cotton and 20 percent polyester. Must add up to 100. */
export function FabricComposition({ styleId, rows: saved, editable }: { styleId: number; rows: { fibre: string; percent: number }[]; editable: boolean }) {
  const [rows, setRows] = useState<Row[]>(() => saved.map((r) => ({ fibre: r.fibre, percent: String(r.percent) })))
  const total = rows.reduce((sum, r) => sum + (Number(r.percent) || 0), 0)

  const save = useSave(
    () => api.request('PATCH' as never, `/v1/styles/${styleId}` as never, { body: { fabric_composition: rows.length === 0 ? null : rows.map((r) => ({ fibre: r.fibre, percent: Number(r.percent) })) } as never }),
    'Fabric composition saved',
  )
  const change = (i: number, field: keyof Row, value: string) => setRows((all) => all.map((r, j) => (j === i ? { ...r, [field]: value } : r)))

  if (!editable && rows.length === 0) return null

  return (
    <Section title="Fabric composition">
      <form
        className="space-y-2"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        {rows.map((r, i) => (
          <div key={i} className="flex items-center gap-2">
            <input className="field" aria-label="Fibre" disabled={!editable} value={r.fibre} onChange={(e) => change(i, 'fibre', e.target.value)} />
            <input className="field w-24" inputMode="decimal" aria-label="Percent" disabled={!editable} value={r.percent} onChange={(e) => change(i, 'percent', e.target.value)} />
            <span className="text-ink-muted">%</span>
            {editable && <IconButton variant="row-danger" icon="trash" label="Remove fibre" onClick={() => setRows((all) => all.filter((_, j) => j !== i))} />}
          </div>
        ))}
        {editable && (
          <div className="flex items-center justify-between gap-2">
            <IconButton showText variant="secondary" icon="plus" label="Add fibre" onClick={() => setRows((all) => [...all, { fibre: '', percent: '' }])} />
            <span className={total === 100 || rows.length === 0 ? 'text-ink-muted' : 'text-danger'}>Total {total}%</span>
            <IconButton showText type="submit" variant="primary" icon="save" label="Save composition" disabled={save.isPending} />
          </div>
        )}
      </form>
    </Section>
  )
}
