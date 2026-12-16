import { useQuery } from '@tanstack/react-query'
import { Link, useParams, useSearchParams } from 'react-router'
import { api } from '../api'
import { IconButton } from '../components/IconButton'
import { qrPath } from '../lib/qr'

export interface BundleRow {
  id: number
  number: number
  code: string
  lay_number: number
  colour: string
  size: string
  shade_lot: string
  first_piece: number
  last_piece: number
  quantity: number
  replaced: number
}

/** Printable bundle tickets, outside the app shell so only the tickets reach the paper. Always black on white. */
export function TicketsPage() {
  const { id } = useParams()
  const [params] = useSearchParams()
  const lay = params.get('lay')
  const bundles = useQuery({
    queryKey: ['bundles', id, lay],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${id}/bundles` as never, { query: { lay_id: lay ?? undefined } as never })) as { data: BundleRow[] }).data,
  })

  return (
    <main className="min-h-screen bg-white p-4 text-black print:p-0">
      <div className="mb-4 flex items-center gap-3 print:hidden">
        <Link to={`/cutting/${id}`} className="underline">
          Back to cutting
        </Link>
        <IconButton showText variant="primary" icon="file-text" label="Print" onClick={() => window.print()} />
        <span>{bundles.data?.length ?? 0} tickets</span>
      </div>
      {bundles.isError && <p role="alert">Could not load the bundles.</p>}
      <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3 print:grid-cols-3">
        {bundles.data?.map((b) => {
          const qr = qrPath(b.code)

          return (
            <li key={b.id} className="flex break-inside-avoid items-center gap-2 border border-black p-2">
              <svg viewBox={`0 0 ${qr.size} ${qr.size}`} className="size-24 shrink-0" shapeRendering="crispEdges" role="img" aria-label={`QR code ${b.code}`}>
                <path d={qr.path} fill="#000" />
              </svg>
              <div className="min-w-0 text-sm leading-tight">
                <p className="text-lg font-bold">Bundle {b.number}</p>
                <p className="break-all">{b.code}</p>
                <p>
                  {b.colour}, size <strong>{b.size}</strong>
                </p>
                <p>
                  Shade {b.shade_lot}, <strong>{b.quantity} pcs</strong> (no. {b.first_piece}-{b.last_piece}), lay {b.lay_number}
                </p>
              </div>
            </li>
          )
        })}
      </ul>
    </main>
  )
}
