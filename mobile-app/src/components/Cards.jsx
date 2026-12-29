import { Link } from 'react-router-dom'
import Icon from './Icon.jsx'
import { Chip } from './Chip.jsx'

/** Coloured message box with an icon */
export function Notice({ icon, title, children, tone = 'blush' }) {
  return (
    <div className={`type-small flex shrink-0 items-center rounded-13 py-10 pr-14 text-maroon-dark ${tone === 'warning' ? 'bg-cream' : 'bg-blush'}`}>
      <Icon name={icon} size={19} box={38} className="text-maroon" />
      <div className="flex min-w-0 flex-col gap-3">
        <p className="font-bold">{title}</p>
        <p>{children}</p>
      </div>
    </div>
  )
}

/** White card with label/value rows. rows: [label, value][] */
export function InfoCard({ rows, rowHeight = 33 }) {
  const tall = rowHeight > 33
  return (
    <dl className={`shrink-0 rounded-15 bg-white px-13 outline-card ${tall ? 'pt-4 pb-3' : 'pt-5 pb-4'}`}>
      {rows.map(([label, value]) => (
        <div key={label} style={{ height: rowHeight }} className="flex items-center justify-between gap-12 border-b border-line last:border-transparent">
          <dt className="type-small font-medium text-muted">{label}</dt>
          <dd className="text-right text-[13px] leading-16 font-semibold text-ink">{value}</dd>
        </div>
      ))}
    </dl>
  )
}

export const IconTile = ({ icon, size = 44, radius = 13, iconSize = 21, className = 'bg-blush text-maroon' }) => (
  <span style={{ width: size, height: size, borderRadius: radius }} className={`flex shrink-0 items-center justify-center ${className}`}>
    <Icon name={icon} size={iconSize} />
  </span>
)

/** 64px row: icon, title, details and an optional arrow. `compact` is the smaller dashboard style. */
export function ListRow({ icon, title, children, to, href, onClick, compact = false }) {
  const Tag = to ? Link : href ? 'a' : onClick ? 'button' : 'div'
  const go = to ? { to } : href ? { href, target: '_blank', rel: 'noreferrer' } : onClick ? { type: 'button', onClick } : {}
  return (
    <Tag {...go}
      className={`web-cell flex h-64 w-full shrink-0 items-center gap-10 bg-white text-left outline-card ${compact ? 'rounded-13 px-11' : 'rounded-15 pr-15 pl-10'}`}>
      <IconTile icon={icon} size={compact ? 34 : 44} radius={compact ? 10 : 13} iconSize={compact ? 19 : 21} />
      <span className={`flex min-w-0 flex-1 flex-col ${compact ? '-mt-2 gap-4' : 'gap-2'}`}>
        <span className={compact ? 'text-[13px] leading-16 font-semibold' : 'type-strong'}>{title}</span>
        {children && <span className="type-small truncate text-muted">{children}</span>}
      </span>
      {(to || href || onClick) && <Icon name="chevronRight" size={18} className="text-maroon" />}
    </Tag>
  )
}

/** Type A / Type B choice */
export function CertificateTypePicker({ value, onChange }) {
  const types = [['Type A', 'Katibayan ng Pagmamay-ari'], ['Type B', 'Katibayan ng Paglilipat']]
  return (
    <div role="radiogroup" aria-label="Certificate type" className="flex shrink-0 flex-col gap-8">
      {types.map(([name, detail]) => {
        const on = value === name
        return (
          <button key={name} type="button" role="radio" aria-checked={on} onClick={() => onChange(name)}
            className={`flex h-56 items-center rounded-13 pr-10 text-left ${on ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
            <Icon name={on ? 'check' : 'doc'} size={19} box={38} className="text-maroon" />
            <span className="flex min-w-0 flex-1 flex-col gap-2.5">
              <span className="type-strong">{name}</span>
              <span className="type-small text-muted">{detail}</span>
            </span>
            {on && <Chip tone="white">Selected</Chip>}
          </button>
        )
      })}
    </div>
  )
}

/** Small preview of the paper certificate used by the scanner */
export function CertificatePreview({ blank }) {
  const line = 'text-[8px] leading-10 font-medium text-muted'
  return (
    <div className="h-94 w-184 shrink-0 rounded-5 bg-white px-12 pt-8.5 shadow-[0_4px_12px_rgb(72_19_38/0.12)]">
      <p className="text-[8px] leading-10 font-bold tracking-[0.05em] whitespace-nowrap text-maroon-soft">MUNICIPAL LIVESTOCK REGISTRY</p>
      <p className="mt-5 text-[9px] leading-11 font-bold text-maroon">Katibayan ng Pagmamay-ari</p>
      <hr className="mt-3.5 border-line" />
      <p className={`mt-4.5 ${line}`}>Certificate No. {blank ? '—' : 'A-2026-01852'}</p>
      <p className={`mt-4 ${line}`}>Registered owner: {blank ? '—' : 'Maria Reyes'}</p>
      <p className={`mt-4 ${line}`}>Issuing office: {blank ? '—' : 'Tarlac City'}</p>
      <hr className="mt-3 border-line" />
    </div>
  )
}

/** Progress header of the registration steps */
export function Stepper({ step }) {
  return (
    <ol className="grid shrink-0 grid-cols-3 gap-7">
      {['Photos', 'Document', 'Details'].map((name, i) => {
        const done = i < step
        return (
          <li key={name} aria-current={i + 1 === step ? 'step' : undefined} className={`flex flex-col gap-6 ${done ? 'text-maroon' : 'text-muted'}`}>
            <span className={`h-3 rounded-full ${done ? 'bg-maroon' : 'bg-blush'}`} />
            <span className="text-[11px] leading-13 font-semibold whitespace-pre">0{i + 1}  {name}</span>
          </li>
        )
      })}
    </ol>
  )
}
