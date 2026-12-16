import { axisTop } from '../lib/live'
import { hourLabel } from './floor/shared'

export interface Hour {
  hour: number
  output: number
  target: number | null
}

const HEIGHT = 180
const SLOT = 56
const LEFT = 40

/**
 * Pieces passed each hour as bars, the target as a mark across each bar. One series and one axis; a missed hour is
 * also written under the bar, so it does not rest on colour.
 */
export function HourChart({ hours, caption = 'Pieces passed each hour. The dark line across a bar is its target.', label = hourLabel }: { hours: Hour[]; caption?: string; label?: (hour: number) => string }) {
  const top = axisTop(hours.flatMap((h) => [h.output, h.target ?? 0]))
  const y = (value: number) => HEIGHT - (value / top) * HEIGHT
  const width = LEFT + hours.length * SLOT

  return (
    <figure className="space-y-1 overflow-x-auto">
      <figcaption className="text-sm text-ink-muted">{caption}</figcaption>
      <svg width={width} height={HEIGHT + 56} role="img" aria-label={caption} className="text-ink-muted">
        <g transform="translate(0 16)">
          {[0, 0.5, 1].map((share) => (
            <g key={share}>
              <line x1={LEFT} x2={width} y1={y(top * share)} y2={y(top * share)} className="stroke-line" />
              <text x={LEFT - 6} y={y(top * share) + 4} textAnchor="end" fontSize="11" fill="currentColor">
                {Math.round(top * share)}
              </text>
            </g>
          ))}
          {hours.map((h, i) => {
            const x = LEFT + i * SLOT + 14
            const height = HEIGHT - y(h.output)
            const radius = Math.min(4, height)
            const missed = h.target !== null && h.output < h.target

            return (
              <g key={h.hour}>
                <title>{`${label(h.hour)}: ${h.output} passed${h.target === null ? '' : `, target ${h.target}`}`}</title>
                <rect x={x - 14} y={0} width={SLOT} height={HEIGHT} fill="transparent" />
                <path d={`M${x} ${HEIGHT}v${radius - height}q0 -${radius} ${radius} -${radius}h${28 - 2 * radius}q${radius} 0 ${radius} ${radius}V${HEIGHT}z`} className="fill-primary-600" />
                {h.target !== null && <line x1={x - 6} x2={x + 34} y1={y(h.target)} y2={y(h.target)} strokeWidth="2" className="stroke-ink" />}
                <text x={x + 14} y={HEIGHT + 16} textAnchor="middle" fontSize="11" fill="currentColor">
                  {label(h.hour)}
                </text>
                <text x={x + 14} y={HEIGHT + 31} textAnchor="middle" fontSize="11" className={missed ? 'fill-danger' : 'fill-ink'}>
                  {missed ? `${h.output} low` : h.output}
                </text>
              </g>
            )
          })}
        </g>
      </svg>
    </figure>
  )
}
