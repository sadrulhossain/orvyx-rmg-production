import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'
import { today } from '../lib/orders'

interface Plan {
  id: number
  order_id: number
  order_number: string
  line_id: number
  line_code: string
  stage_key: string
  hourly_target: number
  efficiency_percent: string
  start_date: string
  end_date: string
}

interface Operation {
  id: number
  sequence: number
  name: string
  machine_type: string | null
  smv: string
  machines_required: number
  operators_required: number
  machines: { id: number; code: string; tag_number: string | null }[]
  operators: { id: number; code: string; name: string }[]
}

interface Layout {
  operations: Operation[]
  machines_required: number
  machines_assigned: number
  operators_required: number
  operators_assigned: number
  support: { helpers: number; quality_checkers: number; supervisors: number }
  complete: boolean
}

interface Board {
  default_efficiency_percent: number
  plans: Plan[]
  lines: { id: number; code: string; name: string; stage_type: string }[]
  orders: { id: number; number: string; delivery_date: string; stages: { key: string; label: string; type: string }[] }[]
  templates: { id: number; name: string; stage_key: string; hourly_target: number; efficiency_percent: string }[]
}

type Detail = Plan & { notes: string | null; layout: Layout }

const get = async <T,>(path: string) => ((await api.request('GET', path as never)) as { data: T }).data
const send = (method: 'POST' | 'PATCH' | 'DELETE', path: string, body?: unknown) => api.request(method, path as never, body === undefined ? undefined : ({ body } as never))
const digits = (v: unknown) => String(v).replace(/\D/g, '')

