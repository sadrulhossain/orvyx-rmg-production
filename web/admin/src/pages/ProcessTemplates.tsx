import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { IconButton } from '../components/IconButton'
import { Section, td, th, useSave } from '../components/orders/shared'

interface Stage {
  key: string
  label: string
  type: string
  after: string[]
  rework_to: string | null
  optional: boolean
  outsourceable: boolean
}

interface Template {
  garment_type: string
  label: string
  changed: boolean
  stages: Stage[]
}

/** A key for a new stage, from its name; stages that already exist keep theirs. */
const slug = (label: string) => label.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^[_0-9]+|_+$/g, '').slice(0, 40)

export function ProcessTemplatesPage() {
  const [chosen, setChosen] = useState('')
  const query = useQuery({
    queryKey: ['process-templates'],
    queryFn: async () => (await api.request('GET', '/v1/process-templates' as never)) as { data: Template[]; stage_types: Record<string, string> },
  })

  if (query.isError) return <p role="alert" className="text-danger">Could not load the templates.</p>
  if (!query.data) return <p className="text-ink-muted">Loading...</p>

  const template = query.data.data.find((t) => t.garment_type === chosen) ?? query.data.data[0]!

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h1 className="text-2xl font-semibold">Process templates</h1>
        <select className="field w-auto" aria-label="Garment type" value={template.garment_type} onChange={(e) => setChosen(e.target.value)}>
          {query.data.data.map((t) => (
            <option key={t.garment_type} value={t.garment_type}>
              {t.label}
              {t.changed ? ' (changed)' : ''}
            </option>
          ))}
        </select>
      </header>
      <Editor key={`${template.garment_type}${JSON.stringify(template.stages)}`} template={template} types={query.data.stage_types} />
    </section>
  )
}

function Editor({ template, types }: { template: Template; types: Record<string, string> }) {
  const editable = useAuth((s) => s.can)('process_templates.update')
  // `isNew` rows take their key from the name until saved.
  const [stages, setStages] = useState<(Stage & { isNew?: boolean })[]>(template.stages)
  const change = (index: number, patch: Partial<Stage>) => setStages((all) => all.map((s, i) => (i === index ? { ...s, ...patch } : s)))

  const save = useSave(
    () => api.request('PUT', `/v1/process-templates/${template.garment_type}` as never, { body: { stages: stages.map(({ isNew, ...s }) => ({ ...s, key: isNew ? slug(s.label) : s.key })) } as never }),
    'Template saved',
  )
  const reset = useSave(() => api.request('DELETE', `/v1/process-templates/${template.garment_type}` as never), 'Standard template restored')

  const move = (index: number, step: number) =>
    setStages((all) => {
      const next = [...all]
      const [row] = next.splice(index, 1)
      next.splice(index + step, 0, row!)

      return next
    })

  return (
    <Section
      title={template.label}
      actions={editable && template.changed && <IconButton showText variant="secondary" icon="history" label="Restore standard" disabled={reset.isPending} onClick={() => reset.mutate()} />}
    >
      <p className="text-ink-muted">A stage can only follow stages listed above it. Orders already planned keep their own copy.</p>
      <div className="overflow-x-auto">
        <table className="w-full min-w-3xl">
          <thead>
            <tr>
              {['Stage', 'Kind of work', 'Follows', 'Rework goes to', 'Optional', 'Can go outside', ''].map((h, i) => (
                <th key={i} className={th}>
                  {h}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {stages.map((stage, i) => {
              const earlier = stages.slice(0, i).filter((s) => !s.isNew)
              const name = (key: string) => stages.find((s) => s.key === key)?.label ?? key

              return (
                <tr key={stage.key} className="border-t border-line align-top">
                  <td className={td}>{editable ? <input className="field" aria-label="Stage name" value={stage.label} onChange={(e) => change(i, { label: e.target.value })} /> : stage.label}</td>
                  <td className={td}>
                    {editable ? (
                      <select className="field" aria-label="Kind of work" value={stage.type} onChange={(e) => change(i, { type: e.target.value })}>
                        {Object.entries(types).map(([value, label]) => (
                          <option key={value} value={value}>
                            {label}
                          </option>
                        ))}
                      </select>
                    ) : (
                      types[stage.type]
                    )}
                  </td>
                  <td className={td}>
                    {editable
                      ? earlier.map((s) => (
                          <label key={s.key} className="mr-3 inline-flex items-center gap-1 whitespace-nowrap">
                            <input type="checkbox" checked={stage.after.includes(s.key)} onChange={(e) => change(i, { after: e.target.checked ? [...stage.after, s.key] : stage.after.filter((k) => k !== s.key) })} />
                            {s.label}
                          </label>
                        ))
                      : stage.after.map(name).join(', ')}
                  </td>
                  <td className={td}>
                    {editable ? (
                      <select className="field" aria-label="Rework goes to" value={stage.rework_to ?? ''} onChange={(e) => change(i, { rework_to: e.target.value || null })}>
                        <option value="">-</option>
                        {earlier.map((s) => (
                          <option key={s.key} value={s.key}>
                            {s.label}
                          </option>
                        ))}
                      </select>
                    ) : (
                      stage.rework_to && name(stage.rework_to)
                    )}
                  </td>
                  <td className={td}>
                    <input type="checkbox" aria-label="Optional" disabled={!editable} checked={stage.optional} onChange={(e) => change(i, { optional: e.target.checked })} />
                  </td>
                  <td className={td}>
                    <input type="checkbox" aria-label="Can go outside" disabled={!editable} checked={stage.outsourceable} onChange={(e) => change(i, { outsourceable: e.target.checked })} />
                  </td>
                  <td className={`${td} whitespace-nowrap`}>
                    {editable && (
                      <>
                        <IconButton variant="row" icon="chevron-left" label="Move up" className="rotate-90" disabled={i === 0} onClick={() => move(i, -1)} />
                        <IconButton variant="row" icon="chevron-right" label="Move down" className="rotate-90" disabled={i === stages.length - 1} onClick={() => move(i, 1)} />
                        <IconButton
                          variant="row-danger"
                          icon="trash"
                          label={`Remove ${stage.label}`}
                          onClick={() => setStages((all) => all.filter((_, x) => x !== i).map((s) => ({ ...s, after: s.after.filter((k) => k !== stage.key), rework_to: s.rework_to === stage.key ? null : s.rework_to })))}
                        />
                      </>
                    )}
                  </td>
                </tr>
              )
            })}
          </tbody>
        </table>
      </div>
      {editable && (
        <div className="flex justify-between gap-2">
          <IconButton showText variant="secondary" icon="plus" label="Add stage" onClick={() => setStages((all) => [...all, { key: `new_${all.length}_${Date.now()}`, label: '', type: 'sewing', after: [], rework_to: null, optional: false, outsourceable: false, isNew: true }])} />
          <IconButton showText variant="primary" icon="save" label="Save template" disabled={save.isPending} onClick={() => save.mutate()} />
        </div>
      )}
    </Section>
  )
}
