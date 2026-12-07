import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useCallback, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { DataTable, type Column } from '../components/DataTable'
import { IconButton } from '../components/IconButton'
import { ListToolbar } from '../components/ListToolbar'
import { trimDecimal } from '../lib/orders'

interface Shortage {
  id: number
  order_id: number
  order_number: string
  buyer_name: string
  material_code: string
  material_name: string
  unit_code: string
  required_quantity: string
  received_quantity: string
  shortage_quantity: string
  need_by: string
  overdue: boolean
}

interface ShortagePage {
  data: Shortage[]
  meta: { current_page: number; last_page: number; total: number }
}

export function ShortagesPage() {
  const canOpen = useAuth((s) => s.can)('orders.view')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const change = useCallback((_: string, value: string) => {
    setSearch(value)
    setPage(1)
  }, [])

  const list = useQuery({
    queryKey: ['shortages', search, page],
    placeholderData: keepPreviousData,
    queryFn: async () => (await api.request('GET', '/v1/shortages' as never, { query: { search: search || undefined, page } as never })) as ShortagePage,
  })

  const columns: Column<Shortage>[] = [
    { key: 'need_by', header: 'Needed by', render: (s) => <span className={s.overdue ? 'font-semibold text-danger' : ''}>{`${s.need_by}${s.overdue ? ' (late)' : ''}`}</span> },
    {
      key: 'order_number',
      header: 'Order',
      render: (s) =>
        canOpen ? (
          <Link to={`/orders/${s.order_id}`} className="underline">
            {s.order_number}
          </Link>
        ) : (
          s.order_number
        ),
    },
    { key: 'buyer_name', header: 'Buyer' },
    { key: 'material', header: 'Material', render: (s) => `${s.material_code} - ${s.material_name}` },
    { key: 'required_quantity', header: 'Required', render: (s) => `${trimDecimal(s.required_quantity)} ${s.unit_code}` },
    { key: 'received_quantity', header: 'Received', render: (s) => trimDecimal(s.received_quantity) },
    { key: 'shortage_quantity', header: 'Short', render: (s) => <strong>{trimDecimal(s.shortage_quantity)}</strong> },
  ]

  const meta = list.data?.meta

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Shortage list</h1>
      <ListToolbar searchable values={{ search }} onChange={change} />
      {list.isError ? (
        <p role="alert" className="text-danger">
          Could not load the shortage list.
        </p>
      ) : (
        <DataTable columns={columns} rows={list.data?.data ?? []} rowKey={(s) => s.id} loading={list.isPending} empty={search ? 'No matches.' : 'No shortages: every planned order has its material.'} />
      )}
      {meta && meta.last_page > 1 && (
        <nav className="flex items-center justify-end gap-3" aria-label="Pagination">
          <IconButton variant="secondary" icon="chevron-left" label="Previous" disabled={page <= 1} onClick={() => setPage(page - 1)} />
          <span className="text-ink-muted">
            {meta.current_page} / {meta.last_page}
          </span>
          <IconButton variant="secondary" icon="chevron-right" label="Next" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)} />
        </nav>
      )}
    </section>
  )
}
