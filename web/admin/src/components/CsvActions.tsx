import { useMutation } from '@tanstack/react-query'
import { useRef, useState } from 'react'
import { downloadCsv, importErrors } from '../lib/csv'
import { uploadFile } from '../lib/upload'
import { Modal } from './ConfirmDialog'
import { IconButton } from './IconButton'
import { toast } from './Toast'

/** Export and import buttons for a list screen. An import is all or nothing; refused rows are listed. */
export function CsvActions({ endpoint, name, canImport, onImported }: { endpoint: string; name: string; canImport: boolean; onImported: () => void }) {
  const input = useRef<HTMLInputElement>(null)
  const [problems, setProblems] = useState<string[] | null>(null)

  const upload = useMutation({
    mutationFn: (file: File) => uploadFile(`${endpoint}/import`, file, () => {}, { field: 'file' }) as Promise<{ data: { created: number; updated: number } }>,
    onSuccess: ({ data }) => {
      toast.success(`Imported: ${data.created} added, ${data.updated} updated`)
      onImported()
    },
    onError: (error) => setProblems(importErrors(error)),
  })

  return (
    <>
      <IconButton showText variant="secondary" icon="file-text" label="Export CSV" onClick={() => void downloadCsv(endpoint, `${name}.csv`).catch(() => toast.error('Could not export'))} />
      {canImport && (
        <>
          <IconButton showText variant="secondary" icon="upload" label="Import CSV" disabled={upload.isPending} onClick={() => input.current?.click()} />
          <input
            ref={input}
            type="file"
            accept=".csv,text/csv"
            className="hidden"
            aria-label="CSV file"
            onChange={(e) => {
              const file = e.target.files?.[0]
              // Cleared so the same, corrected file can be picked again.
              e.target.value = ''
              if (file) upload.mutate(file)
            }}
          />
        </>
      )}
      <Modal size="lg" open={problems !== null} title="Nothing was imported" onClose={() => setProblems(null)}>
        <ul className="max-h-80 space-y-1 overflow-y-auto text-danger">
          {problems?.map((line) => <li key={line}>{line}</li>)}
        </ul>
        <div className="flex justify-end pt-3">
          <IconButton showText variant="secondary" icon="x" label="Close" onClick={() => setProblems(null)} />
        </div>
      </Modal>
    </>
  )
}
