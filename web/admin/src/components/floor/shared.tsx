import { useQuery } from '@tanstack/react-query'
import { api } from '../../api'
import { today } from '../../lib/orders'
import { FormField } from '../FormField'

export interface FloorStage {
  key: string
  label: string
  type: string
  outsourced: boolean
}

export interface FloorOrder {
  id: number
  number: string
  style_code: string
  stages: FloorStage[]
}

export interface FloorOptions {
  lines: { id: number; code: string; name: string; stage_type: string }[]
  orders: FloorOrder[]
  defect_codes: { code: string; name: string; severity: string }[]
  operations: { id: number; code: string; name: string }[]
  actions: { value: string; label: string }[]
  reject_grades: { value: string; label: string }[]
}

/** A read of one of the floor views; `data` is the payload. */
export function useData<T>(key: unknown[], path: string, query?: Record<string, string>, enabled = true) {
  return useQuery({
    queryKey: [...key, query],
    enabled,
    queryFn: async () => ((await api.request('GET', path as never, { query: query as never })) as { data: T }).data,
  })
}

export const useFloorOptions = () => useData<FloorOptions>(['floor-options'], '/v1/floor/options')

export const hourLabel = (hour: number) => `${String(hour).padStart(2, '0')}:00`

export const HOURS = Array.from({ length: 24 }, (_, h) => ({ value: h, label: hourLabel(h) }))

export const digits = (value: unknown) => String(value).replace(/\D/g, '')

/** What every floor entry starts from: where and when the work is. */
export const emptyContext = () => ({ line_id: '', work_date: today(), hour: String(new Date().getHours()), bundle_code: '', order_id: '', stage_key: '' })

export type Context = ReturnType<typeof emptyContext>

/** Empty strings are left out, so the API reads them as not given. */
export const body = (values: object) => Object.fromEntries(Object.entries(values).filter(([, v]) => v !== '')) as never

/** Line, date, hour, ticket, order and stage. A scanned ticket picks its order. */
export function ContextFields<T extends Context>({ options, values, onChange, stages }: { options: FloorOptions; values: T; onChange: (change: Partial<Context>) => void; stages: (stage: FloorStage) => boolean }) {
  const order = options.orders.find((o) => String(o.id) === values.order_id)

  return (
    <>
      <FormField label="Line" name="line_id" type="select" required value={values.line_id} options={options.lines.map((l) => ({ value: l.id, label: `${l.code} - ${l.name}` }))} onChange={(v) => onChange({ line_id: String(v) })} />
      <FormField label="Date" name="work_date" type="date" required value={values.work_date} onChange={(v) => onChange({ work_date: String(v) })} />
      <FormField label="Hour" name="hour" type="select" required value={values.hour} options={HOURS} onChange={(v) => onChange({ hour: String(v) })} />
      <FormField
        label="Bundle ticket"
        name="bundle_code"
        value={values.bundle_code}
        hint="Scan or type; leave blank to count by the hour."
        onChange={(v) => {
          const code = String(v)
          const found = options.orders.find((o) => code.startsWith(`${o.number}#`))
          onChange({ bundle_code: code, ...(found && String(found.id) !== values.order_id ? { order_id: String(found.id), stage_key: '' } : {}) })
        }}
      />
      <FormField label="Order" name="order_id" type="select" required value={values.order_id} options={options.orders.map((o) => ({ value: o.id, label: `${o.number} (${o.style_code})` }))} onChange={(v) => onChange({ order_id: String(v), stage_key: '', bundle_code: '' })} />
      <FormField label="Stage" name="stage_key" type="select" required value={values.stage_key} options={order?.stages.filter(stages).map((s) => ({ value: s.key, label: s.label }))} onChange={(v) => onChange({ stage_key: String(v) })} />
    </>
  )
}

/** Moves the cursor back for the next entry. */
export const focusField = (form: HTMLFormElement | null, name: string) => form?.querySelector<HTMLInputElement>(`[name="${name}"]`)?.focus()
