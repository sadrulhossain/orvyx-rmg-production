import { Link } from 'react-router'
import { useAuth } from '../auth/store'
import { useData } from '../components/floor/shared'
import { Section, td, th } from '../components/orders/shared'

interface Item {
  kind: string
  label: string
  urgent: boolean
  order_id: number
  order_number: string
  detail: string
  date: string
}

export function PlannerListPage() {
  const can = useAuth((s) => s.can)
  const items = useData<Item[]>(['planner-list'], '/v1/planner-list')

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Planner list</h1>
      {items.isError && (
        <p role="alert" className="text-danger">
          Could not load the list.
        </p>
      )}
      <Section title="To act on">
        {items.data?.length === 0 ? (
          <p className="text-ink-muted">Nothing needs attention.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['What', 'Order', 'Detail', 'Date'].map((h) => (
                    <th key={h} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {items.data?.map((item, i) => (
                  <tr key={i} className="border-t border-line">
                    <td className={`${td} ${item.urgent ? 'font-semibold text-danger' : ''}`}>{`${item.urgent ? 'Urgent: ' : ''}${item.label}`}</td>
                    <td className={td}>
                      {can('orders.view') ? (
                        <Link to={`/orders/${item.order_id}`} className="underline">
                          {item.order_number}
                        </Link>
                      ) : (
                        item.order_number
                      )}
                    </td>
                    <td className={td}>{item.detail}</td>
                    <td className={td}>{item.date}</td>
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
