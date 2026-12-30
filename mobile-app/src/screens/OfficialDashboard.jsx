import { useRef } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Icon from '../components/Icon.jsx'
import { NotSentList } from '../components/NotSent.jsx'
import { LogoRow } from '../components/Logo.jsx'
import { IconTile } from '../components/Cards.jsx'
import { activityOf, when } from '../activity.js'
import { greeting, isChecking, isRegistered, resultOf, today, useStore } from '../store.jsx'

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
const COLORS = { Brahman: 'bg-official', Holstein: 'bg-chart', Native: 'bg-chart-gold' }
const TWO_DAYS = 2 * 864e5

const Title = ({ children }) => <h2 className="type-section -mb-1 pt-1">{children}</h2>
const Card = ({ children, ...props }) => <section className="flex shrink-0 flex-col rounded-14 bg-white p-15 outline-official" {...props}>{children}</section>
const Sub = ({ children, className }) => <p className={`type-small text-official-muted ${className}`}>{children}</p>

const quickActions = [
  { icon: 'clipboard', label: 'Review Registrations', to: '/reviews' },
  { icon: 'transfer', label: 'Review Transfers', to: '/transfers' },
  { icon: 'qr', label: 'Verify QR Certificate', to: '/verify' },
  { icon: 'search', label: 'Search Cattle', to: '/registry' },
  { icon: 'plus', label: 'Register for a Farmer', to: '/register/owner' },
  { icon: 'users', label: 'Owners', to: '/owners' },
  { icon: 'close', label: 'Rejected Registrations', to: '/rejected' },
  { icon: 'chart', label: 'Trends and Charts', to: '/trends' },
]
const statusStyle = {
  Pending: 'bg-[#fff0cf] text-warn',
  Rejected: 'bg-[#f6e5ed] text-[#702841]',
  'Needs correction': 'bg-[#f6e5ed] text-[#702841]',
  Approved: 'bg-[#e2f4e9] text-ok',
  'Ready to approve': 'bg-[#e2f4e9] text-ok',
  'Being checked': 'bg-[#fff0cf] text-warn',
}

const Fact = ({ label, value, className = '' }) => (
  <div className={`flex flex-col gap-2.5 ${className}`}>
    <dt className="text-[11px] leading-13 font-medium text-official-muted">{label}</dt>
    <dd className="text-[12px] leading-15 font-semibold">{value}</dd>
  </div>
)

function ReviewCase({ item, ready }) {
  const status = ready ? 'Ready to approve' : isChecking(item) ? 'Being checked' : { 'Pending review': 'Pending', Active: 'Approved', Inactive: 'Approved' }[item.status] ?? item.status
  return (
    <article className="flex h-152 flex-col rounded-8 bg-paper px-10 pt-10">
      <div className="flex justify-between">
        <div className="flex flex-col gap-3.5">
          <h3 className="text-[13px] leading-16 font-semibold">{item.owner}</h3>
          <p className="text-[11px] leading-13 text-official-muted">{item.id}</p>
        </div>
        <span className={`flex h-22 items-center rounded-6 px-7 text-[10px] leading-12 font-semibold ${statusStyle[status]}`}>{status}</span>
      </div>
      <dl className="grid grid-cols-2 gap-x-12">
        <Fact label="Entered by" value={item.enteredById === item.ownerId ? 'Owner' : 'Market Official'} /><Fact label="Breed" value={item.breed || item.check?.breed || 'To be checked'} />
        <Fact label="Certificate type" value={item.certType || 'Not given'} /><Fact label="Submission date" value={item.date} />
      </dl>
      <Link to={`/reviews/${item.id}`} className="touch flex h-44 items-center mr-4 gap-11 self-end text-[12px] font-semibold text-official">View Details<Icon name="chevronRight" size={18} /></Link>
    </article>
  )
}

