import { Link } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import Icon from '../components/Icon.jsx'
import { NotSentList } from '../components/NotSent.jsx'
import { LogoRow } from '../components/Logo.jsx'
import { Eyebrow, SectionTitle } from '../components/Heading.jsx'
import { StatusTag } from '../components/Chip.jsx'
import { IconTile, ListRow } from '../components/Cards.jsx'
import { DashCard, DashItem, Expander, StatTile } from '../components/Dashboard.jsx'
import { Empty } from '../components/Extra.jsx'
import { Avatar, CowPhoto } from '../components/Photo.jsx'
import { MessagesButton } from './Chats.jsx'
import { activityOf, when } from '../activity.js'
import { dateOf, greeting, isRegistered, today, useStore } from '../store.jsx'

const QuickTile = ({ icon, label, to, onClick, larger }) => {
  const Tag = to ? Link : 'button'
  return (
    <Tag to={to} onClick={onClick} className={`flex h-58 flex-col items-center rounded-13 bg-white pt-13 leading-12 font-semibold text-maroon outline-card ${larger ? 'text-[11px]' : 'text-[10px]'}`}>
      <span className="flex h-17 items-center"><Icon name={icon} size={19} /></span>
      <span className="mt-4">{label}</span>
    </Tag>
  )
}

const SyncTile = ({ label, value }) => (
  <div className="flex h-51 flex-col gap-3 rounded-9 bg-paper px-9 pt-9.5">
    <span className="text-[11px] leading-13 font-medium text-muted">{label}</span>
    <span className="text-[13px] leading-16 font-semibold">{value}</span>
  </div>
)

const RecentCow = ({ id, breed, cow, tone, status, link, to }) => (
  <div className="flex gap-10">
    <CowPhoto cow={cow} className="size-74 shrink-0 rounded-10" />
    <div className="flex flex-col items-start">
      <p className="text-[14px] leading-17 font-bold">{id}</p>
      <p className="type-small mt-5 mb-4 text-muted">{breed}</p>
      <StatusTag tone={tone}>{status}</StatusTag>
      <Link to={to} className="touch mt-4 flex h-44 items-center gap-13 text-[12px] leading-15 font-semibold text-maroon">{link}<Icon name="chevronRight" /></Link>
    </div>
  </div>
)

