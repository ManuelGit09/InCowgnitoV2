import Icon from './Icon.jsx'

const tones = {
  blush: 'bg-blush text-maroon',
  white: 'bg-white text-maroon',
  cream: 'bg-cream text-maroon-dark',
  dark: 'bg-maroon-dark text-white',
}
const base = 'inline-flex h-26 shrink-0 items-center gap-4.5 rounded-full text-[11px] leading-13 font-semibold whitespace-nowrap'

export function Chip({ children, icon, tone = 'blush', as: Tag = 'span', className = '', ...props }) {
  return (
    <Tag className={`${base} ${Tag === 'button' ? 'touch-chip' : ''} ${icon ? 'pr-9.5 pl-8.5' : 'px-9'} ${tones[tone]} ${className}`} {...props}>
      {icon && <Icon name={icon} size={14} box={14} />}{children}
    </Tag>
  )
}

/** Filter chip that opens the phone's own list picker */
export function FilterChip({ label, options, value, onChange }) {
  return (
    <span className="relative inline-flex rounded-full focus-within:outline-2 focus-within:outline-maroon">
      <Chip icon="chevronDown">{value || label}</Chip>
      <select aria-label={label} value={value} onChange={(e) => onChange(e.target.value)} className="absolute -inset-y-11 inset-x-0 w-full cursor-pointer opacity-0">
        <option value="">{label}</option>
        {options.map((o) => <option key={o}>{o}</option>)}
      </select>
    </span>
  )
}

const statusTones = {
  ok: 'bg-ok-bg text-ok',
  warn: 'bg-warn-bg text-warn',
}
/** Small round number, such as how many messages are new */
export const Count = ({ n, label, className = 'bg-maroon' }) => n > 0 && (
  <span className={`flex h-18 min-w-18 shrink-0 items-center justify-center rounded-full px-5 text-[11px] leading-13 font-bold text-white tabular-nums ${className}`}>{n > 99 ? '99+' : n}<span className="sr-only"> {label}</span></span>
)

export const StatusTag = ({ tone, dot, children }) => (
  <span className={`inline-flex h-22 shrink-0 items-center gap-4 self-start rounded-11 px-8 text-[11px] leading-13 font-semibold whitespace-nowrap ${statusTones[tone]}`}>
    {dot && <span className="size-6 rounded-full bg-current" />}{children}
  </span>
)
