import { useQuery } from '@tanstack/react-query'
import { api } from '../../api'
import { useAuth } from '../../auth/store'
import { trimDecimal, type Order } from '../../lib/orders'
import { Section, td, th, useSave } from './shared'

interface OrderStage {
  id: number
  key: string
  label: string
  optional: boolean
  outsourceable: boolean
  enabled: boolean
  outsourced: boolean
  smv: string | null
  loaded: number
}

/** The order's own copy of its process template, taken when it was planned. */
export function Stages({ order }: { order: Order }) {
  const editable = useAuth((s) => s.can)('order_plans.update') && ['planned', 'in_production'].includes(order.status)
  const stages = useQuery({
    queryKey: ['stages', order.id, order.status],
    queryFn: async () => ((await api.request('GET', `/v1/orders/${order.id}/stages` as never)) as { data: OrderStage[] }).data,
  }).data
  const change = useSave(({ id, body }: { id: number; body: Record<string, boolean> }) => api.request('PATCH' as never, `/v1/orders/${order.id}/stages/${id}` as never, { body: body as never }), 'Stage updated')

  if (!stages || stages.length === 0) return null

  return (
    <Section title="Process stages">
      <table className="w-full">
        <thead>
          <tr>
            {['Stage', 'Standard minutes', 'Loaded on lines', 'In use', 'Done outside'].map((h) => (
              <th key={h} className={th}>
                {h}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {stages.map((s) => (
            <tr key={s.id} className={`border-t border-line ${s.enabled ? '' : 'text-ink-muted'}`}>
              <td className={td}>{s.label}</td>
              <td className={td}>{s.smv ? trimDecimal(s.smv) : '-'}</td>
              <td className={td}>{s.loaded > 0 ? `${s.loaded} / ${order.quantity}` : '-'}</td>
              <td className={td}>
                <input type="checkbox" aria-label={`${s.label} in use`} checked={s.enabled} disabled={!editable || !s.optional || change.isPending} onChange={(e) => change.mutate({ id: s.id, body: { enabled: e.target.checked } })} />
              </td>
              <td className={td}>
                <input type="checkbox" aria-label={`${s.label} done outside`} checked={s.outsourced} disabled={!editable || !s.outsourceable || change.isPending} onChange={(e) => change.mutate({ id: s.id, body: { outsourced: e.target.checked } })} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </Section>
  )
}
