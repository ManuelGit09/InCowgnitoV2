import { useEffect } from 'react'
import { NavLink } from 'react-router-dom'
import Icon from './Icon.jsx'
import { Count } from './Chip.jsx'
import { useStore } from '../store.jsx'

const farmerTabs = [
  { id: 'home', label: 'Home', icon: 'home', to: '/home' },
  { id: 'cows', label: 'My Cows', icon: 'cow', to: '/cows' },
  { id: 'verify', label: 'Verify', icon: 'shield', to: '/verify' },
  { id: 'market', label: 'Market', icon: 'market', to: '/market' },
  { id: 'account', label: 'Account', icon: 'user', to: '/account' },
]
const officialTabs = [
  { id: 'home', label: 'Home', icon: 'home', to: '/official' },
  { id: 'reviews', label: 'Reviews', icon: 'clipboard', to: '/reviews' },
  { id: 'transfers', label: 'Transfers', icon: 'transfer', to: '/transfers' },
  { id: 'registry', label: 'Registry', icon: 'registry', to: '/registry' },
  { id: 'profile', label: 'Profile', icon: 'user', to: '/account' },
]
const tabs = { farmer: farmerTabs, official: officialTabs }

export default function BottomNav({ active, dark }) {
  const { me: { role }, ready, unreadChats, draft, setDraft } = useStore()
  // Screens with this menu are outside the registration steps. An unfinished correction is dropped
  // here, so it cannot overwrite the wrong cow. A new registration is kept to continue later.
  useEffect(() => { if (draft?.fix) setDraft(null) }, []) // eslint-disable-line react-hooks/exhaustive-deps
  const official = role !== 'farmer'
  const color = (on) => {
    if (official) return on ? 'text-official' : 'text-official-muted'
    if (dark) return 'text-white'
    return on ? 'text-maroon' : 'text-muted'
  }
  const pill = (on) => {
    if (!on) return ''
    return official ? 'bg-official-blush' : 'bg-blush text-maroon'
  }
  return (
    <nav aria-label="Main" className={`h-80 shrink-0 ${dark ? 'bg-maroon-dark' : 'bg-white'} ${official ? 'border-t border-official-line' : ''}`}>
      <ul className={`mx-auto grid max-w-560 grid-cols-5 ${official ? 'px-8 pt-9.5' : 'px-10 pt-8.5'}`}>
        {tabs[role].map((tab) => {
          const on = tab.id === active
          const body = (
            <>
              <span className={`relative flex items-center justify-center ${official ? 'h-25 w-43 rounded-11' : 'h-29 w-42 rounded-14'} ${pill(on)}`}>
                <Icon name={tab.icon} size={20} />
                {tab.id === 'reviews' && <Count n={ready.length} label="ready to approve" className="absolute -top-5 right-2 bg-official" />}
                {tab.id === 'market' && <Count n={unreadChats} label="new messages" className="absolute -top-5 right-2 bg-maroon" />}
              </span>
              <span className={`text-[10px] leading-12 whitespace-nowrap ${on ? 'font-bold' : 'font-medium'}`}>{tab.label}</span>
            </>
          )
          const style = `touch flex w-full flex-col items-center gap-3.5 ${color(on)}`
          return (
            <li key={tab.id}>
              <NavLink to={tab.to} className={style}>{body}</NavLink>
            </li>
          )
        })}
      </ul>
    </nav>
  )
}
