import { useId, useState } from 'react'
import Icon from './Icon.jsx'

const box = 'flex h-48 items-center rounded-12 bg-white outline-card focus-within:outline-active'
const control = 'h-full min-w-0 flex-1 bg-transparent text-[14px] leading-18 text-muted outline-none placeholder:text-muted'

const Label = ({ id, children }) => <label htmlFor={id} className="type-label leading-15 text-ink">{children}</label>

/** Text field. type="password" adds a working show/hide button. */
export function Field({ label, icon, trailing, type = 'text', readOnly, className = '', ...props }) {
  const id = useId()
  const [shown, setShown] = useState(false)
  const secret = type === 'password'
  return (
    <div className={`web-cell flex min-w-0 flex-col gap-5 ${className}`}>
      <Label id={id}>{label}</Label>
      <div className={`${box} ${icon ? '' : 'pl-13'}`}>
        {icon && <Icon name={icon} box={38} className="pl-5 text-maroon-soft" />}
        <input id={id} type={secret && shown ? 'text' : type} readOnly={readOnly} className={control} {...props} />
        {secret && (
          <button type="button" aria-label={shown ? 'Hide password' : 'Show password'} onClick={() => setShown(!shown)} className="touch flex h-full w-43 shrink-0 items-center justify-center text-maroon-soft">
            <Icon name={shown ? 'eyeOff' : 'eye'} />
          </button>
        )}
        {trailing && <Icon name={trailing} box={43} className="text-maroon-soft" />}
      </div>
    </div>
  )
}

export function SelectField({ label, options, className = '', ...props }) {
  const id = useId()
  return (
    <div className={`web-cell flex min-w-0 flex-col gap-5 ${className}`}>
      <Label id={id}>{label}</Label>
      <div className={`relative ${box}`}>
        <select id={id} className={`${control} appearance-none rounded-12 pr-43 pl-13`} {...props}>
          {options.map((o) => <option key={o}>{o}</option>)}
        </select>
        <Icon name="chevronDown" box={43} className="pointer-events-none absolute right-0 text-maroon-soft" />
      </div>
    </div>
  )
}

/** A choice from a long list. options: [[value, name], ...] */
export function ChooseField({ label, options, className = '', ...props }) {
  const id = useId()
  return (
    <div className={`web-cell flex min-w-0 flex-col gap-5 ${className}`}>
      <Label id={id}>{label}</Label>
      <div className={`relative ${box}`}>
        <select id={id} className={`${control} appearance-none rounded-12 pr-43 pl-13`} {...props}>
          <option value="">Choose</option>
          {options.map(([value, name]) => <option key={value} value={value}>{name}</option>)}
        </select>
        <Icon name="chevronDown" box={43} className="pointer-events-none absolute right-0 text-maroon-soft" />
      </div>
    </div>
  )
}

export function SearchField({ label, value, onChange, onFilter }) {
  return (
    <div className={`${box} web-search shrink-0`}>
      <Icon name="search" box={38} className="pl-5 text-maroon-soft" />
      <input type="search" aria-label={label} placeholder={label} value={value} onChange={(e) => onChange(e.target.value)} className={`${control} appearance-none`} />
      {onFilter && <button type="button" aria-label="Filters" onClick={onFilter} className="touch flex h-full w-43 shrink-0 items-center justify-center text-maroon-soft">
        <Icon name="filter" />
      </button>}
    </div>
  )
}
