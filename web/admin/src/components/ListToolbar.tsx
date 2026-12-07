import { useQuery } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { fetchOptions } from '../lib/options'
import type { FieldOption } from './FormField'

export interface ListFilter {
  /** Query parameter sent to the list endpoint. */
  name: string
  label: string
  options?: FieldOption[]
  optionsFrom?: { endpoint: string; pluck?: string; map: (item: never) => FieldOption }
}

export const ACTIVE_FILTER: ListFilter = { name: 'is_active', label: 'Status', options: [{ value: 1, label: 'Active' }, { value: 0, label: 'Inactive' }] }

/** Search box and filter dropdowns above a table. The search is sent after a short pause in typing. */
export function ListToolbar({
  searchable,
  filters = [],
  values,
  onChange,
}: {
  searchable: boolean
  filters?: ListFilter[]
  values: Record<string, string>
  onChange: (name: string, value: string) => void
}) {
  const [term, setTerm] = useState(values.search ?? '')

  useEffect(() => {
    if (term === (values.search ?? '')) return
    const timer = setTimeout(() => onChange('search', term), 300)

    return () => clearTimeout(timer)
  }, [term, values.search, onChange])

  if (!searchable && filters.length === 0) return null

  return (
    <div className="flex flex-wrap items-center gap-2" role="search">
      {searchable && <input type="search" className="field max-w-xs" placeholder="Search" aria-label="Search" value={term} onChange={(e) => setTerm(e.target.value)} />}
      {filters.map((f) => (
        <FilterSelect key={f.name} filter={f} value={values[f.name] ?? ''} onChange={(v) => onChange(f.name, v)} />
      ))}
    </div>
  )
}

function FilterSelect({ filter, value, onChange }: { filter: ListFilter; value: string; onChange: (value: string) => void }) {
  const remote = filter.optionsFrom
  const fetched = useQuery({
    queryKey: ['options', remote?.endpoint, remote?.pluck],
    enabled: remote !== undefined,
    staleTime: 60_000,
    queryFn: async () => (await fetchOptions(remote!.endpoint, remote!.pluck)).map(remote!.map),
  })

  return (
    <select className="field w-auto" aria-label={filter.label} value={value} onChange={(e) => onChange(e.target.value)}>
      <option value="">{filter.label}: all</option>
      {(remote ? fetched.data : filter.options)?.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  )
}
