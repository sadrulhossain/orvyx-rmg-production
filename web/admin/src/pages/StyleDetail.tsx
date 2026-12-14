import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/store'
import { Modal } from '../components/ConfirmDialog'
import { CrudForm, type Row } from '../components/CrudPage'
import { IconButton } from '../components/IconButton'
import { BomEditor } from '../components/orders/BomEditor'
import { Breakdown } from '../components/orders/Breakdown'
import { Documents } from '../components/orders/Documents'
import { FabricComposition } from '../components/orders/FabricComposition'
import { useReload } from '../components/orders/shared'
import type { Style } from '../lib/orders'
import { styleConfig } from '../orders'

export function StyleDetailPage() {
  const { id } = useParams()
  const can = useAuth((s) => s.can)
  const [editing, setEditing] = useState(false)
  const query = useQuery({
    queryKey: ['style', id],
    queryFn: async () => ((await api.request('GET', `/v1/styles/${id}` as never)) as { data: Style }).data,
  })
  const reload = useReload()

  if (query.isError) return <p role="alert" className="text-danger">Could not load the style.</p>
  const style = query.data
  if (!style) return <p className="text-ink-muted">Loading...</p>

  const editable = can('styles.update')

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-start justify-between gap-2">
        <div>
          <Link to="/styles" className="text-sm text-ink-muted hover:text-ink">
            Styles
          </Link>
          <h1 className="text-2xl font-semibold">
            {style.code} - {style.name}
          </h1>
          <p className="text-ink-muted">
            {style.buyer_name}, {style.garment_type_label}
            {!style.is_active && ', inactive'}
          </p>
          {style.description && <p>{style.description}</p>}
        </div>
        {editable && <IconButton showText variant="secondary" icon="pencil" label="Edit style" onClick={() => setEditing(true)} />}
      </header>

      <FabricComposition key={JSON.stringify(style.fabric_composition)} styleId={style.id} rows={style.fabric_composition ?? []} editable={editable} />
      <BomEditor key={JSON.stringify(style.bom_lines)} endpoint={`/v1/styles/${style.id}`} lines={style.bom_lines} editable={editable} />
      <Breakdown styleId={style.id} />
      <Documents endpoint={`/v1/styles/${style.id}`} documents={style.documents} editable={editable} />

      <Modal size="lg" open={editing} title="Edit style" onClose={() => setEditing(false)}>
        {editing && <CrudForm config={styleConfig} row={style as unknown as Row} onDone={() => {
          setEditing(false)
          void reload()
        }} onCancel={() => setEditing(false)} />}
      </Modal>
    </section>
  )
}
