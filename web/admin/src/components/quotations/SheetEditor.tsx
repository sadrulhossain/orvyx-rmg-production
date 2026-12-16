import { useState } from 'react'
import { api } from '../../api'
import { money, trim, type GoodsLine, type Quotation } from '../../lib/quotations'
import { IconButton } from '../IconButton'
import { Section, td, th, useAll, useSave } from '../orders/shared'

/** The cost sheet of one batch, the profit and the breakdown, saved together. */
export function SheetEditor({ quotation, editable }: { quotation: Quotation; editable: boolean }) {
  const colours = useAll('colours')
  const sizes = useAll('sizes')
  const url = `/v1/quotations/${quotation.id}`
  const [goods, setGoods] = useState<GoodsLine[]>(() => quotation.goods.map((g) => ({ ...g, quantity: trim(g.quantity), unit_price: trim(g.unit_price) })))
  const [lumps, setLumps] = useState(() => quotation.lumps.map((l) => ({ ...l, amount: trim(l.amount) })))
  const [costs, setCosts] = useState<Record<string, string>>(() => Object.fromEntries(quotation.costs.map((c) => [c.key, trim(c.amount)])))
  const [profitType, setProfitType] = useState(quotation.profit_percent !== null ? 'percent' : 'amount')
  const [profit, setProfit] = useState(quotation.profit_percent ?? (quotation.profit_amount === null ? '' : trim(quotation.profit_amount)))
  const [chosen, setChosen] = useState(() => quotation.colours.map((c) => ({ colour_id: c.colour_id, quantity: c.quantity === null ? '' : String(c.quantity) })))
  const [ratio, setRatio] = useState<Record<number, string>>(() => Object.fromEntries(quotation.size_ratio.map((r) => [r.size_id, String(r.pieces)])))

  const pieces = Object.values(ratio).reduce((sum, v) => sum + (Number(v) || 0), 0)
  const setLine = (i: number, patch: Partial<GoodsLine>) => setGoods((all) => all.map((g, n) => (n === i ? { ...g, ...patch } : g)))
  const setLump = (i: number, patch: Partial<{ description: string; amount: string }>) => setLumps((all) => all.map((l, n) => (n === i ? { ...l, ...patch } : l)))

  const save = useSave(
    () =>
      api.request('PUT', `${url}/sheet` as never, {
        body: {
          goods: goods.map((g) => ({ material_id: g.material_id, description: g.description, unit_label: g.unit_label || null, quantity: g.quantity, unit_price: g.unit_price || '0' })),
          lumps: lumps.map((l) => ({ description: l.description, amount: l.amount || '0' })),
          costs: Object.fromEntries(Object.entries(costs).map(([k, v]) => [k, v || '0'])),
          profit_amount: profitType === 'amount' && profit !== '' ? profit : null,
          profit_percent: profitType === 'percent' && profit !== '' ? profit : null,
          colours: chosen.map((c) => ({ colour_id: c.colour_id, quantity: c.quantity === '' ? null : Number(c.quantity) })),
          size_ratio: Object.entries(ratio).filter(([, v]) => Number(v) > 0).map(([size_id, v]) => ({ size_id: Number(size_id), pieces: Number(v) })),
        } as never,
      }),
    'Cost sheet saved',
  )
  const copy = useSave(() => api.request('POST', `${url}/bom/copy` as never), 'Copied from the style')
  const defaults = useSave(() => api.request('PUT', `${url}/cost-defaults` as never), 'Saved as defaults')

  const number = (label: string, value: string, onChange: (v: string) => void) => (
    <input className="field w-28" inputMode="decimal" aria-label={label} value={value} readOnly={!editable} onChange={(e) => onChange(e.target.value)} />
  )

  return (
    <form
      className="space-y-4"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        if (editable) save.mutate()
      }}
    >
      <Section
        title="Goods, per batch"
        actions={editable && <IconButton showText variant="secondary" icon="layers" label="Copy from style" disabled={copy.isPending} onClick={() => copy.mutate()} />}
      >
        <div className="overflow-x-auto">
          <table>
            <thead>
              <tr>
                {['Item', 'Quantity', 'Unit', `Unit price (${quotation.currency})`, 'Total'].map((h) => (
                  <th key={h} className={th}>
                    {h}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {goods.map((g, i) => (
                <tr key={i}>
                  <td className={td}>
                    <input className="field min-w-48" aria-label={`Item ${i + 1}`} value={g.description} readOnly={!editable} onChange={(e) => setLine(i, { description: e.target.value })} />
                  </td>
                  <td className={td}>{number(`Quantity of ${g.description}`, g.quantity, (v) => setLine(i, { quantity: v }))}</td>
                  <td className={td}>
                    <input className="field w-20" aria-label={`Unit of ${g.description}`} value={g.unit_label ?? ''} readOnly={!editable} onChange={(e) => setLine(i, { unit_label: e.target.value })} />
                  </td>
                  <td className={td}>{number(`Unit price of ${g.description}`, g.unit_price, (v) => setLine(i, { unit_price: v }))}</td>
                  <td className={td}>{g.amount ? money(g.amount) : ''}</td>
                  {editable && (
                    <td className={td}>
                      <IconButton icon="x" label={`Remove ${g.description || 'line'}`} onClick={() => setGoods((all) => all.filter((_, n) => n !== i))} />
                    </td>
                  )}
                </tr>
              ))}
              {lumps.map((l, i) => (
                <tr key={`l${i}`}>
                  <td className={td}>
                    <input className="field min-w-48" aria-label={`Lump sum ${i + 1}`} value={l.description} readOnly={!editable} onChange={(e) => setLump(i, { description: e.target.value })} />
                  </td>
                  <td className={`${td} text-ink-muted`} colSpan={3}>
                    Lump sum
                  </td>
                  <td className={td}>{number(`Amount of ${l.description}`, l.amount, (v) => setLump(i, { amount: v }))}</td>
                  {editable && (
                    <td className={td}>
                      <IconButton icon="x" label={`Remove ${l.description || 'lump sum'}`} onClick={() => setLumps((all) => all.filter((_, n) => n !== i))} />
                    </td>
                  )}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        {editable && (
          <div className="flex flex-wrap gap-2">
            <IconButton showText variant="secondary" icon="plus" label="Add item" onClick={() => setGoods((all) => [...all, { material_id: null, description: '', unit_label: '', quantity: '1', unit_price: '' }])} />
            <IconButton showText variant="secondary" icon="plus" label="Add lump sum" onClick={() => setLumps((all) => [...all, { description: '', amount: '' }])} />
          </div>
        )}
      </Section>

      <Section
        title="Cost of manufacturing and profit, per batch"
        actions={editable && <IconButton showText variant="secondary" icon="save" label="Use saved cost heads as default" disabled={defaults.isPending} onClick={() => defaults.mutate()} />}
      >
        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
          {quotation.costs.map((c) => (
            <label key={c.key} className="block">
              <span className="block text-sm text-ink-muted">{c.label}</span>
              {number(c.label, costs[c.key] ?? '', (v) => setCosts((all) => ({ ...all, [c.key]: v })))}
            </label>
          ))}
        </div>
        <div className="flex flex-wrap items-end gap-2">
          <label className="block">
            <span className="block text-sm text-ink-muted">Profit as</span>
            <select className="field" aria-label="Profit as" value={profitType} disabled={!editable} onChange={(e) => setProfitType(e.target.value)}>
              <option value="amount">Amount ({quotation.currency})</option>
              <option value="percent">Percent</option>
            </select>
          </label>
          {number('Profit', profit, setProfit)}
        </div>
        <p className="text-sm text-ink-muted">Profit is lowered when lines are idle.</p>
      </Section>

      <Section title="Colours and size ratio">
        <fieldset className="flex flex-wrap gap-3">
          <legend className="text-sm text-ink-muted">Colours. Leave the quantities empty for equal shares.</legend>
          {colours.filter((c) => c.is_active || chosen.some((x) => x.colour_id === c.id)).map((c) => {
            const picked = chosen.find((x) => x.colour_id === c.id)

            return (
              <div key={c.id} className="flex items-center gap-1">
                <label className="flex items-center gap-1">
                  <input type="checkbox" checked={picked !== undefined} disabled={!editable} onChange={(e) => setChosen((all) => (e.target.checked ? [...all, { colour_id: c.id, quantity: '' }] : all.filter((x) => x.colour_id !== c.id)))} />
                  {c.name}
                </label>
                {picked && number(`Quantity of ${c.name}`, picked.quantity, (v) => setChosen((all) => all.map((x) => (x.colour_id === c.id ? { ...x, quantity: v } : x))))}
              </div>
            )
          })}
        </fieldset>
        <div className="flex flex-wrap items-end gap-2">
          {sizes.filter((s) => s.is_active || ratio[s.id]).map((s) => (
            <label key={s.id} className="block">
              <span className="block text-sm text-ink-muted">{s.code}</span>
              <input className="field w-16" inputMode="numeric" aria-label={`Ratio ${s.code}`} value={ratio[s.id] ?? ''} readOnly={!editable} onChange={(e) => setRatio((all) => ({ ...all, [s.id]: e.target.value }))} />
            </label>
          ))}
          <p className="pb-2 text-ink-muted">{pieces} pieces in a batch</p>
        </div>
      </Section>

      {editable && <IconButton showText type="submit" variant="primary" icon="save" label="Save cost sheet" disabled={save.isPending} />}
    </form>
  )
}
