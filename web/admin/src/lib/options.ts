import { api } from '../api'

/** The items behind a dropdown: the endpoint's `data`, or one list inside it. */
export async function fetchOptions(endpoint: string, pluck?: string): Promise<never[]> {
  const { data } = (await api.request('GET', endpoint as never)) as { data: unknown }

  return (pluck ? (data as Record<string, unknown>)[pluck] : data) as never[]
}
