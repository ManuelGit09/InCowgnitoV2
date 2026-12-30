import { useEffect, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import Icon from './Icon.jsx'
import { phone } from '../phone.js'
import { today, useStore } from '../store.jsx'

/** Only in the Android app. newest: the version to install, or 0. waits: it is being downloaded by itself. here: it is downloaded, and is installed after the app is closed or when the person presses Install. */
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
  const here = Boolean(newest && state.ready === newest)
  return { ...state, ...step, newest, here, waits: Boolean(newest && state.auto && !here), start: () => { setStep({ percent: 0 }); phone.update(newest) } }
}

/** Downloads a new version when automatic updates are on, and says when it is ready. When they are off, it reminds the person. It can be closed until the next day. */
export default function UpdateNotice() {
  const { me, online } = useStore()
  const { auto, newest, here, waits, start } = useAppUpdate()
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const later = `${newest} ${today()}`
  const [closed, setClosed] = useState(() => localStorage.getItem('update-later'))
  // Many phones stop closed apps, so the open app does the downloading.
  useEffect(() => { if (waits && online) phone.prepare(newest) }, [waits, online, newest])
  if (!newest || waits || pathname === '/' || pathname === '/connect' || closed === later || pathname === '/update' || pathname.startsWith('/register/') || pathname.startsWith('/scan')) return null
  const close = () => { localStorage.setItem('update-later', later); setClosed(later) }
  return (
    <div role="status" className={`fixed inset-x-12 ${me ? 'bottom-92' : 'bottom-12'} z-30 mx-auto flex max-w-456 items-center gap-10 rounded-15 bg-maroon-dark py-8 pr-4 pl-14 text-white`}>
      <button type="button" onClick={() => { if (here) start(); navigate('/update') }} className="flex min-h-48 min-w-0 flex-1 items-center gap-10 text-left">
        <Icon name="download" size={21} className="shrink-0 text-blush" />
        <span className="flex min-w-0 flex-1 flex-col gap-2">
          <span className="type-strong">New version of the app</span>
          <span className="type-small">{here ? 'It is downloaded. Press Install.' : auto ? 'Your phone needs you to press Install.' : 'Automatic update is off. Please update it.'}</span>
        </span>
        <span className="shrink-0 text-[13px] font-semibold text-gold">{here ? 'Install' : 'Update'}</span>
      </button>
      <button type="button" aria-label="Remind me tomorrow" onClick={close} className="flex size-48 shrink-0 items-center justify-center"><Icon name="close" size={18} /></button>
    </div>
  )
}
