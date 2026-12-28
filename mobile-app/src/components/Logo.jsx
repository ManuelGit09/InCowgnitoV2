import Icon from './Icon.jsx'

/** App logo: cow head inside gold scan corners. `art` is the width of the corners compared with the tile. */
export function Logo({ size, radius, art = 0.653, className = 'bg-maroon' }) {
  const scale = (size * art) / 109
  return (
    <span style={{ width: size, height: size, borderRadius: radius }}
      className={`relative flex shrink-0 items-center justify-center ${className}`}>
      <Icon name="scanCorners" scale={scale} className="text-gold" />
      <Icon name="cowHead" scale={scale} className="absolute text-paper" />
    </span>
  )
}

export function LogoRow({ size = 36, radius = 12, gap = 8, art = 0.617 }) {
  return (
    <div className="flex items-center" style={{ gap }}>
      <Logo size={size} radius={radius} art={art} />
      <span className="text-[19px] leading-23 font-bold text-maroon">InCOWgnito</span>
    </div>
  )
}
