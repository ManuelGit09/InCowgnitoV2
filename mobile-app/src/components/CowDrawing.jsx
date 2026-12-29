import { useId } from 'react'
import { body, outline } from '../data/cowDrawing.js'

export const SIDES = { Right: 'Kanang panig (Right Side)', Left: 'Kaliwang panig (Left Side)' }
export const MARKS = ['Brand', 'Scar', 'Cowlick', 'Slit ear']
/** Brand and scar are drawn with a finger. Cowlick and slit ear are placed with one tap. */
export const isDrawn = (tool) => tool === 'Brand' || tool === 'Scar'

const spiral = 'M' + Array.from({ length: 73 }, (_, i) => {
  const turn = (i / 72) * 3 * 2 * Math.PI, r = 4 + (i / 72) * 30
  return `${(Math.cos(turn) * r).toFixed(1)} ${(Math.sin(turn) * r).toFixed(1)}`
}).join('L')

// Marks saved by the first version of the app had one place in percent.
export const pointsOf = (m) => m.points ?? [[m.x * 8, m.y * 5.73]]

/** Name of the body part at a place on the 800 x 573 drawing */
export function bodyPart(points, side) {
  const middle = (i) => points.reduce((sum, p) => sum + p[i], 0) / points.length
  const x = (side === 'Right' ? middle(0) : 800 - middle(0)) / 800
  const y = middle(1) / 573
  if (y > 0.62 && y < 0.7 && x > 0.22 && x < 0.52) return 'belly'
  if (y > 0.62) return x < 0.3 ? 'hind leg' : 'front leg'
  if (x > 0.72) return 'head'
  if (x > 0.68) return 'neck'
  if (x < 0.28) return y < 0.35 ? 'rump and hip' : 'thigh'
  if (x > 0.48) return y < 0.2 ? 'top of the shoulder' : 'shoulder'
  return y < 0.22 ? 'back' : y > 0.5 ? 'belly' : 'side of the body'
}

/** Lines under the drawing: the owner's marks, the marks found in the photos, then the coat patches */
export function markLines(side, marks = [], coat) {
  const own = marks.filter((m) => m.side === side).map((m) => `${m.tool}, ${bodyPart(pointsOf(m), side)} (drawn by owner)`)
  const patches = (coat?.[side].patches ?? []).map((p) => `${p.name} patch, ${p.area} (${p.percent}% of the side)`)
  const found = (coat?.[side].marks ?? []).map((m) => `${m.name}, ${m.area} (found in the photo)`)
  return [...new Set([...own, ...found]), ...patches]
}

function Mark({ mark }) {
  const points = pointsOf(mark)
  const line = { points: points.length > 1 ? points.join(' ') : `${points[0]} ${points[0]}`, fill: 'none', strokeLinecap: 'round', strokeLinejoin: 'round' }
  const at = `translate(${points[0]})`
  if (mark.tool === 'Brand') return <polyline {...line} stroke="#7a1020" strokeWidth="7" />
  // The thin light edge keeps the dashes visible on a dark coat.
  if (mark.tool === 'Scar') return <><polyline {...line} stroke="#fff" strokeOpacity=".55" strokeWidth="7" /><polyline {...line} strokeLinecap="butt" stroke="#3c1e23" strokeWidth="4" strokeDasharray="11 6" /></>
  if (mark.tool === 'Cowlick') return <path d={spiral} transform={at} fill="none" stroke="#1e3c8c" strokeWidth="3.5" strokeLinecap="round" />
  return <path d="M-12-13L0 11L12-13" transform={at} fill="none" stroke="#b00000" strokeWidth="4.5" strokeLinecap="round" strokeLinejoin="round" />
}

/** Form 53 drawing of one side of the cow, 800 x 573 units */
export default function CowDrawing({ side, coat, marks = [], ...props }) {
  const clip = useId()
  const mirror = side === 'Left' ? 'translate(800) scale(-1 1)' : undefined
  const look = coat?.[side]
  return (
    <svg viewBox="0 0 800 573" role="img" aria-label={`${SIDES[side]}: ${markLines(side, marks, coat).join('; ') || 'no marks'}`} {...props}>
      <clipPath id={clip}><path d={body} transform={mirror} /></clipPath>
      <g clipPath={`url(#${clip})`}>
        <rect width="800" height="573" fill={look?.base ?? '#fff'} />
        {look?.patches.map((p, i) => <path key={i} d={p.d} fill={p.color} fillRule="evenodd" />)}
      </g>
      <g transform={mirror}>
        <path d={outline} fill="none" stroke="#f3efe6" strokeOpacity=".8" strokeWidth="5" strokeLinejoin="round" />
        <path d={outline} fill="#211f2e" fillRule="evenodd" stroke="#211f2e" strokeWidth="1.6" strokeLinejoin="round" />
      </g>
      {look?.marks?.map((m) => <path key={m.id} d={m.d} fill={m.color} fillRule="evenodd" stroke={m.name === 'Brand' ? m.color : '#5a5055'} strokeWidth="1.5" strokeLinejoin="round" />)}
      {marks.filter((m) => m.side === side).map((m, i) => <Mark key={i} mark={m} />)}
    </svg>
  )
}
