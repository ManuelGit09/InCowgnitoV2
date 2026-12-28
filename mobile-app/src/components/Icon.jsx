import { icons } from './iconPaths.js'

/** Icon from the design. `size` is the Figma icon size; `box` centres it in a fixed-width slot. */
export default function Icon({ name, size: wanted, scale: exact, box, stretch, className = '' }) {
  const { w, h, d, evenOdd, size: drawn } = icons[name]
  const scale = exact ?? (wanted && drawn ? wanted / drawn : 1)
  const size = stretch ? { width: '100%', height: '100%' } : { width: w * scale, height: h * scale }
  const svg = (
    <svg viewBox={`0 0 ${w} ${h}`} {...size} aria-hidden="true" className={`block shrink-0 overflow-visible ${box ? '' : className}`}
      preserveAspectRatio={stretch ? 'none' : undefined}>
      <path d={d} fill="currentColor" fillRule={evenOdd ? 'evenodd' : undefined} />
    </svg>
  )
  if (!box) return svg
  return <span style={{ width: box }} className={`flex shrink-0 items-center justify-center ${className}`}>{svg}</span>
}
