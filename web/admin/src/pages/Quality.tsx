import { useRef, useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Modal } from '../components/ConfirmDialog'
import { body, ContextFields, digits, emptyContext, focusField, hourLabel, useData, useFloorOptions, type FloorOptions } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { pieceList } from '../lib/orders'

interface Entry {
  id: number
  hour: number
  order_number: string
  stage: string
  line_code: string
  bundle: number | null
  defect: string
  severity: string
  operator_ref: string | null
  quantity: number
  action: string
  reject_grade: string | null
}

interface Rework {
  id: number
  order_number: string
  line_code: string
  found_at: string
  send_to: string
  defect: string
  operator_ref: string | null
  quantity: number
}

const emptyDefect = () => ({ ...emptyContext(), piece_numbers: '', defect_code: '', operation_id: '', operator_ref: '', quantity: '1', action: 'rework', reject_grade: '' })

export function QualityPage() {
  const can = useAuth((s) => s.can)
  const options = useFloorOptions()
  const [values, setValues] = useState(emptyDefect)
  const [finishing, setFinishing] = useState<Rework | null>(null)
  const list = useData<{ entries: Entry[]; rework: Rework[] }>(['quality'], '/v1/quality', { date: values.work_date }, values.work_date !== '')
  const remove = useSave((id: number) => api.request('DELETE', `/v1/quality/defects/${id}` as never), 'Entry removed')

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Quality</h1>
      {(options.isError || list.isError) && (
        <p role="alert" className="text-danger">
          Could not load the quality record.
        </p>
      )}
      {options.data && can('quality.create') && <DefectForm options={options.data} values={values} setValues={setValues} />}

      <Section title="Open rework">
        {list.data?.rework.length === 0 && <p className="text-ink-muted">Nothing is out for rework.</p>}
        <ul className="divide-y divide-line">
          {list.data?.rework.map((job) => (
            <li key={job.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <p>
                <span className="font-semibold">{`${job.quantity} x ${job.defect}`}</span>
                <span className="text-ink-muted">{`, ${job.order_number}, line ${job.line_code}: found at ${job.found_at}, send to ${job.send_to}${job.operator_ref ? `, operator ${job.operator_ref}` : ''}`}</span>
              </p>
              {can('quality.create') && <IconButton showText variant="primary" icon="check" label="Came back" onClick={() => setFinishing(job)} />}
            </li>
          ))}
        </ul>
      </Section>

      <Section title={`Defects on ${values.work_date}`}>
        {list.data?.entries.length === 0 ? (
          <p className="text-ink-muted">Nothing recorded.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['Hour', 'Line', 'Order', 'Stage', 'Bundle', 'Defect', 'Severity', 'Operator', 'Pieces', 'Outcome', ''].map((h, i) => (
                    <th key={i} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {list.data?.entries.map((e) => (
                  <tr key={e.id} className="border-t border-line">
                    <td className={td}>{hourLabel(e.hour)}</td>
                    <td className={td}>{e.line_code}</td>
                    <td className={td}>{e.order_number}</td>
                    <td className={td}>{e.stage}</td>
                    <td className={td}>{e.bundle ?? '-'}</td>
                    <td className={td}>{e.defect}</td>
                    <td className={td}>{e.severity}</td>
                    <td className={td}>{e.operator_ref ?? '-'}</td>
                    <td className={td}>{e.quantity}</td>
                    <td className={td}>{`${e.action}${e.reject_grade ? ` (${e.reject_grade.toUpperCase()} grade)` : ''}`}</td>
                    <td className={`${td} text-right`}>{can('quality.delete') && <IconButton variant="row-danger" icon="trash" label={`Remove defect entry ${e.id}`} disabled={remove.isPending} onClick={() => remove.mutate(e.id)} />}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>

      <Modal open={finishing !== null} title="Rework came back" onClose={() => setFinishing(null)}>
        {finishing && options.data && <ReworkResult job={finishing} grades={options.data.reject_grades} onDone={() => setFinishing(null)} />}
      </Modal>
    </section>
  )
}

type Defect = ReturnType<typeof emptyDefect>

function DefectForm({ options, values, setValues }: { options: FloorOptions; values: Defect; setValues: (update: (v: Defect) => Defect) => void }) {
  const form = useRef<HTMLFormElement>(null)
  const change = (next: Partial<Defect>) => setValues((v) => ({ ...v, ...next }))
  const save = useSave(
    () => api.request('POST', '/v1/quality/defects' as never, { body: { ...(body(values) as object), piece_numbers: pieceList(values.piece_numbers) } as never }),
    'Defect recorded',
    () => {
      change({ bundle_code: '', defect_code: '', piece_numbers: '', quantity: '1' })
      focusField(form.current, 'bundle_code')
    },
  )

  return (
    <Section title="Record a defect">
      <form
        ref={form}
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-4">
          <ContextFields options={options} values={values} onChange={change} stages={(s) => s.type !== 'cutting'} />
          <FormField label="Defect" name="defect_code" type="select" required value={values.defect_code} options={options.defect_codes.map((d) => ({ value: d.code, label: d.name }))} onChange={(v) => change({ defect_code: String(v) })} />
          <FormField label="Operation" name="operation_id" type="select" value={values.operation_id} options={options.operations.map((o) => ({ value: o.id, label: `${o.code} - ${o.name}` }))} onChange={(v) => change({ operation_id: String(v) })} />
          <FormField label="Operator number" name="operator_ref" value={values.operator_ref} onChange={(v) => change({ operator_ref: String(v) })} />
          <FormField label="Pieces" name="quantity" required value={values.quantity} onChange={(v) => change({ quantity: digits(v) })} />
          <FormField label="Piece numbers (optional, with a bundle)" name="piece_numbers" value={values.piece_numbers} onChange={(v) => change({ piece_numbers: String(v) })} />
          <FormField label="Outcome" name="action" type="select" required value={values.action} options={options.actions} onChange={(v) => change({ action: String(v), reject_grade: '' })} />
          {values.action === 'rejected' && <FormField label="Reject grade" name="reject_grade" type="select" required value={values.reject_grade} options={options.reject_grades} onChange={(v) => change({ reject_grade: String(v) })} />}
        </div>
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="plus" label="Record defect" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}

function ReworkResult({ job, grades, onDone }: { job: Rework; grades: FloorOptions['reject_grades']; onDone: () => void }) {
  const [values, setValues] = useState({ passed: String(job.quantity), reject_grade: '', part: '', part_quantity: '' })
  const change = (next: Partial<typeof values>) => setValues((v) => ({ ...v, ...next }))
  const rejected = job.quantity - Number(values.passed || 0)
  const { work_date, hour } = emptyContext()
  const save = useSave(
    () =>
      api.request('POST', `/v1/rework-jobs/${job.id}/result` as never, {
        body: {
          passed: Number(values.passed || 0),
          rejected,
          reject_grade: rejected > 0 ? values.reject_grade : null,
          work_date,
          hour,
          parts: values.part ? [{ part: values.part, quantity: Number(values.part_quantity || 0) }] : [],
        } as never,
      }),
    'Rework recorded',
    onDone,
  )

  return (
    <form
      className="space-y-3"
      noValidate
      onSubmit={(e) => {
        e.preventDefault()
        save.mutate()
      }}
    >
      <p className="text-ink-muted">{`${job.quantity} pieces of ${job.order_number} were sent to ${job.send_to}.`}</p>
      <FormField label="Pieces now good" name="passed" value={values.passed} hint={`${Math.max(rejected, 0)} will be rejected.`} onChange={(v) => change({ passed: digits(v) })} />
      {rejected > 0 && <FormField label="Reject grade" name="reject_grade" type="select" value={values.reject_grade} options={grades} onChange={(v) => change({ reject_grade: String(v) })} />}
      <FormField label="Part replaced" name="part" value={values.part} hint="Only if a part was changed to save the garments." onChange={(v) => change({ part: String(v) })} />
      {values.part && <FormField label="Parts replaced" name="part_quantity" value={values.part_quantity} onChange={(v) => change({ part_quantity: digits(v) })} />}
      <div className="flex justify-end gap-2">
        <IconButton showText variant="secondary" icon="x" label="Cancel" onClick={onDone} />
        <IconButton showText type="submit" variant="primary" icon="check" label="Save" disabled={save.isPending} />
      </div>
    </form>
  )
}
