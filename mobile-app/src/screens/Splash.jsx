import { useEffect } from 'react'
import { useNavigate } from 'react-router-dom'
import { homeOf, useStore } from '../store.jsx'
import { Logo } from '../components/Logo.jsx'
import { HomeBar, StatusBar } from '../components/Screen.jsx'

export default function Splash() {
  const navigate = useNavigate()
  const { me } = useStore()
  const next = me ? homeOf(me.role) : '/login' // stays logged in, so the app also opens without internet
  useEffect(() => {
    const timer = setTimeout(() => navigate(next, { replace: true }), 2500)
    return () => clearTimeout(timer)
  }, [navigate, next])

  return (
    <button type="button" aria-label="InCOWgnito. Continue" onClick={() => navigate(next, { replace: true })}
      className="bg-splash relative flex h-dvh w-full flex-col items-center overflow-hidden text-white">
      <StatusBar className="w-full" />
      <span className="flex-[246]" />
      <Logo size={152} radius={42} art={0.717} className="bg-maroon-dark shadow-[inset_0_0_0_1px_var(--color-maroon-soft)]" />
      <span className="mt-18 text-[43px] leading-52 font-bold tracking-[-0.029em]">InCOWgnito</span>
      <span className="mt-21 px-22 text-[15px] leading-18 text-blush">Secure. Smart. For a Better Livestock Future.</span>
      <span className="mt-60 flex items-center gap-7" aria-hidden="true">
        <span className="size-8 rounded-full bg-gold" />
        <span className="size-6 rounded-full bg-blush/40" />
        <span className="size-6 rounded-full bg-blush/40" />
      </span>
      <span className="flex-[259]" />
      <span className="type-eyebrow mb-30 text-blush">AI livestock registry</span>
      <HomeBar className="bg-blush" />
    </button>
  )
}
