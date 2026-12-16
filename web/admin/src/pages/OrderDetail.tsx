import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { ConfirmDialog, Modal } from '../components/ConfirmDialog'
import { CrudForm, type Row } from '../components/CrudPage'
import { IconButton } from '../components/IconButton'
import { Approval } from '../components/orders/Approval'
import { BomEditor } from '../components/orders/BomEditor'
import { Documents } from '../components/orders/Documents'
import { LineSetupPlanner } from '../components/orders/LineSetupPlanner'
import { Packing } from '../components/orders/Packing'
import { Plan } from '../components/orders/Plan'
import { Quantities } from '../components/orders/Quantities'
import { SplitQuantities } from '../components/orders/SplitQuantities'
import { Stages } from '../components/orders/Stages'
import { useCatalogs, useReload, useSave } from '../components/orders/shared'
import { statusMoves, type Option, type Order } from '../lib/orders'
import { orderConfig } from '../orders'

export function OrderDetailPage() {
  const { id } = useParams()
  const can = useAuth((s) => s.can)
  const catalogs = useCatalogs()
  const [editing, setEditing] = useState(false)
  const [moving, setMoving] = useState<Option | null>(null)
  const query = useQuery({
    queryKey: ['order', id],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${id}` as never)) as { data: Order }).data,
  })

  const status = useSave((to: string) => api.request('PATCH' as never, `/v1/orders/${id}/status` as never, { body: { status: to } as never }), 'Status changed', () => setMoving(null))
  const copy = useSave(() => api.request('POST', `/v1/orders/${id}/bom/copy` as never), 'Copied from the style')
  const reload = useReload()
  const abnormal = useSave((value: boolean) => api.request('PATCH' as never, `/v1/orders/${id}/abnormal` as never, { body: { is_abnormal: value } as never }), 'Saved')

  if (query.isError) return <p role="alert" className="text-danger">Could not load the order.</p>
  const order = query.data
  if (!order) return <p className="text-ink-muted">Loading...</p>

  const canUpdate = can('orders.update')
  const open = !['closed', 'cancelled'].includes(order.status)
  const changeable = canUpdate && order.editable

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <Link to="/orders" className="text-sm text-ink-muted hover:text-ink">
            Orders
          </Link>
          <h1 className="text-2xl font-semibold">
            {order.number} <span className="rounded-lg bg-primary-50 px-2 py-0.5 align-middle text-sm text-primary-700">{order.status_label}</span>
          </h1>
          <p className="text-ink-muted">
            {order.buyer_name}, style{' '}
            <Link to={`/styles/${order.style_id}`} className="underline">
              {order.style_code}
            </Link>
            {order.buyer_po && `, PO ${order.buyer_po}`}, ordered {order.order_date}, delivery {order.delivery_date}, {order.quantity} pieces
          </p>
          {order.production_days !== null && (
            <p className="text-ink-muted">
              {order.unit_price !== null && `Price ${Number(order.unit_price).toFixed(2)} ${order.currency} a piece, `}
              {order.production_days} production days (fixed by the quotation)
            </p>
          )}
          {order.certification_codes.length > 0 && <p className="text-ink-muted">Certifications: {order.certification_codes.join(', ').toUpperCase()}</p>}
          {order.notes && <p>{order.notes}</p>}
        </div>
        <div className="flex flex-wrap gap-2">
          {can('cutting.view') && ['planned', 'in_production'].includes(order.status) && (
            <Link to={`/cutting/${order.id}`} className="btn btn-secondary">
              Cutting
            </Link>
          )}
          {canUpdate && open && <IconButton showText variant="secondary" icon="pencil" label="Edit order" onClick={() => setEditing(true)} />}
          {can('cartons.view') && ['in_production', 'packed', 'delivered'].includes(order.status) && (
            <Link to={`/packing/${order.id}`} className="btn btn-secondary">
              Packing
            </Link>
          )}
          {canUpdate && ['packed', 'delivered', 'closed'].includes(order.status) && (
            <IconButton showText variant="secondary" icon="shield" label={order.is_abnormal ? 'Mark as normal' : 'Mark as abnormal'} disabled={abnormal.isPending} onClick={() => abnormal.mutate(!order.is_abnormal)} />
          )}
          {statusMoves(catalogs, order.status, can).map((m) => (
            <IconButton key={m.value} showText variant={m.value === 'cancelled' ? 'secondary' : 'primary'} icon={m.value === 'cancelled' ? 'x' : 'check'} label={m.label} onClick={() => setMoving(m)} />
          ))}
        </div>
      </header>

      <Approval key={`a${order.approval_date}${order.approval_reference}${order.approved_by}`} order={order} editable={canUpdate && open} />
      {changeable && <SplitQuantities key={`s${JSON.stringify(order.size_ratio)}${order.quantity}`} order={order} />}
      <Quantities key={`q${JSON.stringify(order.lines)}${changeable}`} order={order} editable={changeable} />
      <BomEditor
        key={`b${JSON.stringify(order.bom_lines)}`}
        endpoint={`/v1/orders/${order.id}`}
        lines={order.bom_lines}
        editable={changeable}
        extra={changeable && <IconButton showText variant="secondary" icon="layers" label="Copy from style" disabled={copy.isPending} onClick={() => copy.mutate()} />}
      />
      <Packing key={`p${JSON.stringify(order.packing_rule)}`} order={order} editable={canUpdate && ['draft', 'confirmed', 'planned', 'in_production'].includes(order.status)} />
      {can('order_plans.view') && <Plan order={order} />}
      {can('line_plans.view') && ['confirmed', 'planned', 'in_production'].includes(order.status) && <LineSetupPlanner orderId={order.id} editable={can('line_plans.update')} />}
      <Stages order={order} />
      <Documents endpoint={`/v1/orders/${order.id}`} documents={order.documents} editable={canUpdate} />

      <Modal size="xl" open={editing} title="Edit order" onClose={() => setEditing(false)}>
        {editing && <CrudForm config={orderConfig} row={order as unknown as Row} onDone={() => {
          setEditing(false)
          void reload()
        }} onCancel={() => setEditing(false)} />}
      </Modal>
      <ConfirmDialog
        open={moving !== null}
        title={moving?.label ?? ''}
        message={moving?.value === 'cancelled' ? `Cancel order ${order.number}? A cancelled order cannot be reopened.` : `${moving?.label}: order ${order.number}?`}
        confirmLabel={moving?.label ?? 'Confirm'}
        danger={moving?.value === 'cancelled'}
        busy={status.isPending}
        onConfirm={() => moving && status.mutate(moving.value)}
        onCancel={() => setMoving(null)}
      />
    </section>
  )
}
