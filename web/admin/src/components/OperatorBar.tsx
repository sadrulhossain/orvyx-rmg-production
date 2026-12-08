import { useAuth } from '../auth/store'
import { useOperator } from '../auth/operator'

/** At a station computer: who is entering. Shown on every screen, above the work. */
export function OperatorBar() {
  const station = useAuth((s) => s.user?.is_station === true)
  const { code, pin, set, clear } = useOperator()

  if (!station) return null

  return (
    <div role="group" aria-label="Operator" className="card mb-4 flex flex-wrap items-end gap-3 p-3">
      <label className="block">
        <span className="block text-sm font-semibold">Operator number</span>
        <input className="input w-32" value={code} autoComplete="off" maxLength={20} onChange={(e) => set({ code: e.target.value })} />
      </label>
      <label className="block">
        <span className="block text-sm font-semibold">PIN</span>
        <input className="input w-32" type="password" inputMode="numeric" value={pin} autoComplete="new-password" maxLength={8} onChange={(e) => set({ pin: e.target.value })} />
      </label>
      <button type="button" className="btn btn-secondary" onClick={clear}>
        Done
      </button>
      <p className="text-sm text-ink-muted">Entries are saved under this operator.</p>
    </div>
  )
}
