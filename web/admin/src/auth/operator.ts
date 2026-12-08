import { create } from 'zustand'

/** How long a PIN stays after the last key press or request, so the next person does not work under it. */
export const OPERATOR_IDLE_MS = 120_000

interface OperatorState {
  code: string
  pin: string
  set: (values: { code?: string; pin?: string }) => void
  clear: () => void
}

let timer: ReturnType<typeof setTimeout> | undefined

/** The operator at a station computer. Memory only, like the tokens. */
export const useOperator = create<OperatorState>((set, get) => ({
  code: '',
  pin: '',
  set: (values) => {
    set(values)
    keepOperator()
  },
  clear: () => {
    clearTimeout(timer)
    if (get().code !== '' || get().pin !== '') set({ code: '', pin: '' })
  },
}))

function keepOperator(): void {
  clearTimeout(timer)
  timer = setTimeout(() => useOperator.getState().clear(), OPERATOR_IDLE_MS)
}

/** Sent with every request; the API asks for them only for station accounts. */
export function operatorHeaders(): Record<string, string> {
  const { code, pin } = useOperator.getState()
  if (code === '' || pin === '') return {}
  keepOperator()

  return { 'X-Operator-Code': code.trim(), 'X-Operator-Pin': pin }
}
