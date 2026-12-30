import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react'
import { call, kept, NoConnection, readFile, SITE } from './api.js'
import { phone } from './phone.js'
import { useToast } from './components/Toast.jsx'

// The website's database is the source of everything. The phone keeps the last copy so it can be
// read without internet, and keeps new registrations until the server has received them.
export const homeOf = (role) => (role === 'official' ? '/official' : '/home')
export const isRegistered = (cow) => cow.status === 'Active' || cow.status === 'Inactive'
export const dateOf = (ms) => new Date(ms).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }).replace('Sept', 'Sep')
export const today = () => dateOf(Date.now())
export const timeNow = () => new Date().toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })
export const greeting = () => { const h = new Date().getHours(); return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening' }
export const peso = (n) => `₱${Number(n).toLocaleString('en-US')}`
/** The server PC is still identifying, describing or reading this cow. Only officials receive `check`. */
export const isChecking = (cow) => cow.status === 'Pending review' && Boolean(cow.check?.left.length)
/** The result in one line */
export const resultOf = ({ check = {}, breed, gender, duplicates }) => {
  const found = [check.breed || breed, (check.gender || gender || '').toLowerCase(), check.paper?.Number && `certificate ${check.paper.Number}`].filter(Boolean).join(', ')
  return `${found || 'Look at the photos'}${duplicates?.length ? '. It may be registered twice' : ''}`
}
export const VIEWS = ['front', 'back', 'left', 'right']

/** Random 6-digit PIN from the phone's secure random source */
export function newPin() {
  const box = new Uint32Array(1)
  do crypto.getRandomValues(box); while (box[0] >= 4_294_000_000)
  return String(box[0] % 1_000_000).padStart(6, '0')
}
const newKey = () => [...crypto.getRandomValues(new Uint8Array(16))].map((b) => b.toString(16).padStart(2, '0')).join('')

const nothing = { me: null, server: false, verifyUrl: '', apk: 0, cows: [], transfers: [], listings: [], saved: [], chats: [], users: [], reports: [], owners: [], claims: [], notices: [], refusals: [], messages: [], mail: false, verifiedThisWeek: 0 }
const signedOut = { token: null, state: nothing, numbers: [], lastSync: null }

/** A registration that is still only on this phone, shown like any other cow */
const asCow = (r) => ({
  id: r.id, breed: r.breed, gender: r.gender, purpose: r.purpose, status: r.error ? 'Not accepted' : 'Waiting to sync', sync: 'waiting', reason: r.error, contact: { email: r.email ?? '', phone: r.phone ?? '' }, photos: r.photos ?? {}, owner: r.ownerName, ownerId: r.ownerUser,
  place: r.place ?? '', placeCode: r.placeCode ?? '', enteredBy: r.enteredBy, enteredById: r.userId, date: dateOf(r.at), at: r.at, cert: r.cert ?? '', certType: r.certType, marks: [], history: [], health: [],
})

const Store = createContext(null)
if (new URLSearchParams(location.search).has('web')) sessionStorage.setItem('web', '1') // opened from the website
export const useStore = () => useContext(Store)

export function StoreProvider({ children }) {
  const toast = useToast()
  const [ready, setReady] = useState(false)
  const [data, setData] = useState(signedOut)
  const [queue, setQueue] = useState([]) // registrations waiting on this phone
  const [draft, setDraftNow] = useState(null) // the registration being filled in
  const [cache, setCache] = useState({}) // photos of own cows, for offline certificates
  const [pins, setPins] = useState({}) // shown once, kept in memory only
  const [plugged, setPlugged] = useState(navigator.onLine)
  const [reachable, setReachable] = useState(true)
  const [apk, setApk] = useState(0) // the newest Android app, for a phone where nobody is logged in
  const now = useRef({})
  now.current = { data, queue, draft }
  const online = plugged && reachable
  const { token } = data
  const state = useMemo(() => ({ ...nothing, ...data.state }), [data.state]) // a copy saved by an older app has fewer lists
  const me = state.me

  // ---- Saving on the phone ----
  const save = useCallback((next) => { now.current.data = next; setData(next); return kept.set('data', next).catch(() => {}) }, [])
  const saveQueue = useCallback((change) => {
    const next = change(now.current.queue)
    now.current.queue = next
    setQueue(next)
    return kept.set('queue', next)
  }, [])
  const setDraft = useCallback((change) => {
    const next = change && { ...now.current.draft, ...change }
    now.current.draft = next
    setDraftNow(next)
    kept.set('draft', next).catch(() => {})
  }, [])

  // ---- Asking the server ----
  const ask = useCallback(async (action, body, seconds) => {
    const used = now.current.data.token
    try {
      const answer = await call(used, action, body, seconds)
      setReachable(true)
      if (answer.state && now.current.data.token === used) {
        save({ ...now.current.data, state: answer.state, numbers: answer.numbers ?? now.current.data.numbers, lastSync: Date.now() })
      }
      return answer
    } catch (error) {
      if (error instanceof NoConnection) setReachable(false)
      // The log-in ended on the server. Waiting registrations stay on the phone for the next log-in.
      else if (error.login && now.current.data.token === used) save(signedOut)
      throw error
    }
  }, [save])
  /** Does something on the server. Shows the problem and returns null if it fails. */
  const act = useCallback(async (action, body, seconds) => {
    try { return await ask(action, body, seconds) } catch (error) { toast(error.message); return null }
  }, [ask, toast])

  const busy = useRef(null)
  /** Sends waiting registrations, then gets the newest records. Only one runs at a time. */
  const sync = useCallback((again = false) => {
    if (!now.current.data.token) return Promise.resolve({})
    busy.current ??= (async () => {
      const names = {}
      let sent = 0
      let refused = 0
      const mine = now.current.data.state.me.id
      for (const item of now.current.queue.filter((r) => r.userId === mine && (again || !r.error))) {
        const { userId, at, error, enteredBy, ownerName, ownerUser, ...body } = item // eslint-disable-line no-unused-vars
        try {
          const { id } = await ask('register', { ...body, owner: ownerName, ownerId: ownerUser }, 180)
          await saveQueue((q) => q.filter((r) => r.app_ref !== item.app_ref))
          names[item.id] = id
          sent += 1
          if (item.pin) setPins((p) => ({ ...p, [id]: item.pin }))
          if (id !== item.id) toast(`${item.id} was already used. The new number is ${id}`)
        } catch (problem) {
          if (problem instanceof NoConnection || problem.login) throw problem
          await saveQueue((q) => q.map((r) => (r.app_ref === item.app_ref ? { ...r, error: problem.message } : r)))
          refused += 1
          toast(problem.message)
        }
      }
      if (!sent) await ask('state')
      return { names, sent, refused }
    })().finally(() => { busy.current = null })
    return busy.current
  }, [ask, saveQueue, toast])

  // ---- Starting ----
  useEffect(() => {
    (async () => {
      localStorage.removeItem('incowgnito-sample-v1') // sample data of the first version
      const [d, q, dr, ph] = await Promise.all(['data', 'queue', 'draft', 'photos'].map((k) => kept.get(k).catch(() => null)))
      if (d) { now.current.data = d; setData(d) }
      if (q) { now.current.queue = q; setQueue(q) }
      if (dr) { now.current.draft = dr; setDraftNow(dr) }
      if (ph) setCache(ph)
      if (new URLSearchParams(location.search).has('web')) {
        try {
          const a = await call(null, 'website_session')
          await save({ token: a.token, state: a.state, numbers: a.numbers, lastSync: Date.now() })
        } catch { /* not logged in on the website: the app asks for the log-in */ }
        history.replaceState(null, '', location.pathname + location.hash)
      }
      setReady(true)
    })()
    const update = () => { setPlugged(navigator.onLine); if (navigator.onLine) setReachable(true) }
    window.addEventListener('online', update)
    window.addEventListener('offline', update)
    return () => { window.removeEventListener('online', update); window.removeEventListener('offline', update) }
  }, [save])

  useEffect(() => {
    if (!phone || !ready || token || !plugged) return
    const look = () => { if (phone.server() && document.visibilityState === 'visible') call(null, 'version').then((a) => setApk(a.apk)).catch(() => {}) }
    look()
    document.addEventListener('visibilitychange', look)
    return () => document.removeEventListener('visibilitychange', look)
  }, [ready, token, plugged])

  // For officials: cows with a finished check that they may decide, and the cows still being checked.
  const official = me?.role === 'official'
  const finished = useMemo(() => (official ? state.cows.filter((c) => c.status === 'Pending review' && c.check && !isChecking(c) && c.ownerId !== me.id) : []), [official, me, state.cows])
  const checking = official ? state.cows.filter(isChecking).map((c) => c.id + c.check.left.length).join() : ''
  // The Android program keeps looking while the app is closed, so it can notify the person.
  const readyIds = finished.map((c) => c.id).join()
  const lastNotice = state.notices[0]?.id ?? 0
  const lastChat = Math.max(0, ...state.chats.flatMap((c) => c.messages.map((m) => (m.own ? 0 : m.id ?? 0))))
  useEffect(() => { if (ready) phone?.watch(token ?? '', readyIds, Boolean(checking), lastNotice, lastChat) }, [ready, token, readyIds, checking, lastNotice, lastChat])
  // While the server PC is working, ask more often. This stops after 3 minutes without progress.
  useEffect(() => {
    if (!checking || !online) return
    let left = 36
    const timer = setInterval(() => { if (!left--) clearInterval(timer); else if (document.visibilityState === 'visible') sync().catch(() => {}) }, 5000)
    return () => clearInterval(timer)
  }, [checking, online, sync])

  // Connects by itself: at the start, when the internet returns, and every 20 seconds while the app is open.
  useEffect(() => {
    if (!ready || !token || !plugged) return
    const go = () => { if (document.visibilityState === 'visible') sync().catch(() => {}) }
    go()
    const timer = setInterval(go, 20_000)
    document.addEventListener('visibilitychange', go)
    return () => { clearInterval(timer); document.removeEventListener('visibilitychange', go) }
  }, [ready, token, plugged, sync])

  // Keeps the photos of the owner's approved cows, so their certificates also open offline.
  const wanted = me?.role === 'farmer' ? state.cows.filter(isRegistered).flatMap((c) => Object.values(c.photos)).join('\n') : ''
  useEffect(() => {
    if (!ready || !online || !token) return
    let here = true
    ;(async () => {
      const list = wanted.split('\n').filter(Boolean)
      const old = (await kept.get('photos').catch(() => null)) ?? {}
      const next = {}
      for (const url of list) {
        if (!here) return
        try { next[url] = old[url] ?? await readFile(await (await fetch(url)).blob()) } catch { /* tried again next time */ }
      }
      if (here) { setCache(next); kept.set('photos', next).catch(() => {}) }
    })()
    return () => { here = false }
  }, [ready, online, token, wanted])

  const value = useMemo(() => {
    const waitingItems = queue.filter((r) => r.userId === me?.id)
    const ids = new Set(waitingItems.map((r) => r.id))
    const cows = [...waitingItems.map(asCow), ...state.cows.filter((c) => !ids.has(c.id))]
    const isMine = (cow) => Boolean(me) && cow.ownerId === me.id
    const enter = async (action, body) => {
      const a = await call(null, action, body)
      if (a.choose) return { choose: a.choose } // a one-time password: nobody is logged in yet
      await save({ token: a.token, state: a.state, numbers: a.numbers, lastSync: Date.now() })
      setReachable(true)
      return a.state.me
    }
    return {
      ...state, apk: state.apk || apk, unread: state.notices.filter((n) => !n.read).length, unreadChats: state.chats.reduce((n, c) => n + (c.unread ?? 0), 0), cows, me, online, ready: finished, pins, draft, setDraft, act, isMine,
      waiting: waitingItems.length,
      refused: cows.filter((c) => c.sync && c.reason),
      lastSync: data.lastSync ? `${dateOf(data.lastSync) === today() ? 'Today' : dateOf(data.lastSync)}, ${new Date(data.lastSync).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}` : 'Not yet',
      myCows: cows.filter(isMine),
      findCow: (id) => cows.find((c) => c.id === id),
      src: (url) => (!online && cache[url]) || url,
      fromWebsite: sessionStorage.getItem('web') === '1',
      website: SITE,
      login: (email, password) => enter('login', { email, password, can_choose: true }),
      /** After a one-time password. Logs in with the new password. */
      choosePassword: (key, password, again) => enter('password_choose', { key, new: password, again }),
      logout: async () => {
        const [old, mine] = [now.current.data.token, me?.id]
        await saveQueue((q) => q.filter((r) => r.userId !== mine))
        setDraft(null)
        setPins({})
        setCache({})
        kept.set('photos', {}).catch(() => {})
        await save(signedOut)
        call(old, 'logout').catch(() => {})
      },
      /** Gets the newest records without a message on the screen */
      refresh: () => sync().catch(() => {}),
      syncNow: async () => {
        try {
          const { sent, refused } = await sync(true)
          if (refused) toast(`${refused} ${refused === 1 ? 'registration was' : 'registrations were'} not accepted. The reason is on the home page`)
          else toast(sent ? `${sent} ${sent === 1 ? 'registration' : 'registrations'} synced` : 'Everything is up to date')
        } catch (error) { toast(error.message) }
      },
      /** Saves the registration on the phone first, then sends it at once if the server can be reached. */
      submitCow: async () => {
        const { fix, photos, document, breed = '', gender = '', purpose = 'Breeding', cert = '', certType = '', owner, ownerId, place = '', placeCode = '', phone = '', email = '' } = now.current.draft ?? {}
        const used = new Set(now.current.queue.map((r) => r.id))
        const id = fix ?? now.current.data.numbers.find((n) => !used.has(n))
        if (!id) { toast('Connect to the internet once to get more reference numbers'); return null }
        const farmer = me.role === 'farmer'
        const item = {
          app_ref: newKey(), id, fix, photos, document, breed, gender, purpose, cert, certType, place, placeCode, phone, email, pin: fix ? undefined : newPin(),
          userId: me.id, at: Date.now(), enteredBy: me.name, ownerName: farmer ? me.name : owner, ownerUser: farmer ? me.id : ownerId ?? null,
        }
        try { await saveQueue((q) => [item, ...q]) } catch { toast('This phone has no free space left'); return null }
        if (item.pin) setPins((p) => ({ ...p, [id]: item.pin }))
        setDraft(null)
        if (!online) return id
        try {
          await busy.current?.catch(() => {})
          return (await sync()).names?.[id] ?? id
        } catch { return id }
      },
      /** Sends one registration again that the server did not accept. change: for example the corrected email */
      sendAgain: async (id, change) => {
        try {
          await busy.current?.catch(() => {})
          await saveQueue((q) => q.map((r) => (r.id === id && r.userId === me.id ? { ...r, ...change, error: undefined } : r)))
          const { sent } = await sync()
          if (sent) toast('The registration is sent')
        } catch (error) { toast(error.message) }
      },
      removeWaiting: (id) => saveQueue((q) => q.filter((r) => r.id !== id)),
      resetPin: async (id) => {
        const a = await act('pin_new', { id })
        if (a) setPins((p) => ({ ...p, [id]: a.pin }))
        return Boolean(a)
      },
    }
  }, [data, state, apk, me, finished, queue, online, pins, draft, cache, act, save, saveQueue, setDraft, sync, toast])

  return <Store.Provider value={value}>{ready && children}</Store.Provider>
}
