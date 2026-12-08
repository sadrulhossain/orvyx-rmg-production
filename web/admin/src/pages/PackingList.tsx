import { Link } from 'react-router'
import { useData } from '../components/floor/shared'
import { Section, td, th } from '../components/orders/shared'

interface Row {
  id: number
  number: string
  status: string
  style_code: string
  delivery_date: string
  ordered: number
  packed: number
  shipped: number
}

const STATUS: Record<string, string> = { in_production: 'In production', packed: 'Packed', delivered: 'Delivered' }

export function PackingListPage() {
  const orders = useData<Row[]>(['packing-orders'], '/v1/packing/orders')

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Packing and delivery</h1>
      {orders.isError && (
        <p role="alert" className="text-danger">
          Could not load the orders.
        </p>
      )}
      <Section title="Orders">
        {orders.data?.length === 0 ? (
          <p className="text-ink-muted">No orders in production yet.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['Order', 'Style', 'Due', 'Ordered', 'Packed', 'Shipped', 'Status'].map((h) => (
                    <th key={h} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {orders.data?.map((o) => (
                  <tr key={o.id} className="border-t border-line">
                    <td className={td}>
                      <Link to={`/packing/${o.id}`} className="underline">
                        {o.number}
                      </Link>
                    </td>
                    <td className={td}>{o.style_code}</td>
                    <td className={td}>{o.delivery_date}</td>
                    <td className={td}>{o.ordered}</td>
                    <td className={td}>{o.packed}</td>
                    <td className={td}>{o.shipped}</td>
                    <td className={td}>{STATUS[o.status] ?? o.status}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>
    </section>
  )
}
