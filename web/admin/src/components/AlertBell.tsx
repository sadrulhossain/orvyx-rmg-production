import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Icon } from './Icon'

interface Alerts {
  unread: number
  alerts: { id: number; message: string; path: string; read: boolean }[]
}

/** The user's alerts in the top bar. Opening the list marks them read. */
export function AlertBell() {
  const allowed = useAuth((s) => s.can('notifications.view'))
  const client = useQueryClient()
  const [open, setOpen] = useState(false)
  const query = useQuery({
    queryKey: ['alerts'],
    enabled: allowed,
    refetchInterval: 60_000,
    queryFn: async () => ((await api.request('GET', '/v1/alerts' as never)) as { data: Alerts }).data,
  })
  const read = useMutation({
    mutationFn: () => api.request('POST', '/v1/alerts/read' as never),
    onSuccess: () => client.invalidateQueries({ queryKey: ['alerts'] }),
  })

  if (!allowed) return null

  const unread = query.data?.unread ?? 0
  const toggle = () => {
    if (open && unread > 0) read.mutate()
    setOpen(!open)
  }

  return (
    <div className="relative" onKeyDown={(e) => e.key === 'Escape' && open && toggle()}>
      <button type="button" className="btn btn-ghost !px-2" aria-expanded={open} aria-label={`Alerts, ${unread} unread`} onClick={toggle}>
        <Icon name="bell" className="size-5" />
        {unread > 0 && <span className="chip">{unread}</span>}
      </button>
      {open && (
        <div className="card absolute right-0 z-30 mt-2 max-h-96 w-80 overflow-y-auto p-1 shadow-lg">
          {query.data?.alerts.length === 0 && <p className="px-3 py-2 text-ink-muted">No alerts.</p>}
          {query.data?.alerts.map((a) => (
            <Link key={a.id} to={a.path} onClick={toggle} className={`block rounded-lg px-3 py-2 hover:bg-primary-50 ${a.read ? 'text-ink-muted' : 'font-semibold'}`}>
              {a.message}
            </Link>
          ))}
        </div>
      )}
    </div>
  )
}
