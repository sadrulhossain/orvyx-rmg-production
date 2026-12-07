import { ApiError } from '@orvyx/api-client'
import { getValidToken, refreshTokens } from '../auth/oauth'
import { config } from './config'

/** Downloads `${endpoint}/export`. The request needs the bearer token, so a plain link would not work. */
export async function downloadCsv(endpoint: string, filename: string, retried = false): Promise<void> {
  const token = await getValidToken()
  const response = await fetch(`${config.apiBase().replace(/\/+$/, '')}${endpoint}/export`, {
    headers: { Accept: 'text/csv, application/json', ...(token ? { Authorization: `Bearer ${token}` } : {}) },
  })

  if (response.status === 401 && !retried && (await refreshTokens())) return downloadCsv(endpoint, filename, true)
  if (!response.ok) throw new ApiError(response.status, 'http_error', response.statusText)

  const url = URL.createObjectURL(await response.blob())
  const link = Object.assign(document.createElement('a'), { href: url, download: filename })
  link.click()
  URL.revokeObjectURL(url)
}

/** The lines of a refused import: "row 3: category_code is not a known material category." */
export function importErrors(error: unknown): string[] {
  if (!(error instanceof ApiError) || !error.details) return ['Could not import the file.']

  return Object.entries(error.details).flatMap(([key, messages]) => messages.map((m) => (key === 'file' ? m : `${key}: ${m}`)))
}
