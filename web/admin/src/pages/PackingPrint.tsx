import { Link, useParams } from 'react-router'
import { useData } from '../components/floor/shared'
import { IconButton } from '../components/IconButton'
import { useBranding } from '../lib/branding'

interface Document {
  number: string
  order_id: number
  order_number: string
  buyer_po: string | null
  buyer_name: string
  style_code: string
  notes: string | null
  pieces: number
  cartons: { id: number; number: number; pieces: number; weight_kg: string | null; dimensions: string | null; rows: { colour: string; sizes: Record<string, number>; pieces: number }[] }[]
  delivery: { number: string; delivery_date: string; destination: string; vehicle: string | null; driver: string | null; notes: string | null } | null
}

/** A printable packing list or delivery note, outside the app shell. Always black on white. */
export function PackingPrintPage({ note = false }: { note?: boolean }) {
  const { id } = useParams()
  const factory = useBranding()?.site_name
  const query = useData<Document>(['cartons', 'document', id], `/v1/packing-lists/${id}`)
  const doc = query.data
  const delivery = doc?.delivery
  const sizes = [...new Set(doc?.cartons.flatMap((c) => c.rows.flatMap((r) => Object.keys(r.sizes))) ?? [])]
  const measured = doc?.cartons.some((c) => c.weight_kg || c.dimensions) ?? false
  const cell = 'border border-black px-2 py-1 text-left'

  return (
    <main className="min-h-screen bg-white p-6 text-sm text-black print:p-0">
      <div className="mb-4 flex items-center gap-3 print:hidden">
        {doc && (
          <Link to={`/packing/${doc.order_id}`} className="underline">
            Back to packing
          </Link>
        )}
        <IconButton showText variant="primary" icon="file-text" label="Print" onClick={() => window.print()} />
      </div>
      {query.isError && <p role="alert">Could not load the document.</p>}
      {doc && note && !delivery && <p role="alert">This packing list has not been dispatched.</p>}
      {doc && (!note || delivery) && (
        <article className="space-y-4">
          <header>
            <p className="text-lg font-bold">{factory}</p>
            <h1 className="text-xl font-bold">{note && delivery ? `Delivery note ${delivery.number}` : `Packing list ${doc.number}`}</h1>
          </header>
          <dl className="grid grid-cols-[max-content_1fr] gap-x-4">
            <dt>Buyer</dt>
            <dd>{doc.buyer_name}</dd>
            <dt>Order</dt>
            <dd>
              {doc.order_number}
              {doc.buyer_po && `, buyer PO ${doc.buyer_po}`}
            </dd>
            <dt>Style</dt>
            <dd>{doc.style_code}</dd>
            {note && delivery && (
              <>
                <dt>Date</dt>
                <dd>{delivery.delivery_date}</dd>
                <dt>Destination</dt>
                <dd>{delivery.destination}</dd>
                <dt>Vehicle</dt>
                <dd>{delivery.vehicle ?? '-'}</dd>
                <dt>Driver</dt>
                <dd>{delivery.driver ?? '-'}</dd>
                <dt>Packing list</dt>
                <dd>{doc.number}</dd>
              </>
            )}
          </dl>
          {note ? (
            <p className="text-base font-bold">{`${doc.cartons.length} cartons, ${doc.pieces} pieces`}</p>
          ) : (
            <table className="w-full border-collapse">
              <thead>
                <tr>
                  <th className={cell}>Carton</th>
                  <th className={cell}>Colour</th>
                  {sizes.map((s) => (
                    <th key={s} className={cell}>
                      {s}
                    </th>
                  ))}
                  <th className={cell}>Pieces</th>
                  {measured && <th className={cell}>Weight, size</th>}
                </tr>
              </thead>
              <tbody>
                {doc.cartons.map((c) =>
                  c.rows.map((r, i) => (
                    <tr key={`${c.id}:${r.colour}`} className="break-inside-avoid">
                      <td className={cell}>{i === 0 ? c.number : ''}</td>
                      <td className={cell}>{r.colour}</td>
                      {sizes.map((s) => (
                        <td key={s} className={cell}>
                          {r.sizes[s] ?? ''}
                        </td>
                      ))}
                      <td className={cell}>{r.pieces}</td>
                      {measured && <td className={cell}>{i === 0 ? [c.weight_kg && `${Number(c.weight_kg)} kg`, c.dimensions].filter(Boolean).join(', ') : ''}</td>}
                    </tr>
                  )),
                )}
                <tr className="font-bold">
                  <td className={cell}>{doc.cartons.length}</td>
                  <td className={cell} colSpan={sizes.length + 1}>
                    Total
                  </td>
                  <td className={cell}>{doc.pieces}</td>
                  {measured && <td className={cell} />}
                </tr>
              </tbody>
            </table>
          )}
          {(note ? delivery?.notes : doc.notes) && <p>{note ? delivery?.notes : doc.notes}</p>}
          {note && (
            <div className="grid grid-cols-3 gap-8 pt-16">
              {['Dispatched by', 'Carried by', 'Received by'].map((who) => (
                <p key={who} className="border-t border-black pt-1">
                  {who}
                </p>
              ))}
            </div>
          )}
        </article>
      )}
    </main>
  )
}