function MonthlyChart({ monthly }) {
  const now = MONTHS[new Date().getMonth()]
  // The top line is the next round number that divides into four steps.
  const top = Math.max(4, Math.ceil(Math.max(...monthly.map(([, n]) => n)) / 4) * 4)
  return (
    <div role="img" aria-label={`New registrations per month: ${monthly.map(([m, n]) => `${m} ${n}`).join(', ')}`} className="relative mt-21 h-112">
      {[4, 3, 2, 1, 0].map((n) => (top / 4) * n).map((n, i) => (
        <div key={n} className="absolute inset-x-0 flex h-1 items-center" style={{ top: i * 22 }}>
          <span className="w-26 text-[9px] leading-11 font-medium text-official-muted">{n}</span><span className="h-1 flex-1 bg-official-line" />
        </div>
      ))}
      <div className="absolute top-0 right-1 left-26 grid h-88 grid-cols-12 items-end">
        {monthly.map(([month, n]) => (
          <div key={month} style={{ height: `${(n / top) * 100}%` }} className={`relative mx-auto w-13 rounded-2 ${month === now ? 'bg-official' : 'bg-chart'}`}>
            <span className="absolute top-full left-1/2 mt-5 -translate-x-1/2 text-[8px] leading-10 font-semibold text-official-muted">{month}</span>
          </div>
        ))}
      </div>
    </div>
  )
}

