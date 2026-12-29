import { useState } from 'react'

const STEP = 0.0002 // degrees, see database/places.py
// One colour from light to dark: more cows is darker. White means no cows.
const LEVELS = [[1, '#d9a9b9', '1 or 2'], [3, '#b9728a', '3 to 9'], [10, '#8d4059', '10 to 29'], [30, '#481326', '30 or more']]
const colorOf = (n) => LEVELS.findLast(([from]) => n >= from)?.[1] ?? '#ffffff'

export const cowsText = (n) => `${n} ${n === 1 ? 'cow' : 'cows'}`

/**
 * map: { box, shapes } from public/places/map. areas: { code: { name, count, lon, lat } }.
 * The same numbers are in the list next to the map, so nobody needs the colours or a mouse.
 */
export default function CattleMap({ map, areas, picked, onPick, label }) {
  const [over, setOver] = useState(null)
  const [west, south, east, north] = map.box
  const flat = Math.cos((((south + north) / 2) * Math.PI) / 180) // a degree of longitude is shorter than one of latitude
  const [w, h] = [((east - west) / STEP) * flat, (north - south) / STEP]
  const size = Math.max(w, h)
  const point = ({ lon, lat }) => [((lon - west) / STEP) * flat, (north - lat) / STEP]
  const font = size / 36
  const shapes = Object.entries(map.shapes)
  // The names, where there is room. Areas with the most cows come first.
  const named = shapes.map(([code]) => ({ code, ...areas[code] })).sort((a, b) => b.count - a.count)
    .reduce((kept, a) => {
      const [middle, y] = point(a), half = a.name.length * font * 0.3
      const x = Math.min(Math.max(middle, half), w - half) // stays inside the picture
      const free = kept.every((k) => Math.abs(k.y - y) > font * 1.2 || Math.abs(k.x - x) > k.half + half)
      return free ? [...kept, { ...a, x, y, half }] : kept
    }, [])
  const shown = areas[over] ?? areas[picked]
  // The chosen area is drawn last, so its line stays on top.
  const order = [...shapes].sort(([a], [b]) => (a === picked) - (b === picked))
  return (
    <figure className="web-side flex shrink-0 flex-col gap-10 rounded-17 bg-white p-13 outline-card">
      <svg viewBox={`${-size * 0.02} ${-size * 0.02} ${w + size * 0.04} ${h + size * 0.04}`} role="img" aria-label={label} className="max-h-[520px] w-full">
        <g transform={`scale(${flat} 1)`}>
          {order.map(([code, path]) => (
            <path key={code} d={path} fill={colorOf(areas[code]?.count ?? 0)} fillRule="evenodd" vectorEffect="non-scaling-stroke"
              stroke={code === picked ? '#252333' : over === code ? '#651c32' : '#b9a5ad'} strokeWidth={code === picked || over === code ? 2.5 : 1} strokeLinejoin="round"
              className="cursor-pointer" onClick={() => onPick(code)} onPointerEnter={() => setOver(code)} onPointerLeave={() => setOver(null)}>
              <title>{`${areas[code]?.name ?? ''}: ${cowsText(areas[code]?.count ?? 0)}`}</title>
            </path>
          ))}
        </g>
        {named.map((a) => (
          <text key={a.code} x={a.x} y={a.y} textAnchor="middle" dominantBaseline="middle" fontSize={font} fontWeight="700" fill="#252333" stroke="#fff" strokeWidth={size / 170} paintOrder="stroke" className="pointer-events-none">{a.name}</text>
        ))}
      </svg>
      <p role="status" className="type-strong min-h-18">{shown ? `${shown.name}: ${cowsText(shown.count)}` : 'Choose an area on the map or in the list'}</p>
      <ul aria-label="Colours of the map" className="flex flex-wrap gap-x-13 gap-y-6">
        {[[0, '#ffffff', 'No cows'], ...LEVELS].map(([from, color, text]) => (
          <li key={from} className="type-small flex items-center gap-6 text-muted"><span className="size-13 rounded-2 outline-1 outline-[#b9a5ad]" style={{ background: color }} />{text}</li>
        ))}
      </ul>
      <figcaption className="type-small text-muted">Boundaries: NAMRIA and PSA, through OCHA (CC BY-IGO).</figcaption>
    </figure>
  )
}
