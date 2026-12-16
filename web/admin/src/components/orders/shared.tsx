import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useId, type ReactNode } from 'react'
import { ApiError } from '@orvyx/api-client'
import { api } from '../../api'
import type { Catalogs } from '../../lib/orders'
import { toast } from '../Toast'

export function useCatalogs() {
  return useQuery({
    queryKey: ['catalogs', 'orders'],
    staleTime: 5 * 60_000,
    queryFn: async () => ((await api.request('GET', '/v1/catalogs/orders' as never)) as { data: Catalogs }).data,
  }).data
}

export interface Coded {
  id: number
  code: string
  name: string
  is_active: boolean
}

/** A whole master data list, for dropdowns and grid headers. */
export function useAll<T = Coded>(path: string): T[] {
  return (
    useQuery({
      queryKey: ['all', path],
      staleTime: 60_000,
      queryFn: async () => ((await api.request('GET', `/v1/${path}?all=1` as never)) as { data: T[] }).data,
    }).data ?? []
  )
}

/** What a refused save said: the first message of each field. */
export function messages(error: unknown): string {
  if (error instanceof ApiError && error.details) return [...new Set(Object.values(error.details).map((m) => m[0]))].join(' ')
  if (error instanceof ApiError && error.status === 403) return 'You are not allowed to do that.'

  return 'Could not save.'
}

/** Reloads every order, style and plan view, since one change can move several. */
export function useReload() {
  const client = useQueryClient()

  return () => client.invalidateQueries({ predicate: (q) => ['order', 'quotation', 'suggestions', 'planner-values', 'stations', 'station', 'style', 'plan', 'batches', 'shortages', 'crud', 'options', 'stages', 'breakdown', 'process-templates', 'line-board', 'line-setup', 'hourly', 'hourly-choices', 'hourly-daily', 'line-plans', 'cutting', 'cutting-orders', 'bundles', 'all', 'floor-options', 'floor-hours', 'floor-orders', 'progress', 'quality', 'outsourced', 'inspections', 'line-staff', 'packing-orders', 'cartons', 'live', 'planner-list', 'alerts', 'operators', 'reports'].includes(String(q.queryKey[0])) })
}

/** A write to the API, then a reload. */
export function useSave<T = void>(request: (input: T) => Promise<unknown>, done: string, onDone?: () => void) {
  const reload = useReload()

  return useMutation({
    mutationFn: request,
    onSuccess: async () => {
      toast.success(done)
      await reload()
      onDone?.()
    },
    onError: (error) => toast.error(messages(error)),
  })
}

export function Section({ title, actions, children }: { title: string; actions?: ReactNode; children: ReactNode }) {
  const id = useId()

  return (
    <section className="card space-y-3 p-4" aria-labelledby={id}>
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h2 id={id} className="text-lg font-semibold">
          {title}
        </h2>
        {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
      </header>
      {children}
    </section>
  )
}

export const th = 'px-2 py-1.5 text-left font-semibold text-ink-muted'
export const td = 'px-2 py-1.5'
