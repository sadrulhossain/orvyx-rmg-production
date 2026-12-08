import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { useData } from '../components/floor/shared'
import { FormField } from '../components/FormField'
import { IconButton } from '../components/IconButton'
import { Section, useSave } from '../components/orders/shared'

interface Staff {
  lines: { id: number; code: string; name: string; user_ids: number[] }[]
  users: { id: number; name: string }[]
}

export function LineStaffPage() {
  const staff = useData<Staff>(['line-staff'], '/v1/line-staff')

  return (
    <section className="space-y-4">
      <header>
        <h1 className="text-2xl font-semibold">Line staff</h1>
        <p className="text-ink-muted">Line supervisors and quality inspectors see only the lines they are added to.</p>
      </header>
      {staff.isError && (
        <p role="alert" className="text-danger">
          Could not load the lines.
        </p>
      )}
      {staff.data?.lines.length === 0 && <p className="text-ink-muted">No active lines. Add sections and lines under Floor setup.</p>}
      {staff.data?.lines.map((line) => (
        <LineCard key={line.id} line={line} users={staff.data.users} />
      ))}
    </section>
  )
}

function LineCard({ line, users }: { line: Staff['lines'][number]; users: Staff['users'] }) {
  const can = useAuth((s) => s.can)
  const [ids, setIds] = useState<string[]>(() => line.user_ids.map(String))
  const save = useSave(() => api.request('PUT', `/v1/line-staff/${line.id}` as never, { body: { user_ids: ids.map(Number) } as never }), 'Saved')

  return (
    <Section title={`${line.code} - ${line.name}`} actions={can('line_staff.update') && <IconButton showText variant="primary" icon="check" label="Save" disabled={save.isPending} onClick={() => save.mutate()} />}>
      <FormField label={`People on ${line.code}`} name={`line_${line.id}`} type="checkgroup" value={ids} options={users.map((u) => ({ value: u.id, label: u.name }))} onChange={(v) => setIds(v as string[])} />
    </Section>
  )
}