export function LineSetupPage() {
  const can = useAuth((s) => s.can)
  const [openId, setOpenId] = useState<number | null>(null)
  const board = useQuery({ queryKey: ['line-plans'], queryFn: () => get<Board>('/v1/line-plans') })

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Line setup</h1>

      {board.isError && (
        <p role="alert" className="text-danger">
          Could not load the line setups.
        </p>
      )}

      {board.data && can('line_plans.create') && <SetupForm board={board.data} onCreated={setOpenId} />}

      {board.data && (
        <Section title="Orders on lines">
          {board.data.plans.length === 0 ? (
            <p className="text-ink-muted">No order is set up on a line yet.</p>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full">
                <thead>
                  <tr>
                    {['Order', 'Line', 'Stage', 'Target per hour', 'From', 'To', ''].map((h, i) => (
                      <th key={i} className={th}>
                        {h}
                      </th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {board.data.plans.map((p) => (
                    <tr key={p.id} className={`border-t border-line ${p.id === openId ? 'bg-primary-50' : ''}`}>
                      <td className={td}>{p.order_number}</td>
                      <td className={td}>{p.line_code}</td>
                      <td className={td}>{p.stage_key}</td>
                      <td className={td}>{p.hourly_target}</td>
                      <td className={td}>{p.start_date}</td>
                      <td className={td}>{p.end_date}</td>
                      <td className={`${td} text-right`}>
                        <IconButton showText icon="list" label={p.id === openId ? 'Close layout' : `Open layout of ${p.order_number} on ${p.line_code}`} onClick={() => setOpenId(p.id === openId ? null : p.id)} />
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Section>
      )}

      {openId !== null && <PlanLayout key={openId} id={openId} onGone={() => setOpenId(null)} />}
    </section>
  )
}

function SetupForm({ board, onCreated }: { board: Board; onCreated: (id: number) => void }) {
  const empty = { order_id: '', stage_key: '', line_id: '', template_id: '', hourly_target: '', efficiency_percent: String(board.default_efficiency_percent), start_date: today(), end_date: today() }
  const [values, setValues] = useState(empty)
  const set = (name: keyof typeof empty, value: unknown) => setValues((v) => ({ ...v, [name]: String(value) }))

  const order = board.orders.find((o) => String(o.id) === values.order_id)
  const template = board.templates.find((t) => String(t.id) === values.template_id)
  const stage = order?.stages.find((s) => s.key === (template?.stage_key ?? values.stage_key))
  const lines = board.lines.filter((l) => !stage || l.stage_type === stage.type)

  const save = useSave(
    async () => {
      const body = Object.fromEntries(Object.entries(values).map(([k, v]) => [k, v || null]))
      const created = (await api.request('POST', '/v1/line-plans' as never, { body: body as never })) as { data: { id: number } }
      onCreated(created.data.id)
    },
    'Line set up',
    () => setValues((v) => ({ ...v, line_id: '', hourly_target: '' })),
  )

  return (
    <Section title="Set an order up on a line">
      <form
        className="space-y-3"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          save.mutate()
        }}
      >
        <div className="grid gap-3 sm:grid-cols-4">
          <FormField label="Order" name="order_id" type="select" value={values.order_id} options={board.orders.map((o) => ({ value: o.id, label: `${o.number} (due ${o.delivery_date})` }))} onChange={(v) => setValues((x) => ({ ...x, order_id: String(v), stage_key: '', line_id: '' }))} />
          <FormField label="Saved setup" name="template_id" type="select" value={values.template_id} hint="Optional. Copies the operations and target of a saved setup." options={board.templates.map((t) => ({ value: t.id, label: t.name }))} onChange={(v) => setValues((x) => ({ ...x, template_id: String(v), stage_key: String(board.templates.find((t) => String(t.id) === v)?.stage_key ?? ''), hourly_target: '', line_id: '' }))} />
          {!template && <FormField label="Stage" name="stage_key" type="select" value={values.stage_key} options={order?.stages.map((s) => ({ value: s.key, label: s.label }))} onChange={(v) => setValues((x) => ({ ...x, stage_key: String(v), line_id: '' }))} />}
          <FormField label="Line" name="line_id" type="select" value={values.line_id} options={lines.map((l) => ({ value: l.id, label: `${l.code} - ${l.name}` }))} onChange={(v) => set('line_id', v)} />
          {!template && <FormField label="Target per hour" name="hourly_target" value={values.hourly_target} onChange={(v) => set('hourly_target', digits(v))} />}
          <FormField label="Efficiency %" name="efficiency_percent" value={values.efficiency_percent} onChange={(v) => set('efficiency_percent', v)} />
          <FormField label="Start date" name="start_date" type="date" value={values.start_date} onChange={(v) => set('start_date', v)} />
          <FormField label="End date" name="end_date" type="date" value={values.end_date} onChange={(v) => set('end_date', v)} />
        </div>
        <div className="flex justify-end">
          <IconButton showText type="submit" variant="primary" icon="plus" label="Set up" disabled={save.isPending} />
        </div>
      </form>
    </Section>
  )
}

function PlanLayout({ id, onGone }: { id: number; onGone: () => void }) {
  const can = useAuth((s) => s.can)
  const plan = useQuery({ queryKey: ['line-plans', id], queryFn: () => get<Detail>(`/v1/line-plans/${id}`) })
  const [assigning, setAssigning] = useState<number | null>(null)
  const [edit, setEdit] = useState<{ hourly_target: string; efficiency_percent: string; start_date: string; end_date: string } | null>(null)
  const [templateName, setTemplateName] = useState('')

  const change = useSave((body: Record<string, unknown>) => send('PATCH', `/v1/line-plans/${id}`, body), 'Setup changed', () => setEdit(null))
  const remove = useSave(() => send('DELETE', `/v1/line-plans/${id}`), 'Setup removed', onGone)
  const keep = useSave(() => send('POST', `/v1/line-plans/${id}/template`, { name: templateName }), 'Setup saved', () => setTemplateName(''))
  const unassign = useSave((path: string) => send('DELETE', `/v1/line-plans/${id}/${path}`), 'Taken off')

  if (!plan.data) return plan.isError ? <p role="alert" className="text-danger">Could not load the layout.</p> : null

  const p = plan.data
  const l = p.layout
  const canChange = can('line_plans.update')

  return (
    <Section
      title={`Layout: ${p.order_number} on ${p.line_code}`}
      actions={
        <>
          {canChange && !edit && <IconButton showText icon="pencil" label="Change target" onClick={() => setEdit({ hourly_target: String(p.hourly_target), efficiency_percent: p.efficiency_percent, start_date: p.start_date, end_date: p.end_date })} />}
          {can('line_plans.delete') && <IconButton variant="row-danger" icon="trash" label={`Remove the setup of ${p.order_number} on ${p.line_code}`} disabled={remove.isPending} onClick={() => remove.mutate()} />}
        </>
      }
    >
      <p className="text-ink-muted">
        {`Stage ${p.stage_key}, ${p.hourly_target} pieces an hour at ${p.efficiency_percent}% efficiency, ${p.start_date} to ${p.end_date}.`}
      </p>

      {edit && (
        <form
          className="grid gap-3 sm:grid-cols-5"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            change.mutate(edit)
          }}
        >
          <FormField label="Target per hour" name="hourly_target" value={edit.hourly_target} onChange={(v) => setEdit({ ...edit, hourly_target: digits(v) })} />
          <FormField label="Efficiency %" name="efficiency_percent" value={edit.efficiency_percent} onChange={(v) => setEdit({ ...edit, efficiency_percent: String(v) })} />
          <FormField label="Start date" name="start_date" type="date" value={edit.start_date} onChange={(v) => setEdit({ ...edit, start_date: String(v) })} />
          <FormField label="End date" name="end_date" type="date" value={edit.end_date} onChange={(v) => setEdit({ ...edit, end_date: String(v) })} />
          <div className="flex items-end gap-2">
            <IconButton showText type="submit" variant="primary" icon="check" label="Save" disabled={change.isPending} />
            <IconButton showText icon="x" label="Cancel" onClick={() => setEdit(null)} />
          </div>
        </form>
      )}

      <div className="overflow-x-auto">
        <table className="w-full">
          <thead>
            <tr>
              {['#', 'Operation', 'Machine type', 'Minutes', 'Machines', 'Operators', ''].map((h, i) => (
                <th key={i} className={th}>
                  {h}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {l.operations.map((op) => (
              <tr key={op.id} className="border-t border-line align-top">
                <td className={td}>{op.sequence}</td>
                <td className={td}>{op.name}</td>
                <td className={td}>{op.machine_type ?? 'By hand'}</td>
                <td className={td}>{op.smv}</td>
                <td className={td}>
                  <span className={op.machines.length < op.machines_required ? 'text-danger' : ''}>{`${op.machines.length} of ${op.machines_required}`}</span>
                  <ul className="mt-1 space-y-1">
                    {op.machines.map((m) => (
                      <li key={m.id} className="flex items-center gap-1">
                        {m.code}
                        {m.tag_number ? <span className="text-ink-muted">{` (${m.tag_number})`}</span> : null}
                        {canChange && <IconButton variant="row-danger" icon="x" label={`Take ${m.code} off ${op.name}`} disabled={unassign.isPending} onClick={() => unassign.mutate(`machines/${m.id}`)} />}
                      </li>
                    ))}
                  </ul>
                </td>
                <td className={td}>
                  <span className={op.operators.length < op.operators_required ? 'text-danger' : ''}>{`${op.operators.length} of ${op.operators_required}`}</span>
                  <ul className="mt-1 space-y-1">
                    {op.operators.map((o) => (
                      <li key={o.id} className="flex items-center gap-1">
                        {o.name}
                        {canChange && <IconButton variant="row-danger" icon="x" label={`Take ${o.name} off ${op.name}`} disabled={unassign.isPending} onClick={() => unassign.mutate(`operators/${o.id}`)} />}
                      </li>
                    ))}
                  </ul>
                </td>
                <td className={`${td} text-right`}>{canChange && <IconButton showText icon="plus" label={assigning === op.id ? 'Close' : `Assign ${op.name}`} onClick={() => setAssigning(assigning === op.id ? null : op.id)} />}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {assigning !== null && <AssignPanel planId={id} operation={l.operations.find((o) => o.id === assigning)!} />}

      <p>
        <strong>{`${l.machines_assigned} of ${l.machines_required} machines`}</strong>
        {`, ${l.operators_assigned} of ${l.operators_required} operators. Support: ${l.support.helpers} helpers, ${l.support.quality_checkers} quality checkers, ${l.support.supervisors} supervisor${l.support.supervisors === 1 ? '' : 's'}.`}
        {l.complete ? ' The line is fully set up.' : ''}
      </p>

      {can('line_plans.create') && (
        <form
          className="flex flex-wrap items-end gap-2"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            keep.mutate()
          }}
        >
          <div className="w-64">
            <FormField label="Save as a template" name="template_name" value={templateName} hint="Reuse it for a similar style." onChange={(v) => setTemplateName(String(v))} />
          </div>
          <IconButton showText type="submit" icon="check" label="Save template" disabled={keep.isPending || templateName.trim() === ''} />
        </form>
      )}
    </Section>
  )
}

function AssignPanel({ planId, operation }: { planId: number; operation: Operation }) {
  const [machine, setMachine] = useState('')
  const [operator, setOperator] = useState('')
  const free = useQuery({
    queryKey: ['line-plans', planId, 'free', operation.id, operation.machines.length, operation.operators.length],
    queryFn: () => get<{ machines: { id: number; code: string; tag_number: string | null; name: string }[]; operators: { id: number; code: string; name: string }[] }>(`/v1/line-plans/${planId}/operations/${operation.id}/free`),
  })
  const addMachine = useSave(() => send('POST', `/v1/line-plans/${planId}/operations/${operation.id}/machines`, { machine_id: Number(machine) }), 'Machine assigned', () => setMachine(''))
  const addOperator = useSave(() => send('POST', `/v1/line-plans/${planId}/operations/${operation.id}/operators`, { operator_id: Number(operator) }), 'Operator assigned', () => setOperator(''))

  return (
    <div className="grid gap-3 rounded border border-line p-3 sm:grid-cols-2">
      {operation.machine_type !== null && (
        <form
          className="flex items-end gap-2"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            addMachine.mutate()
          }}
        >
          <div className="flex-1">
            <FormField label={`Free ${operation.machine_type} machines`} name="machine_id" type="select" value={machine} options={free.data?.machines.map((m) => ({ value: m.id, label: `${m.code}${m.tag_number ? ` (${m.tag_number})` : ''}` }))} onChange={(v) => setMachine(String(v))} />
          </div>
          <IconButton showText type="submit" variant="primary" icon="plus" label="Add machine" disabled={machine === '' || addMachine.isPending} />
        </form>
      )}
      <form
        className="flex items-end gap-2"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          addOperator.mutate()
        }}
      >
        <div className="flex-1">
          <FormField label="Free operators" name="operator_id" type="select" value={operator} options={free.data?.operators.map((o) => ({ value: o.id, label: `${o.name} (${o.code})` }))} onChange={(v) => setOperator(String(v))} />
        </div>
        <IconButton showText type="submit" variant="primary" icon="plus" label="Add operator" disabled={operator === '' || addOperator.isPending} />
      </form>
    </div>
  )
}
