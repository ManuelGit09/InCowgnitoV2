import { useState } from 'react'
import { topOf } from '../trends.js'

const HIGH = 160

/**
 * One series over time, as columns or as a line. Point, tap or use the arrow keys to read one day or month; the line above the chart says it.
 * points: { label, name }[], of: the key with the value, say: text for one point, about: the name of the chart for screen readers
 */
export default function TrendChart({ points, of, say, about, line = false }) {
  const [picked, setPicked] = useState(null)
  const at = Math.min(picked ?? points.length - 1, points.length - 1)
  const top = topOf(Math.max(...points.map((p) => p[of])))
  const middle = (i) => ((i + 0.5) / points.length) * 100
  const every = Math.ceil(points.length / 6)
  const point = (e) => {
    const box = e.currentTarget.getBoundingClientRect()
    setPicked(Math.max(0, Math.min(points.length - 1, Math.floor(((e.clientX - box.left) / box.width) * points.length))))
  }
  const key = (e) => {
    const to = { ArrowLeft: at - 1, ArrowRight: at + 1, Home: 0, End: points.length - 1 }[e.key]
    if (to === undefined) return
    e.preventDefault()
    setPicked(Math.max(0, Math.min(points.length - 1, to)))
  }
  return (
    <figure className="flex flex-col gap-12">
      <figcaption aria-live="polite" className="type-small min-h-30 text-muted"><b className="text-ink">{points[at].name}:</b> {say(points[at])}</figcaption>
      <div className="flex">
        <div aria-hidden="true" className="relative w-30 shrink-0" style={{ height: HIGH }}>
          {[0, 1, 2, 3, 4].map((n) => <span key={n} className="absolute right-8 -translate-y-1/2 text-[11px] leading-13 text-muted tabular-nums" style={{ top: HIGH - (n * HIGH) / 4 }}>{(top / 4) * n}</span>)}
        </div>
        <div className="mr-12 min-w-0 flex-1">
          <div role="group" aria-label={`${about}. Use the arrow keys to read each value.`} tabIndex={0} onKeyDown={key} onPointerMove={point} onPointerDown={point} className="relative cursor-crosshair touch-pan-y" style={{ height: HIGH }}>
            {[0, 1, 2, 3, 4].map((n) => <span key={n} className={`absolute inset-x-0 h-1 ${n ? 'bg-line' : 'bg-muted/50'}`} style={{ top: HIGH - (n * HIGH) / 4 }} />)}
            <span className="absolute inset-y-0 rounded-[4px] bg-blush/60" style={{ left: `${(at / points.length) * 100}%`, width: `${100 / points.length}%` }} />
            {line
              ? <>
                <svg viewBox={`0 0 100 ${HIGH}`} preserveAspectRatio="none" aria-hidden="true" className="absolute inset-0 size-full overflow-visible">
                  <polyline points={points.map((p, i) => `${middle(i)},${HIGH - (p[of] / top) * HIGH}`).join(' ')} fill="none" stroke="var(--color-maroon)" strokeWidth="2" strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
                </svg>
                <span className="absolute size-10 -translate-x-1/2 -translate-y-1/2 rounded-full bg-maroon ring-2 ring-white" style={{ left: `${middle(at)}%`, top: HIGH - (points[at][of] / top) * HIGH }} />
              </>
              : points.map((p, i) => <span key={p.name} className="absolute bottom-0 max-w-24 -translate-x-1/2 rounded-t-[4px] bg-maroon" style={{ left: `${middle(i)}%`, width: `calc(${100 / points.length}% - 2px)`, height: (p[of] / top) * HIGH }} />)}
          </div>
          <div aria-hidden="true" className="relative mt-6 h-14">
            {points.map((p, i) => (points.length - 1 - i) % every === 0 && <span key={p.name} className="absolute -translate-x-1/2 text-[11px] leading-13 whitespace-nowrap text-muted" style={{ left: `${middle(i)}%` }}>{p.label}</span>)}
          </div>
        </div>
      </div>
    </figure>
  )
}

/** Names with their count and share. rows: [name, count][] */
export function ShareBars({ rows, empty = 'Nothing to show yet.' }) {
  const total = rows.reduce((sum, [, n]) => sum + n, 0)
  const most = Math.max(1, ...rows.map(([, n]) => n))
  if (!total) return <p className="type-small text-muted">{empty}</p>
  return (
    <ul className="flex flex-col gap-12">
      {rows.map(([name, n]) => (
        <li key={name} className="flex flex-col gap-6">
          <span className="flex justify-between gap-10 text-[13px] leading-16"><span className="min-w-0 font-medium">{name}</span><span className="shrink-0 font-bold tabular-nums">{n} <span className="font-medium text-muted">({Math.round((n / total) * 100)}%)</span></span></span>
          <span className="flex h-8 rounded-[4px] bg-paper"><span className="rounded-r-[4px] bg-maroon" style={{ width: `${(n / most) * 100}%` }} /></span>
        </li>
      ))}
    </ul>
  )
}
