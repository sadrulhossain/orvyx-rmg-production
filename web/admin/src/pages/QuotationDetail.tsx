import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Modal } from '../components/ConfirmDialog'
import { CrudForm, type Row } from '../components/CrudPage'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useReload, useSave } from '../components/orders/shared'
import { BreakdownTable } from '../components/quotations/Breakdown'
import { SheetEditor } from '../components/quotations/SheetEditor'
import { money, type Quotation, type Totals } from '../lib/quotations'
import { quotationConfig } from '../quotations'
import { QuotationSuggestion } from '../components/orders/Suggestions'

const TOTALS: [keyof Totals, string][] = [
  ['goods', 'Goods, per batch'],
  ['manufacturing', 'Cost of manufacturing, per batch'],
  ['profit', 'Profit, per batch'],
  ['batch_price', 'Batch price'],
  ['unit_price', 'Unit price'],
  ['quoted_batch_price', 'Quoted batch price (rounded)'],
  ['quoted_unit_price', 'Quoted unit price (rounded)'],
  ['order_value', 'Order value'],
]

export function QuotationDetailPage() {
  const { id } = useParams()
  const can = useAuth((s) => s.can)
  const reload = useReload()
  const [editing, setEditing] = useState(false)
  const [confirming, setConfirming] = useState(false)
  const [order, setOrder] = useState({ number: '', buyer_po: '', order_date: '', delivery_date: '' })
  const query = useQuery({
    queryKey: ['quotation', id],
    queryFn: async () => ((await api.request('GET', `/v1/quotations/${id}` as never)) as { data: Quotation }).data,
  })
  const refresh = () => {
    void reload()
    void query.refetch()
  }
  const confirm = useSave(
    () => api.request('POST', `/v1/quotations/${id}/confirm` as never, { body: { ...order, buyer_po: order.buyer_po || null } as never }),
    'Order created',
    () => {
      setConfirming(false)
      void query.refetch()
    },
  )

  if (query.isError) return <p role="alert" className="text-danger">Could not load the quotation.</p>
  const q = query.data
  if (!q) return <p className="text-ink-muted">Loading...</p>

  const draft = q.status === 'draft'
  const editable = draft && can('quotations.update')
  const inBdt = q.currency !== 'BDT'
  const field = (name: keyof typeof order, label: string, type = 'text') => (
    <label className="block">
      <span className="block text-sm text-ink-muted">{label}</span>
      <input className="field w-full" type={type} aria-label={label} value={order[name]} onChange={(e) => setOrder((o) => ({ ...o, [name]: e.target.value }))} />
    </label>
  )

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <Link to="/quotations" className="text-sm text-ink-muted hover:text-ink">
            Quotations
          </Link>
          <h1 className="text-2xl font-semibold">
            {q.number} <span className="rounded-lg bg-primary-50 px-2 py-0.5 align-middle text-sm text-primary-700">{q.status_label}</span>
          </h1>
          <p className="text-ink-muted">
            {q.buyer_name}, style {q.style_code}, {q.order_quantity} pieces ({q.batches} batches) in {q.production_days} production days
          </p>
          {q.order_id && can('orders.view') && (
            <Link to={`/orders/${q.order_id}`} className="underline">
              Order {q.order_number}
            </Link>
          )}
        </div>
        <div className="flex flex-wrap gap-2">
          <Link to={`/quotations/${q.id}/print`} className="btn btn-secondary">
            Print
          </Link>
          {editable && <IconButton showText variant="secondary" icon="pencil" label="Edit quotation" onClick={() => setEditing(true)} />}
          {editable && can('orders.create') && <IconButton showText variant="primary" icon="check" label="Confirm as order" onClick={() => setConfirming(true)} />}
        </div>
      </header>

      <Section title="Price">
        <div className="overflow-x-auto">
          <table>
            <thead>
              <tr>
                <th className={th} />
                <th className={th}>{q.currency}</th>
                {inBdt && <th className={th}>BDT</th>}
              </tr>
            </thead>
            <tbody>
              {TOTALS.map(([key, label]) => (
                <tr key={key}>
                  <th className={th}>{label}</th>
                  <td className={td}>{money(q.totals[key])}</td>
                  {inBdt && <td className={td}>{money(q.totals_bdt[key])}</td>}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <p className="text-ink-muted">
          {q.lines_needed === null
            ? 'Enter a normal rate to see the lines needed.'
            : `Lines needed: ${q.lines_needed} = ${q.order_quantity} / (${q.production_days} days x ${q.hours} hours x ${q.normal_rate} an hour).`}
          {q.capacity !== null && ` ${q.lines_required} lines give ${q.capacity} pieces.`}
        </p>
        <QuotationSuggestion quotationId={q.id} />
      </Section>

      <SheetEditor key={JSON.stringify([q.goods, q.lumps, q.costs, q.colours, q.size_ratio, q.profit_amount, q.profit_percent, editable])} quotation={q} editable={editable} />

      <Section title="Breakdown">
        <BreakdownTable rows={q.breakdown} cell={`${td} border border-line text-left`} />
      </Section>

      <Modal size="xl" open={editing} title="Edit quotation" onClose={() => setEditing(false)}>
        {editing && (
          <CrudForm
            config={quotationConfig}
            row={q as unknown as Row}
            onDone={() => {
              setEditing(false)
              refresh()
            }}
            onCancel={() => setEditing(false)}
          />
        )}
      </Modal>
      <Modal open={confirming} title="Confirm as order" onClose={() => setConfirming(false)}>
        <form
          className="space-y-3"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            confirm.mutate()
          }}
        >
          <p>
            The order gets the price of {money(q.totals.quoted_unit_price)} {q.currency} a piece and {q.production_days} production days. Neither can be changed afterwards. Save the cost sheet first.
          </p>
          {field('number', 'Order number')}
          {field('buyer_po', 'Buyer PO')}
          {field('order_date', 'Order date', 'date')}
          {field('delivery_date', 'Delivery date', 'date')}
          <IconButton showText type="submit" variant="primary" icon="check" label="Create order" disabled={confirm.isPending} />
        </form>
      </Modal>
    </section>
  )
}
