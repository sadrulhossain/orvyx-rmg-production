import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Modal } from '../components/ConfirmDialog'
import { body, digits, useData } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { today } from '../lib/orders'

interface Inspection {
  id: number
  order_number: string
  inspection_date: string
  lot_quantity: number
  sample_size: number
  accept_limit: number
  defective: number | null
  status: 'pending' | 'passed' | 'failed'
  status_label: string
}

export function InspectionsPage() {
  const can = useAuth((s) => s.can)
  const list = useData<Inspection[]>(['inspections'], '/v1/inspections')
  const [recording, setRecording] = useState<Inspection | null>(null)
  const reopen = useSave((id: number) => api.request('POST', `/v1/inspections/${id}/reopen` as never), 'Reopened')
  const remove = useSave((id: number) => api.request('DELETE', `/v1/inspections/${id}` as never), 'Deleted')

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Final inspections</h1>
      {list.isError && (
        <p role="alert" className="text-danger">
          Could not load the inspections.
        </p>
      )}
      {can('inspections.create') && <InspectionForm />}

      <Section title="Inspections">
        {list.data?.length === 0 ? (
          <p className="text-ink-muted">No inspections yet.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['Order', 'Date', 'Lot', 'Sample', 'Accept up to', 'Defective', 'Result', ''].map((h, i) => (
                    <th key={i} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {list.data?.map((i) => (
                  <tr key={i.id} className="border-t border-line">
                    <td className={td}>{i.order_number}</td>
                    <td className={td}>{i.inspection_date}</td>
                    <td className={td}>{i.lot_quantity}</td>
                    <td className={td}>{i.sample_size}</td>
                    <td className={td}>{i.accept_limit}</td>
                    <td className={td}>{i.defective ?? '-'}</td>
                    <td className={`${td} font-semibold ${i.status === 'failed' ? 'text-danger' : ''}`}>{i.status_label}</td>
                    <td className={`${td} text-right whitespace-nowrap`}>
                      {can('inspections.update') && i.status === 'pending' && <IconButton showText variant="primary" icon="check" label="Result" onClick={() => setRecording(i)} />}
                      {can('inspections.update') && i.status === 'failed' && <IconButton showText variant="secondary" icon="pencil" label="Inspect again" disabled={reopen.isPending} onClick={() => reopen.mutate(i.id)} />}
                      {can('inspections.delete') && i.status === 'pending' && <IconButton variant="row-danger" icon="trash" label={`Delete inspection of ${i.order_number}`} disabled={remove.isPending} onClick={() => remove.mutate(i.id)} />}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>

      <Modal open={recording !== null} title="Inspection result" onClose={() => setRecording(null)}>
        {recording && <ResultForm inspection={recording} onDone={() => setRecording(null)} />}
      </Modal>
    </section>
  )
}

function InspectionForm() {
  const empty = { order_id: '', inspection_date: today(), lot_quantity: '', sample_size: '', accept_limit: '' }
  const [values, setValues] = useState(empty)
  const change = (next: Partial<typeof empty>) => setValues((v) => ({ ...v, ...next }))
  // Orders in production; the inspector needs no access to the order screens.
  const orders = useData<{ id: number; number: string; ordered: number }[]>(['floor-orders'], '/v1/floor/orders')
  const save = useSave(() => api.request('POST', '/v1/inspections' as never, { body: body(values) }), 'Inspection opened', () => setValues(empty))

  return (
    <Section title="New inspection">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-5">
          <FormField label="Order" name="order_id" type="select" required value={values.order_id} options={orders.data?.map((o) => ({ value: o.id, label: o.number }))} onChange={(v) => change({ order_id: String(v), lot_quantity: String(orders.data?.find((o) => String(o.id) === v)?.ordered ?? '') })} />
          <FormField label="Date" name="inspection_date" type="date" required value={values.inspection_date} onChange={(v) => change({ inspection_date: String(v) })} />
          <FormField label="Lot size" name="lot_quantity" required value={values.lot_quantity} onChange={(v) => change({ lot_quantity: digits(v) })} />
          <FormField label="Sample size" name="sample_size" required value={values.sample_size} onChange={(v) => change({ sample_size: digits(v) })} />
          <FormField label="Defective allowed" name="accept_limit" required value={values.accept_limit} onChange={(v) => change({ accept_limit: digits(v) })} />
        </div>
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="plus" label="Open inspection" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}

function ResultForm({ inspection, onDone }: { inspection: Inspection; onDone: () => void }) {
  const [defective, setDefective] = useState('')
  const save = useSave(() => api.request('POST', `/v1/inspections/${inspection.id}/result` as never, { body: body({ defective }) }), 'Result recorded', onDone)

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <p className="text-ink-muted">{`${inspection.order_number}: ${inspection.sample_size} pieces sampled, up to ${inspection.accept_limit} defective passes.`}</p>
      <FormField label="Defective pieces found" name="defective" value={defective} onChange={(v) => setDefective(digits(v))} />
      <div className="flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onDone} />
        <IconButton showText type="submit" variant="primary" icon="check" label="Save" disabled={save.isPending} />
      </div>
    </form>
  )
}
