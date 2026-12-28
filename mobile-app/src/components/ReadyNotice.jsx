import { useEffect, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import Icon from './Icon.jsx'
import { resultOf, useStore } from '../store.jsx'

/** Tells a Market Official, on any screen, that the server PC has finished checking a cow. Each cow is announced once. */
export default function ReadyNotice() {
  const { me, ready } = useStore()
  const { pathname } = useLocation()
  const navigate = useNavigate()
  const official = me?.role === 'official'
  const place = `told-${me?.id}`
  const [news, setNews] = useState([])
  const ids = ready.map((c) => c.id).join()
  // Not over the camera and the forms. It appears when the person is done there.
  const busy = pathname.startsWith('/register/') && !pathname.startsWith('/register/submitted/')

  useEffect(() => {
    if (!official || busy) return
    const now = ids ? ids.split(',') : []
    const told = JSON.parse(localStorage.getItem(place) ?? '[]')
    const seen = now.filter((id) => pathname.endsWith(`/${id}`)) // this screen already shows the result
    const list = pathname === '/reviews' // so does the list
    // A cow that was sent back and corrected leaves this list, so it is announced again.
    localStorage.setItem(place, JSON.stringify(now))
    setNews((old) => (list ? [] : now.filter((id) => !seen.includes(id) && (old.includes(id) || !told.includes(id)))))
  }, [official, busy, ids, place, pathname])

  if (!official || busy || !news.length) return null
  const cow = news.length === 1 && ready.find((c) => c.id === news[0])
  return (
    <div role="status" className="fixed inset-x-12 bottom-92 z-40 mx-auto flex max-w-456 items-center gap-10 rounded-15 bg-official-dark py-8 pr-4 pl-14 text-white">
      <button type="button" onClick={() => { setNews([]); navigate(cow ? `/reviews/${cow.id}` : '/reviews') }} className="flex min-h-48 min-w-0 flex-1 items-center gap-10 text-left">
        <Icon name="check" size={21} className="shrink-0 text-official-pink" />
        <span className="flex min-w-0 flex-1 flex-col gap-2">
          <span className="type-strong">{cow ? `${cow.id} is ready to approve` : `${news.length} cows are ready to approve`}</span>
          <span className="type-small">{cow ? resultOf(cow) : 'The server PC has checked them'}</span>
        </span>
        <span className="shrink-0 text-[13px] font-semibold text-official-pink">Review</span>
      </button>
      <button type="button" aria-label="Close" onClick={() => setNews([])} className="flex size-48 shrink-0 items-center justify-center"><Icon name="close" size={18} /></button>
    </div>
  )
}
