import { afterEach, describe, expect, it, vi } from 'vitest'
import { OPERATOR_IDLE_MS, operatorHeaders, useOperator } from './operator'

describe('operator at a station', () => {
  afterEach(() => {
    useOperator.getState().clear()
    vi.useRealTimers()
  })

  it('is sent only when both are given, and forgotten when left alone', () => {
    vi.useFakeTimers()
    useOperator.getState().set({ code: '101' })
    expect(operatorHeaders()).toEqual({})

    useOperator.getState().set({ pin: '4321' })
    expect(operatorHeaders()).toEqual({ 'X-Operator-Code': '101', 'X-Operator-Pin': '4321' })

    vi.advanceTimersByTime(OPERATOR_IDLE_MS)
    expect(operatorHeaders()).toEqual({})
  })
})
