import { describe, expect, it } from 'vitest'
import { qrPath } from './qr'

describe('bundle ticket QR code', () => {
  it('draws a square code with a quiet zone', () => {
    const { size, path } = qrPath('PO-1#1')

    expect(size).toBe(21 + 8) // the smallest QR version
    expect(path.startsWith('M4 4h1v1h-1z')).toBe(true) // corner of the first finder pattern
    expect(path).not.toMatch(/M[0-3] |M\d+ [0-3]h/)
  })

  it('differs from one bundle to the next', () => {
    expect(qrPath('PO-1#1').path).not.toBe(qrPath('PO-1#2').path)
  })
})