export default function OfficialDashboard() {
  const { me, cows: all, ready, transfers, users, reports, verifiedThisWeek, online, waiting, refused, lastSync, syncNow, logout, unread, messages } = useStore()
  const cows = all.filter((c) => !c.sync)
  const late = (x) => Date.now() - x.at > TWO_DAYS
  const pending = cows.filter((c) => c.status === 'Pending review')
  const moving = transfers.filter((t) => t.status === 'Waiting for official')
  const registered = cows.filter(isRegistered)
  const total = registered.length
  const year = new Date().getFullYear()
  const glance = [
    [total.toLocaleString('en-US'), 'Registered cattle', `${registered.filter((c) => c.status === 'Active').length} active`],
    [pending.length, 'Pending registrations', `${pending.filter(late).length} overdue`],
    [moving.length, 'Pending ownership transfers', `${moving.filter(late).length} overdue`],
    [verifiedThisWeek, 'Certificates verified', 'This week'],
  ]
  const alerts = [
    { title: 'Ready to approve', detail: ready.length === 1 ? resultOf(ready[0]) : 'Checked by the server PC', count: ready.length, to: ready.length === 1 ? `/reviews/${ready[0].id}` : '/reviews' },
    { title: 'Add your permanent address', detail: 'Choose your barangay', count: me.placeCode ? 0 : 1, to: '/account/edit' },
    { title: 'Notifications', detail: 'Not read yet', count: unread, to: '/notices' },
    { title: 'Owners to text or call', detail: 'They have no email', count: messages.filter((m) => m.status === 'todo').length, to: '/messages' },
    { title: 'Overdue registrations', detail: 'Pending more than 48 hours', count: pending.filter(late).length, to: '/reviews' },
    { title: 'Pending transfers', detail: 'Accepted by the buyer, waiting for you', count: moving.length, to: '/transfers' },
    // Only from before officials could no longer sign up
    ...(users.some((u) => u.status === 'For approval') ? [{ title: 'Accounts for approval', detail: 'Older requests', count: users.filter((u) => u.status === 'For approval').length, to: '/users' }] : []),
    { title: 'Reports and messages', detail: 'Not answered yet', count: reports.filter((r) => !r.done).length, to: '/reports' },
  ]
  const activity = activityOf(cows, transfers).filter((a) => a.decision).slice(0, 4)
  const names = [...new Set(['Brahman', 'Holstein', 'Native', ...registered.map((c) => c.breed || 'Not recorded')])]
  const breeds = names.map((name) => ({ name, count: registered.filter((c) => (c.breed || 'Not recorded') === name).length, color: COLORS[name] ?? 'bg-official-muted' }))
  const monthly = MONTHS.map((m, i) => [m, cows.filter((c) => { const d = new Date(c.at); return d.getFullYear() === year && d.getMonth() === i }).length])
  const reviewQueue = [...ready, ...pending.filter((c) => !ready.includes(c)), ...cows.filter((c) => c.status === 'Needs correction')].slice(0, 4)
  const navigate = useNavigate()
  // With unsynced records, the Profile screen asks before anything is deleted.
  const leave = async () => { if (waiting) return navigate('/account'); await logout(); navigate('/login', { replace: true }) }
  const queue = useRef(null)
  const showQueue = () => queue.current.scrollIntoView({ behavior: 'smooth' })

  const header = (
    <div className="flex h-54 items-center justify-between px-22 pb-4 max-[375px]:px-18">
      <LogoRow />
      <button type="button" onClick={leave} className="touch flex h-44 items-center px-16 text-[13px] font-semibold text-official">Log out</button>
    </div>
  )
  return (
    <Screen nav="home" header={header} gap={19} wide>
      <div className="flex flex-col gap-19 text-official-ink">
        <section className="flex h-189 flex-col items-start rounded-20 bg-official-dark px-17 pt-17 text-white">
          <p className="type-eyebrow whitespace-pre text-official-pink">Market official  ·  {today()}</p>
          <h1 className="mt-6 text-[26px] leading-31 font-bold">{greeting()},<br />{me.name.split(' ')[0]}!</h1>
          <p className="mt-7 text-[13px] leading-16 text-[#f5e9ee]">{me.place || 'Municipal cattle registry'}</p>
          <button type="button" onClick={showQueue} className="touch mt-7 flex h-44 items-center gap-7 rounded-10 bg-official-pink px-14 text-[13px] font-semibold text-official-dark">Review queue<span className="w-14 text-[14px]">↓</span></button>
        </section>

        <NotSentList />
        <section className="flex flex-col gap-9">
          <div className="flex items-center justify-between"><Title>Market at a glance</Title><span className="text-[11px] leading-13 text-official-muted">Updated {lastSync}</span></div>
          <div className="grid grid-cols-2 gap-x-10 gap-y-9 md:grid-cols-4">
            {glance.map(([n, label, note]) => (
              <div key={label} className="min-h-104 rounded-12 bg-white px-12 pt-12 outline-official">
                <p className="text-[23px] leading-28 font-bold text-official">{n}</p>
                <p className="type-small mt-3 font-semibold">{label}</p>
                <p className="mt-3.5 text-[11px] leading-13 text-official-muted">{note}</p>
              </div>
            ))}
          </div>
        </section>

        <section className="mb-18 flex flex-col gap-9">
          <Title>Quick Actions</Title>
          <div className="grid grid-cols-2 gap-x-8 gap-y-9 md:grid-cols-4">
            {quickActions.map((a) => (
              <Link key={a.label} to={a.to} className="flex h-52 items-center gap-8 rounded-12 bg-white px-10 text-left outline-official">
                <IconTile icon={a.icon} iconSize={18} size={27} radius={8} className="bg-official-blush text-official" />
                <span className="type-small max-w-104 font-semibold text-official">{a.label}</span>
              </Link>
            ))}
          </div>
        </section>

        <Card>
          <Title>Offline & Synchronization Status</Title>
          <div className="mt-12 flex h-24 items-center justify-between">
            <span className="type-small font-medium text-official-muted">Connection</span>
            <span className={`flex h-24 items-center gap-5 rounded-11 px-9 text-[11px] font-semibold ${online ? 'bg-[#e2f4e9] text-ok' : 'bg-[#fff0cf] text-warn'}`}><span className="size-6 rounded-full bg-current" />{online ? 'Online' : 'Offline'}</span>
          </div>
          <dl className="mt-12 grid grid-cols-2 gap-x-12 border-t border-official-line pt-11.5">
            {[['Last synchronization', lastSync], ['Pending records', `${waiting - refused.length} ${waiting - refused.length === 1 ? 'record' : 'records'}`]].map(([label, value]) => (
              <div key={label} className="flex flex-col gap-1.5"><dt className="text-[11px] leading-15 font-medium text-official-muted">{label}</dt><dd className="type-small font-semibold">{value}</dd></div>
            ))}
          </dl>
          {all.filter((c) => c.sync && !c.reason).map((c) => <Link key={c.id} to={`/cows/${c.id}`} className="type-small mt-9 flex min-h-48 items-center justify-between gap-8 rounded-8 bg-paper px-9 font-semibold">{c.id} · {c.owner}<span className="text-[11px] font-medium text-official-muted">Waiting to sync</span></Link>)}
          <button type="button" disabled={!online} onClick={syncNow} className="touch mt-12 flex h-44 items-center justify-center gap-9 rounded-10 bg-official text-[13px] font-semibold text-white disabled:opacity-50"><Icon name="sync" />Sync Now</button>
        </Card>

        <div ref={queue} className="scroll-mt-12">
          <Card>
            <Title>Registration review queue</Title>
            <Sub className="mt-9">Recently submitted cases</Sub>
            <div className="mt-9 grid gap-9 md:grid-cols-2">
              {reviewQueue.map((item) => <ReviewCase key={item.id} item={item} ready={ready.includes(item)} />)}
            </div>
            {!reviewQueue.length && <Sub>No registrations are waiting.</Sub>}
          </Card>
        </div>

        <Card>
          <Title>Important Notifications</Title>
          <Sub className="mt-9">Items that need your attention</Sub>
          <ul className="mt-9 flex flex-col gap-9">
            {alerts.map((a) => (
              <li key={a.title}><Link to={a.to} className="flex min-h-48 items-center justify-between gap-8 rounded-8 bg-paper px-9">
                <div className="flex flex-col gap-3">
                  <p className="text-[13px] leading-16 font-semibold">{a.title}</p>
                  <p className="text-[11px] leading-13 text-official-muted">{a.detail}</p>
                </div>
                <span className={`flex h-25 items-center rounded-8 px-9 text-[12px] font-bold ${a.count ? 'bg-[#fff0cf] text-warn' : 'bg-official-blush text-official'}`}>{a.count}</span>
              </Link></li>
            ))}
          </ul>
        </Card>

        <Card>
          <Title>Recent Administrative Activities</Title>
          <Sub className="mt-3">Latest recorded actions</Sub>
          <ul>
            {activity.map((a) => (
              <li key={a.title + a.cow + a.at} className="flex h-75 gap-10 border-b border-official-line pt-12 last:h-62 last:border-0">
                <IconTile icon={a.icon} size={31} radius={9} iconSize={a.ok ? 19.5 : 18} className={a.ok ? 'bg-[#e2f4e9] text-ok' : 'bg-official-blush text-official'} />
                <div className="flex flex-col gap-4 text-[11px] leading-13">
                  <p className="text-[13px] leading-16 font-semibold">{a.title}</p>
                  <p className="text-official-muted">{a.cow}</p>
                  <time className="font-medium text-official-muted">{when(a.at)}</time>
                </div>
              </li>
            ))}
          </ul>
          {!activity.length && <Sub className="mt-9">No decisions yet.</Sub>}
          <Link to="/history" className="touch mt-9 flex h-44 items-center gap-11 text-[12px] font-semibold text-official">Open the action history<Icon name="chevronRight" size={18} /></Link>
        </Card>

        <Card>
          <Title>Cattle Breed Distribution</Title>
          <Sub className="mt-9">Share of {total.toLocaleString('en-US')} registered cattle</Sub>
          <div className="mt-9 flex h-12 overflow-hidden" aria-hidden="true">
            {breeds.map((b) => <span key={b.name} className={b.color} style={{ width: `${(b.count / (total || 1)) * 100}%` }} />)}
          </div>
          <ul className="mt-8 flex flex-col gap-8">
            {breeds.map((b) => (
              <li key={b.name} className="flex h-16 items-center text-[12px] leading-15">
                <span className={`mr-8 size-8 rounded-full ${b.color}`} /><span className="flex-1 font-medium">{b.name}</span><span className="font-bold">{b.count}</span>
              </li>
            ))}
          </ul>
        </Card>

        <Card>
          <Title>Monthly registrations</Title>
          <Sub className="mt-9">New registrations · {year}</Sub>
          <MonthlyChart monthly={monthly} />
        </Card>
      </div>
    </Screen>
  )
}
