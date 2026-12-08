import { useState, type FormEvent } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { FormField } from '../components/FormField'
import { useData } from '../components/floor/shared'
import { Section, td, th, useSave } from '../components/orders/shared'

interface Operator {
  id: number
  code: string
  name: string
  is_active: boolean
  locked: boolean
}

interface Data {
  operators: Operator[]
  accounts: { id: number; name: string; email: string; is_station: boolean }[]
}

const empty = { code: '', name: '', pin: '' }

export function OperatorsPage() {
  const can = useAuth((s) => s.can)
  const data = useData<Data>(['operators'], '/v1/operators')
  const [form, setForm] = useState(empty)
  const [reset, setReset] = useState<{ id: number; pin: string } | null>(null)

  const add = useSave(() => api.request('POST', '/v1/operators', { body: form }), 'Operator added', () => setForm(empty))
  const change = useSave(
    ({ id, body }: { id: number; body: Record<string, unknown> }) => api.request('PATCH', `/v1/operators/${id}`, { body }),
    'Saved',
    () => setReset(null),
  )
  const remove = useSave((id: number) => api.request('DELETE', `/v1/operators/${id}`), 'Operator deleted')
  const station = useSave(({ id, is_station }: { id: number; is_station: boolean }) => api.request('PUT', `/v1/stations/${id}`, { body: { is_station } }), 'Saved')

  const submit = (event: FormEvent) => {
    event.preventDefault()
    add.mutate()
  }

  return (
    <section className="space-y-4">
      <h1 className="text-2xl font-semibold">Operators</h1>
      {data.isError && (
        <p role="alert" className="text-danger">
          Could not load the operators.
        </p>
      )}

      <Section title="Operators and PINs">
        {can('operators.create') && (
          <form onSubmit={submit} className="flex flex-wrap items-end gap-3">
            <div className="w-32">
              <FormField label="Number" name="code" required value={form.code} onChange={(v) => setForm({ ...form, code: String(v) })} />
            </div>
            <div className="w-64">
              <FormField label="Name" name="name" required value={form.name} onChange={(v) => setForm({ ...form, name: String(v) })} />
            </div>
            <label className="block">
              <span className="block text-sm font-semibold">PIN (4 to 8 digits)</span>
              <input className="input w-40" type="password" inputMode="numeric" required pattern="\d{4,8}" autoComplete="new-password" value={form.pin} onChange={(e) => setForm({ ...form, pin: e.target.value })} />
            </label>
            <button type="submit" className="btn btn-primary" disabled={add.isPending}>
              Add operator
            </button>
          </form>
        )}
        {data.data?.operators.length === 0 && <p className="text-ink-muted">No operators yet.</p>}
        {data.data && data.data.operators.length > 0 && (
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr>
                  {['Number', 'Name', 'State', ''].map((h) => (
                    <th key={h} className={th}>
                      {h}
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {data.data.operators.map((o) => (
                  <tr key={o.id} className="border-t border-line">
                    <td className={td}>{o.code}</td>
                    <td className={td}>{o.name}</td>
                    <td className={td}>{o.locked ? 'Locked' : o.is_active ? 'Active' : 'Off'}</td>
                    <td className={td}>
                      <div className="flex flex-wrap items-center justify-end gap-2">
                        {can('operators.update') &&
                          (reset?.id === o.id ? (
                            <form
                              className="flex items-center gap-2"
                              onSubmit={(e) => {
                                e.preventDefault()
                                change.mutate({ id: o.id, body: { pin: reset.pin } })
                              }}
                            >
                              <input className="input w-32" type="password" inputMode="numeric" required pattern="\d{4,8}" autoFocus autoComplete="new-password" aria-label={`New PIN for ${o.name}`} value={reset.pin} onChange={(e) => setReset({ id: o.id, pin: e.target.value })} />
                              <button type="submit" className="btn btn-primary">
                                Save PIN
                              </button>
                              <button type="button" className="btn btn-ghost" onClick={() => setReset(null)}>
                                Cancel
                              </button>
                            </form>
                          ) : (
                            <>
                              <button type="button" className="btn btn-secondary" onClick={() => setReset({ id: o.id, pin: '' })}>
                                New PIN
                              </button>
                              <button type="button" className="btn btn-secondary" onClick={() => change.mutate({ id: o.id, body: { is_active: !o.is_active } })}>
                                {o.is_active ? 'Switch off' : 'Switch on'}
                              </button>
                            </>
                          ))}
                        {can('operators.delete') && (
                          <button type="button" className="btn btn-ghost" onClick={() => window.confirm(`Delete ${o.name}?`) && remove.mutate(o.id)}>
                            Delete
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>

      <Section title="Station computers">
        <p className="text-ink-muted">A station account needs an operator number and PIN for every change. Give it a role and its lines as for any account.</p>
        <ul className="space-y-1">
          {data.data?.accounts.map((a) => (
            <li key={a.id}>
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={a.is_station} disabled={!can('operators.update') || station.isPending} onChange={(e) => station.mutate({ id: a.id, is_station: e.target.checked })} />
                <span>{a.name}</span>
                <span className="text-ink-muted">{a.email}</span>
              </label>
            </li>
          ))}
        </ul>
      </Section>
    </section>
  )
}
