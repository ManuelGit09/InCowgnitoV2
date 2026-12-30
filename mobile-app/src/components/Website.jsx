import { Children, useEffect, useSyncExternalStore } from 'react'
import { Link, useLocation } from 'react-router-dom'
import { Avatar } from './Photo.jsx'
import { Heading, TopBar } from './Heading.jsx'
import { useStore } from '../store.jsx'

// The screens as website pages: the same menu, banner and white cards as the Overview in dashboard.php.
// Used when a screen is opened from the website on a computer. Phones and the Android app keep the app's look.
const wide = matchMedia('(min-width: 861px)')
const listen = (change) => { wide.addEventListener('change', change); return () => wide.removeEventListener('change', change) }
export function useWebsite() {
  const { fromWebsite } = useStore()
  return useSyncExternalStore(listen, () => wide.matches) && fromWebsite
}

/** Screens that the website has as its own page */
const twins = {
  '/': 'overview', '/login': 'overview', '/home': 'overview', '/official': 'overview', // dashboard.php opens the log-in when needed
  '/cows': 'my_cows', '/reviews': 'reviews', '/account': 'account', '/users': 'people', '/register/owner': 'registry', '/notices': 'notices', '/history': 'history', '/messages': 'messages', '/rejected': 'rejected',
}
export const websitePage = (path) => {
  const review = path.match(/^\/reviews\/(.+)$/)
  if (review) return `dashboard.php?section=reviews&id=${review[1]}`
  const past = path.match(/^\/history\/(.+)$/)
  if (past) return `dashboard.php?section=history&search=${past[1]}`
  return twins[path] && `dashboard.php?section=${twins[path]}`
}

/** The same menu as $menu and $app_pages in dashboard.php: [address or section, icon, name, count] */
const menuFor = (role, waiting, mine, unread, texts, chats) => (role === 'farmer'
  ? [
    [['overview', 'fa-home', 'Overview'], ['registry', 'fa-plus-circle', 'Pre-register a cow'], ['my_cows', 'fa-cow', 'My Cows', mine], ['notices', 'fa-bell', 'Notifications', unread], ['history', 'fa-history', 'Action history'], ['account', 'fa-user-cog', 'Account']],
    'Buy, sell and check',
    [['/market', 'fa-store', 'Marketplace'], ['/chats', 'fa-comments', 'Messages', chats], ['/transfers', 'fa-exchange-alt', 'Transfers'], ['/claim', 'fa-receipt', 'Add a cow by receipt'], ['/verify/reference', 'fa-shield-alt', 'Verify ownership']],
  ] : [
    [['overview', 'fa-home', 'Overview'], ['reviews', 'fa-clipboard-check', 'Cows to approve', waiting], ['registry', 'fa-plus-circle', 'Register for a farmer'], ...(mine ? [['my_cows', 'fa-cow', 'My Cows', mine]] : []), ['notices', 'fa-bell', 'Notifications', unread], ['messages', 'fa-envelope', 'Messages to owners', texts], ['history', 'fa-history', 'Action history'], ['people', 'fa-user-shield', 'Accounts'], ['account', 'fa-user-cog', 'My account']],
    'Office work',
    [['/trends', 'fa-chart-line', 'Trends and charts'], ['/transfers', 'fa-exchange-alt', 'Transfers'], ['/registry', 'fa-search', 'All cattle'], ['/registry/map', 'fa-map-marker-alt', 'Cattle map'], ['/owners', 'fa-users', 'Owners'], ['/reports', 'fa-flag', 'Reports and messages'], ['/verify/reference', 'fa-shield-alt', 'Verify ownership']],
  ])

