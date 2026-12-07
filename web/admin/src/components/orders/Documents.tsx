import { useRef, useState } from 'react'
import { api } from '../../api'
import { downloadFile } from '../../lib/csv'
import { fileSize, type DocumentFile } from '../../lib/orders'
import { uploadFile } from '../../lib/upload'
import { ConfirmDialog } from '../ConfirmDialog'
import { IconButton } from '../IconButton'
import { toast } from '../Toast'
import { Section, useCatalogs, useSave } from './shared'

/** Tech packs and other files of a style or order. They are private: downloads go through the API. */
export function Documents({ endpoint, documents, editable }: { endpoint: string; documents: DocumentFile[]; editable: boolean }) {
  const catalogs = useCatalogs()
  const input = useRef<HTMLInputElement>(null)
  const [kind, setKind] = useState('tech_pack')
  const [progress, setProgress] = useState(0)
  const [removing, setRemoving] = useState<DocumentFile | null>(null)

  const upload = useSave((file: File) => uploadFile(`${endpoint}/documents`, file, setProgress, { field: 'file', extra: { kind } }), 'File added')
  const remove = useSave((id: number) => api.request('DELETE', `/v1/documents/${id}` as never), 'File deleted', () => setRemoving(null))

  const pick = (file: File | undefined) => {
    if (!file) return
    const max = catalogs?.max_upload_mb
    if (max && file.size > max * 1024 * 1024) toast.error(`The file is larger than ${max} MB`)
    else upload.mutate(file)
    if (input.current) input.current.value = ''
  }

  return (
    <Section title="Files">
      <ul className="divide-y divide-line">
        {documents.map((d) => (
          <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 py-1.5">
            <span>
              {d.name} <span className="text-ink-muted">({d.kind_label}, {fileSize(d.size)})</span>
            </span>
            <span className="inline-flex gap-2">
              <IconButton variant="row" icon="eye" label={`Download ${d.name}`} onClick={() => void downloadFile(`/v1/documents/${d.id}/download`, d.name).catch(() => toast.error('Could not download the file'))} />
              {editable && <IconButton variant="row-danger" icon="trash" label={`Delete ${d.name}`} onClick={() => setRemoving(d)} />}
            </span>
          </li>
        ))}
      </ul>
      {documents.length === 0 && <p className="text-ink-muted">No files yet.</p>}

      {editable && (
        <div className="flex flex-wrap items-center gap-2">
          <select className="field w-auto" aria-label="File type" value={kind} onChange={(e) => setKind(e.target.value)}>
            {catalogs?.document_kinds.map((k) => (
              <option key={k.value} value={k.value}>
                {k.label}
              </option>
            ))}
          </select>
          <input ref={input} type="file" className="sr-only" aria-label="Choose a file" onChange={(e) => pick(e.target.files?.[0])} />
          <IconButton showText variant="secondary" icon="upload" label={upload.isPending ? `Uploading ${Math.round(progress * 100)}%` : 'Add file'} disabled={upload.isPending} onClick={() => input.current?.click()} />
        </div>
      )}

      <ConfirmDialog
        open={removing !== null}
        title="Delete file"
        message={`Delete "${removing?.name}"? This cannot be undone.`}
        confirmLabel="Delete"
        danger
        busy={remove.isPending}
        onConfirm={() => removing && remove.mutate(removing.id)}
        onCancel={() => setRemoving(null)}
      />
    </Section>
  )
}
