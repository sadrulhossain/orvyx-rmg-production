import { useState } from 'react'
import { api } from '../../api'
import type { Order } from '../../lib/orders'
import { IconButton } from '../IconButton'
import { Section, useSave } from './shared'

/** The buyer's approval. Cutting cannot start without it. */
export function Approval({ order, editable }: { order: Order; editable: boolean }) {
  const [values, setValues] = useState({ approval_date: order.approval_date ?? '', approval_reference: order.approval_reference ?? '', approved_by: order.approved_by ?? '' })
  const url = `/v1/orders/${order.id}/approval`
  const save = useSave(() => api.request('PUT', url as never, { body: values as never }), 'Approval recorded')
  const remove = useSave(() => api.request('DELETE', url as never), 'Approval removed')
  const field = (name: keyof typeof values, label: string, type = 'text') => (
    <label className="block">
      <span className="block text-sm text-ink-muted">{label}</span>
      <input className="field" type={type} aria-label={label} value={values[name]} readOnly={!editable} onChange={(e) => setValues((v) => ({ ...v, [name]: e.target.value }))} />
    </label>
  )

  return (
    <Section title="Buyer approval">
      {!order.approval_date && <p className="text-ink-muted">Not recorded. Cutting cannot start without it.</p>}
      <form
        className="flex flex-wrap items-end gap-2"
        noValidate
        onSubmit={(e) => {
          e.preventDefault()
          if (editable) save.mutate()
        }}
      >
        {field('approval_date', 'Approval date', 'date')}
        {field('approval_reference', 'Reference')}
        {field('approved_by', 'Approved by')}
        {editable && <IconButton showText type="submit" variant="primary" icon="save" label="Save approval" disabled={save.isPending} />}
        {editable && order.approval_date && <IconButton showText variant="secondary" icon="x" label="Remove approval" disabled={remove.isPending} onClick={() => remove.mutate()} />}
      </form>
    </Section>
  )
}
