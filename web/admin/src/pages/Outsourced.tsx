import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { ConfirmDialog, Modal } from '../components/ConfirmDialog'
import { body, digits, useData, useFloorOptions, type FloorOptions } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { today } from '../lib/orders'

interface Job {
  id: number
  order_number: string
  stage: string
  vendor: string
  quantity: number
  received: number
  rejected: number
  status: string
  status_label: string
  sent_date: string | null
  due_date: string | null
}

export function OutsourcedPage() {
  const can = useAuth((s) => s.can)
  const options = useFloorOptions()
  const jobs = useData<Job[]>(['outsourced'], '/v1/outsourced-jobs')
  const [receiving, setReceiving] = useState<Job | null>(null)
  const [removing, setRemoving] = useState<Job | null>(null)
  const send = useSave((id: number) => api.request('POST', `/v1/outsourced-jobs/${id}/send` as never, { body: { date: today() } as never }), 'Sent')
  const remove = useSave((id: number) => api.request('DELETE', `/v1/outsourced-jobs/${id}` as never), 'Deleted', () => setRemoving(null))

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Outsourced work</h1>
      {jobs.isError && (
        <p role="alert" className="text-danger">
          Could not load the jobs.
        </p>
      )}
      {options.data && can('outsourced_jobs.create') && <JobForm options={options.data} />}

      <Section title="Jobs">
        {jobs.data?.length === 0 ? (
          <p className="text-ink-muted">No outsourced jobs yet.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['Order', 'Stage', 'Vendor', 'Pieces', 'Back', 'Rejected', 'Sent', 'Due', 'Status', ''].map((h, i) => (
                    <th key={i} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {jobs.data?.map((j) => (
                  <tr key={j.id} className="border-t border-line">
                    <td className={td}>{j.order_number}</td>
                    <td className={td}>{j.stage}</td>
                    <td className={td}>{j.vendor}</td>
                    <td className={td}>{j.quantity}</td>
                    <td className={td}>{j.received}</td>
                    <td className={td}>{j.rejected}</td>
                    <td className={td}>{j.sent_date ?? '-'}</td>
                    <td className={`${td} ${j.due_date && j.status !== 'received' && j.due_date < today() ? 'text-danger' : ''}`}>{j.due_date ?? '-'}</td>
                    <td className={td}>{j.status_label}</td>
                    <td className={`${td} text-right whitespace-nowrap`}>
                      {can('outsourced_jobs.update') && j.status === 'draft' && <IconButton showText variant="primary" icon="check" label="Send" disabled={send.isPending} onClick={() => send.mutate(j.id)} />}
                      {can('outsourced_jobs.update') && (j.status === 'sent' || j.status === 'partly_received') && <IconButton showText variant="primary" icon="plus" label="Receive" onClick={() => setReceiving(j)} />}
                      {can('outsourced_jobs.delete') && <IconButton variant="row-danger" icon="trash" label={`Delete job ${j.id}`} onClick={() => setRemoving(j)} />}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>

      <Modal open={receiving !== null} title="Receive pieces" onClose={() => setReceiving(null)}>
        {receiving && <ReceiveForm job={receiving} onDone={() => setReceiving(null)} />}
      </Modal>
      <ConfirmDialog
        open={removing !== null}
        title="Delete job"
        message={`${removing?.vendor ?? ''}: everything counted from this job is taken back.`}
        confirmLabel="Delete"
        danger
        busy={remove.isPending}
        onConfirm={() => removing && remove.mutate(removing.id)}
        onCancel={() => setRemoving(null)}
      />
    </section>
  )
}

function JobForm({ options }: { options: FloorOptions }) {
  const empty = { order_id: '', stage_key: '', vendor: '', quantity: '', due_date: '' }
  const [values, setValues] = useState(empty)
  const change = (next: Partial<typeof empty>) => setValues((v) => ({ ...v, ...next }))
  const orders = options.orders.filter((o) => o.stages.some((s) => s.outsourced))
  const order = orders.find((o) => String(o.id) === values.order_id)
  const save = useSave(() => api.request('POST', '/v1/outsourced-jobs' as never, { body: body(values) }), 'Job added', () => setValues(empty))

  return (
    <Section title="New job">
      {orders.length === 0 && <p className="text-ink-muted">No open order has a stage marked as done outside. Mark it on the order's stages.</p>}
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-5">
          <FormField label="Order" name="order_id" type="select" required value={values.order_id} options={orders.map((o) => ({ value: o.id, label: `${o.number} (${o.style_code})` }))} onChange={(v) => change({ order_id: String(v), stage_key: '' })} />
          <FormField label="Stage" name="stage_key" type="select" required value={values.stage_key} options={order?.stages.filter((s) => s.outsourced).map((s) => ({ value: s.key, label: s.label }))} onChange={(v) => change({ stage_key: String(v) })} />
          <FormField label="Vendor" name="vendor" required value={values.vendor} onChange={(v) => change({ vendor: String(v) })} />
          <FormField label="Pieces" name="quantity" required value={values.quantity} onChange={(v) => change({ quantity: digits(v) })} />
          <FormField label="Due back" name="due_date" type="date" value={values.due_date} onChange={(v) => change({ due_date: String(v) })} />
        </div>
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="plus" label="Add job" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}

function ReceiveForm({ job, onDone }: { job: Job; onDone: () => void }) {
  const outstanding = job.quantity - job.received - job.rejected
  const [values, setValues] = useState({ date: today(), received: String(outstanding), rejected: '' })
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const save = useSave(() => api.request('POST', `/v1/outsourced-jobs/${job.id}/receive` as never, { body: body(values) }), 'Received', onDone)

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <p className="text-ink-muted">{`${outstanding} pieces are still with ${job.vendor}.`}</p>
      <FormField label="Date" name="date" type="date" value={values.date} onChange={(v) => change({ date: String(v) })} />
      <FormField label="Good pieces" name="received" value={values.received} onChange={(v) => change({ received: digits(v) })} />
      <FormField label="Rejected pieces" name="rejected" value={values.rejected} onChange={(v) => change({ rejected: digits(v) })} />
      <div className="flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onDone} />
        <IconButton showText type="submit" variant="primary" icon="check" label="Save" disabled={save.isPending} />
      </div>
    </form>
  )
}
