import { Link } from 'react-router-dom'
import Icon from './Icon.jsx'

const variants = {
  primary: 'bg-maroon text-white',
  secondary: 'bg-white text-maroon outline-card',
  soft: 'bg-blush text-maroon',
  gold: 'bg-gold text-maroon',
}

/** 50px button. Give it `to` to make it a link. */
export default function Button({ children, icon, variant = 'primary', to, className = 'flex-1', ...props }) {
  const style = `type-strong flex h-50 shrink-0 items-center justify-center gap-8.5 whitespace-nowrap rounded-14 disabled:opacity-50 ${variants[variant]} ${className}`
  const body = <>{icon && <Icon name={icon} size={18} box={16} />}{children}</>
  return to
    ? <Link to={to} className={style} {...props}>{body}</Link>
    : <button type="button" className={style} {...props}>{body}</button>
}

/** Two or more buttons side by side in equal widths */
export const ButtonRow = ({ children, gap = 8 }) => <div className="web-buttons grid shrink-0 grid-cols-2" style={{ gap }}>{children}</div>
