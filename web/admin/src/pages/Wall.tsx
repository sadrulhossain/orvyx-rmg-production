import { Link, useSearchParams } from 'react-router'
import { age, percent } from '../lib/live'
import { useLive } from './Live'

/** One section on a large screen, outside the app shell, refreshing by itself. */
export function WallPage() {
  const [params] = useSearchParams()
  const live = useLive('', params.get('section'))
  const section = live.data?.sections[0]

  return (
    <main className="min-h-screen space-y-6 bg-canvas p-6 text-ink">
      <header className="flex flex-wrap items-baseline justify-between gap-4">
        <h1 className="text-5xl font-bold">{section?.name ?? 'Wall board'}</h1>
        <p className="text-3xl">
          {section && `${section.output} pieces, ${percent(section.attainment)} of target, efficiency ${percent(section.efficiency)}`}
        </p>
        <Link to="/live" className="underline">
          Leave the wall board
        </Link>
      </header>
      {live.isError && (
        <p role="alert" className="text-3xl text-danger">
          No connection. These figures are old.
        </p>
      )}
      {live.data && !section && <p className="text-3xl">No lines in this section.</p>}
      <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {section?.lines.map((l) => (
          <li key={l.id} className={`card space-y-2 p-6 ${l.behind ? 'border-4 border-danger' : ''}`}>
            <p className="flex items-baseline justify-between text-3xl font-bold">
              {l.code}
              {l.behind && <span className="text-2xl text-danger">Behind</span>}
            </p>
            <p className="text-7xl font-bold">{l.output}</p>
            <p className="text-2xl">{`${percent(l.attainment)} of target`}</p>
            <p className="text-xl text-ink-muted">{`Efficiency ${percent(l.efficiency)} | Right first time ${percent(l.right_first_time)}`}</p>
            <p className="text-lg text-ink-muted">{`Last entry: ${age(l.last_entry_at)}`}</p>
          </li>
        ))}
      </ul>
    </main>
  )
}
