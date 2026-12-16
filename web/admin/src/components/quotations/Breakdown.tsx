import { grid, type Quotation } from '../../lib/quotations'

/** Pieces by colour and size; `cell` styles both the screen and the printed table. */
export function BreakdownTable({ rows, cell }: { rows: Quotation['breakdown']; cell: string }) {
  if (rows.length === 0) return <p>No colour and size breakdown yet.</p>
  const g = grid(rows)

  return (
    <table className="border-collapse">
      <thead>
        <tr>
          <th className={cell}>Colour</th>
          {g.sizes.map((s) => (
            <th key={s} className={cell}>
              {s}
            </th>
          ))}
          <th className={cell}>Total</th>
        </tr>
      </thead>
      <tbody>
        {g.rows.map((r) => (
          <tr key={r.colour} className="break-inside-avoid">
            <td className={cell}>{r.colour}</td>
            {r.cells.map((q, i) => (
              <td key={g.sizes[i]} className={cell}>
                {q}
              </td>
            ))}
            <td className={cell}>{r.total}</td>
          </tr>
        ))}
        <tr className="font-bold">
          <td className={cell}>Total</td>
          {g.totals.map((q, i) => (
            <td key={g.sizes[i]} className={cell}>
              {q}
            </td>
          ))}
          <td className={cell}>{g.totals.reduce((a, b) => a + b, 0)}</td>
        </tr>
      </tbody>
    </table>
  )
}
