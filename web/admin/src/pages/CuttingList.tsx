import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { api } from '../api'
import { DataTable, type Column } from '../components/DataTable'

interface CuttingOrder {
  id: number
  number: string
  style_code: string
  cutting_start: string
  delivery_date: string
  ordered: number
  cut: number
}

export function CuttingListPage() {
  const list = useQuery({
    queryKey: ['cutting-orders'],
    queryFn: async () => ((await api.request('GET', '/v1/cutting/orders' as never)) as { data: CuttingOrder[] }).data,
  })

  const columns: Column<CuttingOrder>[] = [
    {
      key: 'number',
      header: 'Order',
      render: (o) => (
        <Link to={`/cutting/${o.id}`} className="underline">
          {o.number}
        </Link>
      ),
    },
    { key: 'style_code', header: 'Style' },
    { key: 'cutting_start', header: 'Cutting starts' },
    { key: 'delivery_date', header: 'Delivery' },
    { key: 'ordered', header: 'Ordered' },
    { key: 'cut', header: 'Cut' },
    { key: 'left', header: 'Still to cut', render: (o) => Math.max(o.ordered - o.cut, 0) },
  ]

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Cutting</h1>
      {list.isError ? (
        <p role="alert" className="text-danger">
          Could not load the orders.
        </p>
      ) : (
        <DataTable columns={columns} rows={list.data ?? []} rowKey={(o) => o.id} loading={list.isPending} empty="No planned orders to cut." />
      )}
    </section>
  )
}
