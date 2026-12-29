import { useNavigate } from 'react-router-dom'
import Icon from './Icon.jsx'
import { homeOf, useStore } from '../store.jsx'

export const Eyebrow = ({ children, className = 'text-maroon-soft' }) => <p className={`type-eyebrow ${className}`}>{children}</p>

/** Small label + big title + one line of help text */
export function Heading({ eyebrow, title, children, gap = 6, dark = false }) {
  return (
    <header className="flex flex-col" style={{ gap }}>
      {eyebrow && <Eyebrow className={dark ? 'text-gold' : undefined}>{eyebrow}</Eyebrow>}
      <h1 className={`type-title ${dark ? 'text-white' : 'text-ink'}`}>{title}</h1>
      {children && <p className={`type-body ${dark ? 'text-blush' : 'text-muted'}`}>{children}</p>}
    </header>
  )
}

export function SectionTitle({ children, aside, small = false, flush = false }) {
  return (
    <div className={`flex items-center justify-between gap-12 ${flush ? '' : '-mb-1 pt-1'}`}>
      <h2 className={`type-section ${small ? 'text-[16px] leading-19' : ''}`}>{children}</h2>
      {aside}
    </div>
  )
}

export function IconButton({ icon, label, tone = 'blush', className = '', ...props }) {
  const tones = { blush: 'bg-blush text-maroon', dark: 'bg-maroon-dark text-white' }
  return (
    <button type="button" aria-label={label} className={`touch flex size-44 shrink-0 items-center justify-center rounded-13 ${tones[tone]} ${className}`} {...props}>
      <Icon name={icon} size={21} />
    </button>
  )
}

/**
 * Back button with the name of the previous screen. Goes to the user's home page unless told otherwise.
 * href: a page of the website instead of a screen. title and from are for the website: the name of a page without a Heading, and of the page it goes back to.
 */
export function TopBar({ label = 'Home', to, href, dark = false, action, title, from }) { // eslint-disable-line no-unused-vars
  const navigate = useNavigate()
  const { me, fromWebsite } = useStore()
  if (fromWebsite && !to && !href) return action ? <div className="flex justify-end">{action}</div> : null // the website has no Home button
  return (
    <div className="flex h-44 shrink-0 items-center gap-10">
      <IconButton icon="back" label={`Back to ${label}`} tone={dark ? 'dark' : 'blush'} onClick={() => (href ? location.assign(href) : navigate(to ?? homeOf(me?.role)))} />
      <span className={`type-strong flex-1 ${dark ? 'text-white' : 'text-maroon'}`}>{label}</span>
      {action}
    </div>
  )
}
