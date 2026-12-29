import Icon from './Icon.jsx'
import BottomNav from './BottomNav.jsx'
import WebsitePage, { useWebsite } from './Website.jsx'
import { useStore } from '../store.jsx'

const themes = {
  light: { page: 'bg-paper text-ink', bar: 'text-ink', home: 'bg-ink' },
  dark: { page: 'bg-maroon-dark text-white', bar: 'text-white', home: 'bg-blush' },
}

export function StatusBar({ className = '', iconScale = 1 }) {
  return (
    <div className={`device-status shrink-0 ${className}`} aria-hidden="true">
      <div className="mx-auto flex h-full items-center justify-between pr-25 pl-23">
        <span className="text-[14px] leading-17 font-semibold">9:41</span>
        <span className="flex items-center gap-7">
          <Icon name="signal" scale={iconScale} className="mr-1" /><Icon name="wifi" scale={iconScale} /><Icon name="battery" scale={iconScale} />
        </span>
      </div>
    </div>
  )
}

export const HomeBar = ({ className = 'bg-ink' }) => (
  <div aria-hidden="true" className={`device-home absolute bottom-7 left-1/2 h-4 w-114 -translate-x-1/2 rounded-full ${className}`} />
)

/** Side padding is 22px, or 16px on small phones as in the 360px design. */
export const gutter = 'px-22 max-[375px]:px-16'
/** Keeps content readable on tablets: `wide` screens grow, form screens stay phone-width. */
const width = (wide) => `mx-auto w-full ${wide ? 'max-w-860' : 'max-w-480'}`

/**
 * Page frame used by every screen.
 * gap: space between blocks; actions: buttons pinned to the bottom; nav: active tab of the bottom menu.
 */
export default function Screen({ children, theme = 'light', gap = 13, top = 12, wide = false, header, actions, nav }) {
  const t = themes[theme]
  const { me, online, waiting, fromWebsite, website } = useStore()
  if (useWebsite()) return <WebsitePage dark={theme === 'dark'} actions={actions} nav={nav}>{children}</WebsitePage>
  return (
    <div className={`relative flex h-dvh flex-col overflow-hidden ${t.page}`}>
      {!fromWebsite && <StatusBar className={t.bar} />}
      {fromWebsite && <a href={`${website}${me ? 'dashboard' : 'verify'}.php`} className="touch type-small flex min-h-44 shrink-0 items-center justify-center gap-6 bg-maroon-dark px-22 font-semibold text-white"><Icon name="chevronRight" size={16} className="rotate-180" />Back to the website</a>}
      {!online && (
        <p role="status" className="type-small shrink-0 bg-cream px-22 py-6 text-center font-semibold text-maroon-dark">
          Offline{waiting ? ` · ${waiting} waiting to sync` : ' · showing what is saved on this phone'}
        </p>
      )}
      {header && <div className={`shrink-0 ${width(wide)}`}>{header}</div>}
      <main className="min-h-0 flex-1 overflow-y-auto">
        <div className={`flex min-h-full flex-col ${gutter} pb-20 ${width(wide)}`} style={{ gap, paddingTop: top }}>
          {children}
        </div>
      </main>
      {actions && <div className={`flex shrink-0 gap-10 ${gutter} pb-25 ${width(wide)}`}>{actions}</div>}
      {nav && <BottomNav active={nav} dark={theme === 'dark'} />}
      {!fromWebsite && <HomeBar className={t.home} />}
    </div>
  )
}
