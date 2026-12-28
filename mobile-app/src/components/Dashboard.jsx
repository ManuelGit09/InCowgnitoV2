import { useState } from 'react'
import { IconTile } from './Cards.jsx'

/** White dashboard section of the farmer home */
export const DashCard = ({ children, className = 'py-14' }) => (
  <section className={`flex shrink-0 flex-col rounded-13 bg-white px-14 outline-card ${className}`}>{children}</section>
)

const numberTones = { warn: 'text-warn', ok: 'text-ok', maroon: 'text-maroon' }

/** Grey tile with a large number */
export const StatTile = ({ value, label, tone = 'maroon' }) => (
  <div className="flex h-57 flex-col gap-2 rounded-9 bg-paper px-8 pt-8.5">
    <span className={`text-[19px] leading-23 font-bold ${numberTones[tone]}`}>{value}</span>
    <span className="type-small font-medium text-muted">{label}</span>
  </div>
)

export const DashItem = ({ icon, title, children, gap = 9 }) => (
  <div className="flex items-start" style={{ gap }}>
    <IconTile icon={icon} size={34} radius={10} iconSize={19} />
    <div className="flex min-w-0 flex-col gap-4">
      <p className="text-[13px] leading-16 font-semibold">{title}</p>
      <p className="type-small text-muted">{children}</p>
    </div>
  </div>
)

/** Line of text with a + button that opens more content */
export function Expander({ title, children }) {
  const [open, setOpen] = useState(false)
  return (
    <div className="mt-11 border-t border-line pt-11">
      <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="touch flex h-44 w-full items-center justify-between text-[13px] leading-16 font-semibold text-maroon">
        {title}
        <span className="flex size-26 items-center justify-center rounded-8 bg-blush text-[15px] leading-18 font-bold">{open ? '−' : '+'}</span>
      </button>
      {open && <p className="type-small pb-4 text-muted">{children}</p>}
    </div>
  )
}
