import { Link, useParams } from 'react-router'
import { useData } from '../components/floor/shared'
import { IconButton } from '../components/IconButton'
import { BreakdownTable } from '../components/quotations/Breakdown'
import { useBranding } from '../lib/branding'
import { money, type Quotation } from '../lib/quotations'

/** The buyer's copy: prices and quantities only, never costs or profit. Always black on white. */
export function QuotationPrintPage() {
  const { id } = useParams()
  const factory = useBranding()?.site_name
  const query = useData<Quotation>(['quotation', 'document', id ?? ''], `/v1/quotations/${id}`)
  const q = query.data

  return (
    <main className="min-h-screen bg-white p-6 text-sm text-black print:p-0">
      <div className="mb-4 flex items-center gap-3 print:hidden">
        <Link to={`/quotations/${id}`} className="underline">
          Back to the quotation
        </Link>
        <IconButton showText variant="primary" icon="file-text" label="Print" onClick={() => window.print()} />
      </div>
      {query.isError && <p role="alert">Could not load the quotation.</p>}
      {q && (
        <article className="space-y-4">
          <header>
            <p className="text-lg font-bold">{factory}</p>
            <h1 className="text-xl font-bold">Quotation {q.number}</h1>
          </header>
          <dl className="grid grid-cols-[max-content_1fr] gap-x-4">
            <dt>Buyer</dt>
            <dd>{q.buyer_name}</dd>
            <dt>Style</dt>
            <dd>
              {q.style_code} - {q.style_name}
            </dd>
            <dt>Quantity</dt>
            <dd>{q.order_quantity} pieces</dd>
            <dt>Price per batch of 12</dt>
            <dd>
              {money(q.totals.quoted_batch_price)} {q.currency}
            </dd>
            <dt>Price per piece</dt>
            <dd>
              {money(q.totals.quoted_unit_price)} {q.currency}
            </dd>
            <dt className="font-bold">Total</dt>
            <dd className="font-bold">
              {money(q.totals.order_value)} {q.currency}
            </dd>
          </dl>
          <BreakdownTable rows={q.breakdown} cell="border border-black px-2 py-1 text-left" />
        </article>
      )}
    </main>
  )
}
