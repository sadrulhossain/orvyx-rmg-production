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
const send = (method: 'POST' | 'PATCH' | 'PUT' | 'DELETE', path: string, body?: unknown) => api.request(method, path as never, body === undefined ? undefined : ({ body } as never))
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

      <Balance planId={id} canChange={canChange} />

      <SkillMatrix planId={id} canChange={canChange} />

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

interface Balanced {
  takt_time: string
  operators: number
  work_content: string
  bottleneck: number | null
  balance_efficiency: string | null
  stations: { station_no: number; operations: { id: number; name: string }[]; work_content: string; operators: number; cycle_time: string; over_takt: boolean; bottleneck: boolean }[]
  suggestion: { operation_id: number; name: string; from_station: number; to_station: number; efficiency_after: string } | null
}

function Balance({ planId, canChange }: { planId: number; canChange: boolean }) {
  const balance = useQuery({ queryKey: ['line-plans', planId, 'balance'], queryFn: () => get<Balanced>(`/v1/line-plans/${planId}/balance`) })
  const [move, setMove] = useState({ operation_id: '', station_no: '' })
  const moveOps = useSave(
    (moves: { operation_id: number; station_no: number }[]) => send('PATCH', `/v1/line-plans/${planId}/stations`, { moves }),
    'Stations changed',
    () => setMove({ operation_id: '', station_no: '' }),
  )

  const b = balance.data
  if (!b) return balance.isError ? <p role="alert" className="text-danger">Could not load the line balance.</p> : null

  return (
    <div className="space-y-2 rounded border border-line p-3">
      <h3 className="font-semibold">Line balance</h3>
      <p>
        {`Takt time ${b.takt_time} min a piece, ${b.operators} operators, ${b.work_content} min of work a piece. Balance efficiency `}
        <strong>{b.balance_efficiency === null ? 'n/a' : `${b.balance_efficiency}%`}</strong>
        {b.bottleneck !== null ? `, bottleneck at station ${b.bottleneck}.` : '.'}
      </p>
      <div className="overflow-x-auto">
        <table className="w-full">
          <thead>
            <tr>
              {['Station', 'Operations', 'Work (min)', 'Operators', 'Cycle (min)', ''].map((h, i) => (
                <th key={i} className={th}>
                  {h}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {b.stations.map((s) => (
              <tr key={s.station_no} className="border-t border-line">
                <td className={td}>{s.station_no}</td>
                <td className={td}>{s.operations.map((o) => o.name).join(', ')}</td>
                <td className={td}>{s.work_content}</td>
                <td className={td}>{s.operators}</td>
                <td className={`${td} ${s.over_takt ? 'text-danger' : ''}`}>{s.cycle_time}</td>
                <td className={td}>{s.bottleneck ? 'Bottleneck' : ''}{s.over_takt ? ' (over takt)' : ''}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {b.suggestion && (
        <p className="flex flex-wrap items-center gap-2">
          {`Move ${b.suggestion.name} from station ${b.suggestion.from_station} to station ${b.suggestion.to_station}: balance efficiency becomes ${b.suggestion.efficiency_after}%.`}
          {canChange && <IconButton showText icon="check" label="Apply the move" disabled={moveOps.isPending} onClick={() => moveOps.mutate([{ operation_id: b.suggestion!.operation_id, station_no: b.suggestion!.to_station }])} />}
        </p>
      )}
      {canChange && (
        <form
          className="flex flex-wrap items-end gap-2"
          noValidate
          onSubmit={(e) => {
            e.preventDefault()
            moveOps.mutate([{ operation_id: Number(move.operation_id), station_no: Number(move.station_no) }])
          }}
        >
          <div className="w-64">
            <FormField label="Operation" name="move_operation" type="select" value={move.operation_id} options={b.stations.flatMap((s) => s.operations.map((o) => ({ value: o.id, label: `${o.name} (station ${s.station_no})` })))} onChange={(v) => setMove({ ...move, operation_id: String(v) })} />
          </div>
          <div className="w-32">
            <FormField label="To station" name="move_station" value={move.station_no} onChange={(v) => setMove({ ...move, station_no: digits(v) })} />
          </div>
          <IconButton showText type="submit" icon="check" label="Move" disabled={move.operation_id === '' || move.station_no === '' || moveOps.isPending} />
        </form>
      )}
    </div>
  )
}

interface Skills {
  levels: Record<string, string>
  operations: { id: number; operation_id: number | null; name: string }[]
  operators: { id: number; code: string; name: string; skills: Record<string, number | null> }[]
}

function SkillMatrix({ planId, canChange }: { planId: number; canChange: boolean }) {
  const skills = useQuery({ queryKey: ['line-plans', planId, 'skills'], queryFn: () => get<Skills>(`/v1/line-plans/${planId}/skills`) })
  const setLevel = useSave((v: { operator_id: number; line_plan_operation_id: number; level: number | null }) => send('PUT', `/v1/line-plans/${planId}/skills`, v), 'Skill saved')

  const s = skills.data
  if (!s || s.operators.length === 0) return null

  return (
    <div className="space-y-2 rounded border border-line p-3">
      <h3 className="font-semibold">Operator skills</h3>
      <div className="overflow-x-auto">
        <table className="w-full">
          <thead>
            <tr>
              <th className={th}>Operator</th>
              {s.operations.map((op) => (
                <th key={op.id} className={th}>
                  {op.name}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {s.operators.map((o) => (
              <tr key={o.id} className="border-t border-line">
                <td className={td}>{o.name}</td>
                {s.operations.map((op) => (
                  <td key={op.id} className={td}>
                    {op.operation_id === null ? (
                      'n/a'
                    ) : canChange ? (
                      <FormField
                        label={`${o.name}: ${op.name}`}
                        name={`skill_${o.id}_${op.id}`}
                        type="select"
                        value={o.skills[op.id] === null ? '' : String(o.skills[op.id])}
                        options={Object.entries(s.levels).map(([value, label]) => ({ value, label }))}
                        onChange={(v) => setLevel.mutate({ operator_id: o.id, line_plan_operation_id: op.id, level: v === '' ? null : Number(v) })}
                      />
                    ) : (
                      (o.skills[op.id] === null ? 'None' : s.levels[String(o.skills[op.id])])
                    )}
                  </td>
                ))}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </div>
  )
}
