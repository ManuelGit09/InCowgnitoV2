import { useEffect, useMemo, useRef, useState, Fragment } from 'react'
import qrcode from 'qrcode-generator'
import Button from './Button.jsx'
import Screen from './Screen.jsx'
import { Chip } from './Chip.jsx'
import { Heading, IconButton, TopBar } from './Heading.jsx'
import { IconTile } from './Cards.jsx'
import { useFile } from './Photo.jsx'
import { useWebsite } from './Website.jsx'
import { homeOf, useStore } from '../store.jsx'

const statusLook = {
  Active: ['check', 'blush'], Registered: ['check', 'blush'], Completed: ['check', 'blush'], Rejected: ['close', 'blush'], Cancelled: ['close', 'blush'], Suspended: ['close', 'blush'],
  'Waiting to sync': ['sync', 'cream'], 'Not accepted': ['close', 'cream'], 'Needs correction': ['pencil', 'cream'],
}
/** One look for every status in the app. Anything not listed is still waiting. */
export function StatusChip({ status, onPhoto, ...props }) {
  const [icon, tone] = statusLook[status] ?? ['clock', 'cream']
  return <Chip icon={icon} tone={onPhoto ? 'white' : tone} {...props}>{status}</Chip>
}

/** Panel that slides over the bottom of the screen */
export function Sheet({ title, onClose, children }) {
  const box = useRef(null)
  useEffect(() => {
    box.current.focus()
    const close = (e) => e.key === 'Escape' && onClose()
    window.addEventListener('keydown', close)
    return () => window.removeEventListener('keydown', close)
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  return (
    <div className="sheet fixed inset-0 z-40 flex items-end justify-center bg-maroon-dark/50" onClick={onClose}>
      <div ref={box} tabIndex={-1} role="dialog" aria-modal="true" aria-label={title} onClick={(e) => e.stopPropagation()}
        className="flex max-h-[85dvh] w-full max-w-480 flex-col gap-13 overflow-y-auto rounded-t-[24px] bg-paper px-22 pt-20 pb-25 text-ink outline-none">
        <div className="flex items-center justify-between">
          <h2 className="type-section">{title}</h2>
          <IconButton icon="close" label="Close" onClick={onClose} />
        </div>
        {children}
      </div>
    </div>
  )
}

/**
 * Asks "Use camera" or "Upload a photo" before any photo is added.
 * const [question, ask] = usePhotoChoice(onFile); ask('Front of the cow'). onCamera opens the app's own camera instead of the phone's.
 */
export function usePhotoChoice(onFile, { accept, onCamera, upload = 'Upload a photo' } = {}) {
  const [asked, setAsked] = useState(null) // { title, about }
  const [input, choose] = useFile((file) => onFile(file, asked?.about), accept)
  const pick = (camera) => {
    const { about } = asked
    if (camera && onCamera) onCamera(about)
    else choose(camera)
    setAsked({ about }) // the answer still needs to know which photo it is
  }
  const question = (
    <Fragment key="photo-choice">
      {input}
      {asked?.title && (
        <Sheet title={asked.title} onClose={() => setAsked(null)}>
          <p className="type-body text-muted">How do you want to add this photo?</p>
          <Button icon="camera" className="w-full" onClick={() => pick(true)}>Use camera</Button>
          <Button variant="secondary" icon="upload" className="w-full" onClick={() => pick(false)}>{upload}</Button>
        </Sheet>
      )}
    </Fragment>
  )
  return [question, (title, about) => setAsked({ title, about })]
}

/** Row of chips where one is chosen. options: strings */
export const ChipPicker = ({ label, options, value, onChange }) => (
  <div role="radiogroup" aria-label={label} className="flex shrink-0 flex-wrap gap-7">
    {options.map((o) => (
      <Chip key={o} as="button" type="button" role="radio" aria-checked={o === value} onClick={() => onChange(o)} icon={o === value ? 'check' : undefined} tone={o === value ? 'blush' : 'white'}>{o}</Chip>
    ))}
  </div>
)

export const Empty = ({ icon, title, children }) => (
  <div className="flex shrink-0 flex-col items-center gap-10 rounded-18 bg-blush px-22 py-28 text-center">
    <IconTile icon={icon} size={62} radius={17} iconSize={33} className="bg-white text-maroon" />
    <p className="text-[15px] leading-18 font-semibold text-maroon">{title}</p>
    {children && <p className="type-small text-muted">{children}</p>}
  </div>
)

/** QR code holding the reference number only. The PIN is never inside it. */
export function QrCode({ value, size = 120 }) {
  const { path, count } = useMemo(() => {
    const qr = qrcode(0, 'M')
    qr.addData(value)
    qr.make()
    const n = qr.getModuleCount()
    let d = ''
    for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (qr.isDark(y, x)) d += `M${x} ${y}h1v1h-1z`
    return { path: d, count: n }
  }, [value])
  return (
    <svg role="img" aria-label={`QR code for ${value}`} width={size} height={size} viewBox={`-4 -4 ${count + 8} ${count + 8}`} shapeRendering="crispEdges" className="shrink-0 rounded-9 bg-white text-ink">
      <path d={path} fill="currentColor" />
    </svg>
  )
}

/** On or off, with one line of explanation */
export const Switch = ({ label, on, onChange, children }) => (
  <button type="button" role="switch" aria-checked={on} onClick={() => onChange(!on)} className="flex min-h-64 w-full shrink-0 items-center gap-14 rounded-15 bg-white px-14 py-11 text-left outline-card">
    <span className="flex min-w-0 flex-1 flex-col gap-3"><span className="type-strong">{label}: {on ? 'On' : 'Off'}</span><span className="type-small text-muted">{children}</span></span>
    <span aria-hidden="true" className={`flex h-28 w-48 shrink-0 items-center rounded-full p-3 ${on ? 'justify-end bg-maroon' : 'bg-muted'}`}><span className="size-22 rounded-full bg-white" /></span>
  </button>
)

/** Shown in place of any screen that needs internet */
export function NeedsInternet() {
  const { me } = useStore()
  const web = useWebsite()
  return (
    <Screen nav="none">
      <TopBar />
      <Heading eyebrow="Offline" title="You’re offline">This screen needs internet. It will open by itself when you reconnect.</Heading>
      <Empty icon="sync" title="Still available without internet">
        {me.role === 'farmer' ? 'Register a cow, and open your saved cows, certificates and chats.' : 'Register a cow for a farmer. It will sync when you reconnect.'}
      </Empty>
      {!web && <Button to={homeOf(me.role)} className="w-full">Back to Home</Button>}
    </Screen>
  )
}