/** Which menu line belongs to the open page */
function activeLine(path, role, pages) {
  if (path.startsWith('/verify')) return '/verify/reference'
  if (path === '/sell') return '/market'
  const page = pages.map(([to]) => to).filter((to) => path === to || path.startsWith(`${to}/`)).sort((a, b) => b.length - a.length)[0]
  if (page) return page
  if (/^\/(cows|receipt)\//.test(path)) return role === 'farmer' ? 'my_cows' : '/registry'
  return /^\/(register|scan)/.test(path) ? 'registry' : 'account'
}

const line = 'mb-2 flex min-h-44 items-center rounded-12 px-12 text-[14px] leading-18'
function Sidebar({ menu: [sections, label, pages], active }) {
  const { me, website } = useStore()
  const look = (to) => `${line} ${to === active ? 'bg-blush font-semibold text-maroon' : 'font-medium text-ink hover:bg-paper hover:text-maroon'}`
  const body = ([, icon, name, count]) => <>
    <i className={`fas ${icon} mr-11 w-20 text-center text-maroon`} aria-hidden="true" />{name}
    {count !== undefined && <span className="ml-auto rounded-full bg-maroon px-8 py-2 text-[12px] leading-16 font-semibold text-white">{count}</span>}
  </>
  const current = (to) => (to === active ? 'page' : undefined)
  return (
    <aside className="flex w-264 shrink-0 flex-col overflow-y-auto border-r border-line bg-white px-12 pb-20">
      <a href={`${website}dashboard.php`} className="flex items-center gap-10 px-8 pt-20 pb-14">
        <img src="./favicon.svg" alt="" className="size-38" />
        <span className="flex flex-col"><span className="text-[18px] leading-22 font-bold text-maroon">InCOWgnito</span><span className="text-[11px] leading-16 text-muted">Cattle registry</span></span>
      </a>
      <div className="bg-hero mb-12 flex shrink-0 items-center gap-11 rounded-17 p-13 text-white">
        <Avatar user={me} size={44} />
        <span className="flex min-w-0 flex-col gap-3"><span className="text-[14px] leading-18 font-bold break-words">{me.name}</span><span className="text-[12px] leading-15 text-blush">{me.type}</span></span>
      </div>
      <nav aria-label="Main">
        {sections.map((item) => <a key={item[0]} href={`${website}dashboard.php?section=${item[0]}`} aria-current={current(item[0])} className={look(item[0])}>{body(item)}</a>)}
        <p className="px-12 pt-14 pb-6 text-[12px] leading-15 font-semibold text-muted">{label}</p>
        {pages.map((item) => <Link key={item[0]} to={item[0]} aria-current={current(item[0])} className={look(item[0])}>{body(item)}</Link>)}
        <a href={`${website}logout.php`} className={`${look()} mt-12`}>{body(['', 'fa-sign-out-alt', 'Logout'])}</a>
      </nav>
    </aside>
  )
}

const ICONS = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css' // as on every website page
const backLink = 'mb-10 inline-flex min-h-44 items-center gap-8 text-[14px] font-semibold text-maroon hover:underline'
const isSide = (child) => child.props?.className?.includes('web-side')

/** Frame of a website page. The screen's TopBar and Heading become the back link and the banner. */
export default function WebsitePage({ children, dark, actions, nav }) {
  const { me, cows, myCows, online, draft, setDraft, unread, unreadChats, messages } = useStore()
  const { pathname } = useLocation()
  const parts = Children.toArray(children)
  const bar = parts.find((c) => c.type === TopBar)?.props ?? {}
  const heading = parts.find((c) => c.type === Heading)?.props ?? { title: bar.title ?? bar.label }
  const rest = parts.filter((c) => c.type !== TopBar && c.type !== Heading)
  const side = rest.filter(isSide)

  const menu = menuFor(me?.role, cows.filter((c) => c.status === 'Pending review').length, myCows.length, unread || undefined, messages.filter((m) => m.status === 'todo').length || undefined, unreadChats || undefined)
  const inMenu = menu[2].some(([to]) => to === pathname)
  // The pages of the menu need no back link. Checking by reference number is the first page of "Verify ownership".
  const back = pathname === '/verify' ? ['Enter a reference number', '/verify/reference'] : !inMenu && bar.to && [bar.from ?? bar.label, bar.to === '/verify' ? '/verify/reference' : bar.to]

  useEffect(() => {
    if (!document.querySelector(`link[href="${ICONS}"]`)) document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href: ICONS }))
  }, [])
  useEffect(() => { document.title = `${heading.title} - InCOWgnito` }, [heading.title])
  // As in BottomNav: an unfinished correction is dropped when the person leaves it.
  useEffect(() => { if (nav && draft?.fix) setDraft(null) }, []) // eslint-disable-line react-hooks/exhaustive-deps

  const body = <>
    {rest.filter((c) => !isSide(c))}
    {actions && <div className="web-actions">{actions}</div>}
  </>
  return (
    <div className="web-page flex h-dvh bg-paper text-ink">
      {me && <Sidebar menu={menu} active={activeLine(pathname, me.role, menu[2])} />}
      <main className="min-w-0 flex-1 overflow-y-auto px-[clamp(18px,3vw,40px)] pt-28 pb-48">
        {!online && <p role="status" className="type-body mb-18 rounded-13 bg-cream px-14 py-12 font-semibold text-maroon-dark">No connection to the server. This is the last saved copy.</p>}
        {bar.href && <a href={bar.href} className={backLink}><i className="fas fa-arrow-left" aria-hidden="true" />{bar.label}</a>}
        {back && <Link to={back[1]} className={backLink}><i className="fas fa-arrow-left" aria-hidden="true" />{back[0]}</Link>}
        <header className="bg-hero mb-18 flex flex-wrap items-center justify-between gap-16 rounded-20 p-22 shadow-[0_4px_12px_rgb(72_19_38/0.12)]">
          <div className="min-w-0">
            <h1 className="text-[27px] leading-32 font-bold tracking-[-0.01em] break-words text-white">{heading.title}</h1>
            {heading.children && <p className="mt-4 text-[14px] leading-21 text-blush">{heading.children}</p>}
          </div>
          {bar.action && <div className="flex shrink-0 gap-8">{bar.action}</div>}
        </header>
        {side.length > 0
          ? <div className="grid grid-cols-[minmax(0,5fr)_minmax(0,6fr)] items-start gap-18"><section className="web-card">{side}</section><section className="web-card web-grid">{body}</section></div>
          : <section className={`web-card ${dark ? 'web-dark' : 'web-grid'}`}>{dark ? <div>{body}</div> : body}</section>}
      </main>
    </div>
  )
}