export default function FarmerDashboard() {
  const { me, myCows: all, online, waiting, refused, lastSync, syncNow, transfers, notices, unread, unreadChats } = useStore()
  const myCows = all.filter((c) => !refused.includes(c)) // those are shown at the top
  const count = (status) => myCows.filter((c) => c.status === status).length
  const total = myCows.length
  const month = today().slice(-8)
  const mine = transfers.filter((t) => [t.fromId, t.toId].includes(me.id))
  const open = mine.find((t) => t.status.startsWith('Waiting'))
  const recent = myCows.slice(0, 2)
  const activity = activityOf(myCows, mine)
  // Things the farmer should know or do
  const news = [
    ...(me.placeCode ? [] : [{ icon: 'pin', title: 'Add your permanent address', text: 'Choose your barangay, so your cows are on the map', to: '/account/edit', at: Date.now() }]),
    ...mine.filter((t) => t.toId === me.id && t.status === 'Waiting for buyer').map((t) => ({ icon: 'transfer', title: 'Transfer waiting for you', text: `${t.from} wants to transfer ${t.cow}`, to: `/transfers/${t.id}`, at: t.at })),
    ...notices.slice(0, 5).map((n) => ({ icon: n.read ? 'message' : 'warning', title: n.title, text: n.text, to: '/notices', at: n.at })),
  ]
  const checked = myCows.filter((c) => c.breed && !c.sync)
  return (
    <Screen nav="home" gap={12} wide>
      <div className="flex h-40 shrink-0 items-center justify-between">
        <LogoRow />
        <div className="flex items-center gap-10">
          <MessagesButton />
          <Link to="/account" aria-label="Account" className="touch rounded-full"><Avatar user={me} size={40} /></Link>
        </div>
      </div>
      <header className="flex flex-col gap-5">
        <Eyebrow>Farmer dashboard</Eyebrow>
        <h1 className="text-[29px] leading-35 font-bold">{greeting()}, {me.name.split(' ')[0]}</h1>
        <p className="text-[13px] leading-16 text-muted">Here’s what’s happening with your herd.</p>
      </header>

      <NotSentList />
      <section className="bg-hero relative h-140 shrink-0 rounded-20 px-14 pt-13 text-white shadow-[0_4px_12px_rgb(72_19_38/0.12)]">
        <Eyebrow className="text-blush">Total cattle</Eyebrow>
        <p className="mt-3 text-[33px] leading-40 font-bold">{total}</p>
        <IconTile icon="cow" size={48} radius={15} iconSize={27.5} className="absolute top-17 right-14 bg-maroon-soft text-white" />
        <dl className="mt-9 grid grid-cols-3 gap-9 border-t border-maroon-soft pt-8.5">
          {[['Active', count('Active')], ['Inactive', count('Inactive')], ['New this month', myCows.filter((c) => dateOf(c.at).endsWith(month)).length]].map(([label, n]) => (
            <div key={label} className="flex flex-col-reverse gap-4">
              <dt className="text-[11px] leading-13 font-medium whitespace-nowrap text-blush">{label}</dt>
              <dd className="text-[18px] leading-22 font-bold">{n}</dd>
            </div>
          ))}
        </dl>
      </section>

      <SectionTitle>Quick actions</SectionTitle>
      <div className="flex flex-col gap-7">
        <ButtonRow>
          <Button icon="plus" to="/register/photos">Register Cow</Button>
          <Button icon="scan" variant="soft" to="/scan">Scan Certificate</Button>
        </ButtonRow>
        <div className="grid grid-cols-2 gap-7 md:grid-cols-4">
          <QuickTile icon="cow" label="My Cows" to="/cows" />
          <QuickTile icon="market" label="Marketplace" to="/market" />
          <QuickTile icon="shield" label="Verify Ownership" to="/verify" />
          <QuickTile icon="transfer" label="Ownership Transfer" larger to="/transfers" />
        </div>
        <ListRow icon="message" title="Messages" to="/chats">{unreadChats ? `${unreadChats} new ${unreadChats === 1 ? 'message' : 'messages'}` : 'Marketplace chats and transfers'}</ListRow>
        <ListRow icon="close" title="Rejected registrations" to="/rejected">What was not accepted, and why</ListRow>
      </div>

      <div className="flex flex-col gap-12 lg:grid lg:grid-cols-2 lg:items-start">
        <DashCard className="py-12">
          <SectionTitle flush aside={<StatusTag tone={online ? 'ok' : 'warn'} dot>{online ? 'Online' : 'Offline'}</StatusTag>}>Device Synchronization</SectionTitle>
          <div className="mt-8 grid grid-cols-2 gap-8">
            <SyncTile label="Pending records" value={`${waiting - refused.length} on this device`} /><SyncTile label="Last successful sync" value={lastSync} />
          </div>
          <p className="mt-9 flex items-center gap-8 text-[12px] leading-15 font-semibold text-maroon"><Icon name="sync" box={17} />Auto-sync on</p>
          <p className="type-small mt-9 text-muted">Records saved offline sync when you reconnect.</p>
          <button type="button" disabled={!online} onClick={syncNow} className="touch mt-8 flex h-44 items-center justify-center gap-8 rounded-10 bg-maroon text-[12px] font-semibold text-white disabled:opacity-50"><Icon name="sync" size={17} />Sync Now</button>
        </DashCard>

        <DashCard>
          <SectionTitle>Registration Status</SectionTitle>
          <p className="type-small mt-12 text-muted">Track submissions to the digital cattle registry.</p>
          <div className="mt-11 grid grid-cols-2 gap-x-7 gap-y-11">
            <StatTile value={count('Pending review') + waiting - refused.length} label="Pending" tone="warn" /><StatTile value={myCows.filter(isRegistered).length} label="Approved" tone="ok" />
            <StatTile value={count('Rejected')} label="Rejected" /><StatTile value={count('Needs correction')} label="Needs correction" />
          </div>
        </DashCard>

        <DashCard>
          <SectionTitle>Ownership Transfer Tracking</SectionTitle>
          <div className="mt-12 mb-11 grid grid-cols-2 gap-7">
            <StatTile value={mine.filter((t) => t.status.startsWith('Waiting')).length} label="Pending request" /><StatTile value={mine.filter((t) => t.status === 'Completed').length} label="Completed transfer" tone="ok" />
          </div>
          {open && <DashItem icon="transfer" gap={8} title={`${open.cow} · Transfer requested`}>{open.status === 'Waiting for buyer' ? 'Buyer acceptance pending' : open.status}</DashItem>}
          <Expander title="Ownership transfer history"><Link to="/transfers" className="font-semibold text-maroon underline underline-offset-2">Open all transfers</Link></Expander>
        </DashCard>

        <DashCard>
          <SectionTitle>My Recently Registered Cattle</SectionTitle>
          {recent.map((cow, i) => {
            const done = isRegistered(cow)
            return (
              <div key={cow.id} className={i ? 'mt-11 border-t border-line pt-11' : 'mt-12'}>
                <RecentCow id={cow.id} breed={[cow.breed, cow.gender].filter(Boolean).join(' · ') || (cow.sync ? 'Breed waits for sync' : 'Breed to be checked')} cow={cow} tone={done ? 'ok' : 'warn'} status={done ? 'Approved' : cow.status} link={done ? 'View Details' : 'View Status'} to={`/cows/${cow.id}`} />
              </div>
            )
          })}
          {!recent.length && <p className="type-small mt-12 text-muted">No cows yet. Tap Register Cow to add your first one.</p>}
        </DashCard>

        <DashCard>
          <SectionTitle>AI Recognition History</SectionTitle>
          {checked[0]
            ? <div className="mt-12"><DashItem icon="scanPlus" title={`${checked[0].id} · ${checked[0].breed}`}>{when(checked[0].at)} · {isRegistered(checked[0]) ? 'Confirmed' : 'Not yet confirmed'}</DashItem></div>
            : <p className="type-small mt-12 text-muted">The breed found in your cow photos appears here.</p>}
          {checked.length > 1 && <Expander title="Earlier recognitions">{checked.slice(1, 6).map((c) => <span key={c.id} className="block">{c.id} · {c.breed} · {c.date}</span>)}</Expander>}
        </DashCard>

        <DashCard>
          <SectionTitle aside={<Link to="/notices" className="type-small -my-16 py-16 font-semibold text-maroon">{unread ? `${unread} new` : 'View all'}</Link>}>Notifications</SectionTitle>
          {news[0]
            ? <Link to={news[0].to} className="mt-12 block"><DashItem icon={news[0].icon} title={news[0].title}>{news[0].text} · {when(news[0].at)}</DashItem></Link>
            : <p className="type-small mt-12 text-muted">Nothing new right now.</p>}
          {news.length > 1 && <Expander title="More notifications">{news.slice(1, 6).map((n) => <Link key={n.title + n.text + n.at} to={n.to} className="block">{n.title} · {n.text}</Link>)}</Expander>}
        </DashCard>
      </div>

      <SectionTitle aside={<Link to="/cows" className="type-small -my-16 py-16 font-semibold text-maroon">View herd</Link>}>Recent activity</SectionTitle>
      <div className="-mt-3 flex flex-col gap-9">
        {activity.slice(0, 5).map((a) => <ListRow key={a.title + a.cow + a.at} icon={a.icon} title={a.title} to={a.to}>{a.cow} · {when(a.at)}</ListRow>)}
        {!activity.length && <Empty icon="clock" title="No activity yet">Your registrations and transfers appear here.</Empty>}
      </div>
    </Screen>
  )
}
