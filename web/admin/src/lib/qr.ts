import qrcode from 'qrcode-generator'

/** A QR code as one SVG path on a `size` x `size` grid, including the four-module quiet zone scanners need. */
export function qrPath(text: string): { size: number; path: string } {
  const qr = qrcode(0, 'M')
  // UTF-8, so an order number with non-Latin characters survives the scan.
  qr.addData(String.fromCharCode(...new TextEncoder().encode(text)), 'Byte')
  qr.make()

  const count = qr.getModuleCount()
  let path = ''
  for (let row = 0; row < count; row++) {
    for (let column = 0; column < count; column++) {
      if (qr.isDark(row, column)) path += `M${column + 4} ${row + 4}h1v1h-1z`
    }
  }

  return { size: count + 8, path }
}
