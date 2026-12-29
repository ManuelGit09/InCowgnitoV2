import { useEffect, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import Icon from './Icon.jsx'
import { phone } from '../phone.js'
import { today, useStore } from '../store.jsx'

/** Only in the Android app. newest: the version to install, or 0. waits: the phone installs it by itself after the app is closed. */
export function useAppUpdate() {
  const { apk } = useStore()
  const [state, setState] = useState(() => phone?.updateState())
  const [step, setStep] = useState({}) // { percent } or { problem }
  useEffect(() => {
    if (!phone) return
    const news = (e) => { setState(phone.updateState()); setStep(e.detail) }
    const back = () => setState(phone.updateState()) // it can change while the app is closed
    window.addEventListener('app-update', news)
    document.addEventListener('visibilitychange', back)
    return () => { window.removeEventListener('app-update', news); document.removeEventListener('visibilitychange', back) }
  }, [])
  const newest = phone && apk > phone.version ? apk : 0
  return { ...state, ...step, newest, waits: Boolean(newest && state.auto && state.tap !== newest), start: () => { setStep({ percent: 0 }); phone.update(newest) } }
}

/** Reminds the person of a new version when automatic updates are off. It can be closed until the next day. */
export default function UpdateNotice() {
  const { me } = useStore()
  const { auto, newest, waits } = useAppUpdate()
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const later = `${newest} ${today()}`
  const [closed, setClosed] = useState(() => localStorage.getItem('update-later'))
  if (!me || !newest || waits || closed === later || pathname === '/update' || pathname.startsWith('/register/') || pathname.startsWith('/scan')) return null
  const close = () => { localStorage.setItem('update-later', later); setClosed(later) }
  return (
    <div role="status" className="fixed inset-x-12 bottom-92 z-30 mx-auto flex max-w-456 items-center gap-10 rounded-15 bg-maroon-dark py-8 pr-4 pl-14 text-white">
      <button type="button" onClick={() => navigate('/update')} className="flex min-h-48 min-w-0 flex-1 items-center gap-10 text-left">
        <Icon name="download" size={21} className="shrink-0 text-blush" />
        <span className="flex min-w-0 flex-1 flex-col gap-2">
          <span className="type-strong">New version of the app</span>
          <span className="type-small">{auto ? 'Your phone needs you to press Install.' : 'Automatic update is off. Please update it.'}</span>
        </span>
        <span className="shrink-0 text-[13px] font-semibold text-gold">Update</span>
      </button>
      <button type="button" aria-label="Remind me tomorrow" onClick={close} className="flex size-48 shrink-0 items-center justify-center"><Icon name="close" size={18} /></button>
    </div>
  )
}
