import { useState } from 'react'
import { Link } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { FilterChip } from '../components/Chip.jsx'
import { Field, SearchField } from '../components/Field.jsx'
import { ListRow, Notice } from '../components/Cards.jsx'
import { ChipPicker, Empty, Sheet, StatusChip } from '../components/Extra.jsx'
import { CowPhoto } from '../components/Photo.jsx'
import { useToast } from '../components/Toast.jsx'
import { phone } from '../phone.js'
import { useWebsite } from '../components/Website.jsx'
import { dateOf, useStore } from '../store.jsx'

const quote = (v) => {
  const text = String(v ?? '')
  const safe = /^[=+\-@]/.test(text) ? `'${text}` : text // stops spreadsheet formulas in names
  return `"${safe.replaceAll('"', '""')}"`
}

/** Both sides of the cow, not cropped, so an official can recognise it in the list */
function CowCard({ cow }) {
  return (
    <Link to={`/cows/${cow.id}`} className="flex flex-col gap-10 rounded-15 bg-white p-10 text-left outline-card">
      <span className="grid grid-cols-2 gap-8">
        {[['left', 'Left side'], ['right', 'Right side']].map(([view, name]) => (
          <span key={view} className="flex min-w-0 flex-col gap-5">
            <CowPhoto cow={cow} view={view} alt={`${name} of ${cow.id}`} loading="lazy" style={{ objectFit: 'contain' }} className="aspect-[4/3] w-full rounded-9 bg-blush" />
            <span className="type-small text-center text-muted">{name}</span>
          </span>
        ))}
      </span>
      <span className="flex items-start justify-between gap-10 px-2">
        <span className="flex min-w-0 flex-col gap-4">
          <span className="type-strong">{cow.id}</span>
          <span className="type-small break-words text-muted">{cow.owner}</span>
          <span className="type-small text-muted">{[cow.breed || 'Breed to be checked', cow.gender].filter(Boolean).join(' · ')}</span>
        </span>
        <StatusChip status={cow.status} />
      </span>
    </Link>
  )
}

/** All cows, for Market Officials */
export function Registry() {
  const { cows } = useStore()
  const toast = useToast()
  const [search, setSearch] = useState('')
  const [breed, setBreed] = useState('')
  const [status, setStatus] = useState('')
  const synced = cows.filter((c) => c.sync !== 'waiting')
  const shown = synced.filter((c) => (!breed || c.breed === breed) && (!status || c.status === status) && `${c.id} ${c.owner} ${c.breed}`.toLowerCase().includes(search.trim().toLowerCase()))
  const save = () => {
    const lines = [['Reference', 'Owner', 'Breed', 'Gender', 'Purpose', 'Status', 'Date'], ...shown.map((c) => [c.id, c.owner, c.breed, c.gender, c.purpose, c.status, c.date])]
    const text = `\ufeff${lines.map((l) => l.map(quote).join(',')).join('\r\n')}`
    if (phone) return phone.save('incowgnito-cows.csv', text)
    const url = URL.createObjectURL(new Blob([text], { type: 'text/csv' }))
    Object.assign(document.createElement('a'), { href: url, download: 'incowgnito-cows.csv' }).click()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
    toast(`${shown.length} cows exported`)
  }
  return (
    <Screen nav="registry" wide>
      <TopBar />
      <Heading eyebrow="All registered cattle" title="Registry">Search every cow in the municipality.</Heading>
      <SearchField label="Search reference, owner or breed" value={search} onChange={setSearch} />
      <div className="flex flex-wrap gap-7">
        <FilterChip label="All breeds" options={['Brahman', 'Holstein', 'Native']} value={breed} onChange={setBreed} />
        <FilterChip label="All statuses" options={['Active', 'Inactive', 'Pending review', 'Needs correction', 'Rejected']} value={status} onChange={setStatus} />
      </div>
      <ButtonRow><Button variant="soft" icon="pin" to="/registry/map">Cattle map</Button><Button variant="soft" icon="download" onClick={save}>Export CSV</Button></ButtonRow>
      <SectionTitle aside={<span className="type-small font-semibold text-maroon">{shown.length} shown</span>}>Cows</SectionTitle>
      <div className="web-pairs grid gap-11 md:grid-cols-2">{shown.map((c) => <CowCard key={c.id} cow={c} />)}</div>
      {!shown.length && <Empty icon="search" title="No cows match" />}
    </Screen>
  )
}

export function Users() {
  const { users, me, act } = useStore()
  const toast = useToast()
  const [tab, setTab] = useState('All')
  const [id, setId] = useState(null)
  const [adding, setAdding] = useState(false)
  const [form, setForm] = useState({ name: '', email: '' })
  const [given, setGiven] = useState(null) // a one-time password, shown once
  const [asking, setAsking] = useState(false) // is this the right account?
  const [sure, setSure] = useState(false)
  const picked = users.find((u) => u.id === id)
  const own = picked?.id === me.id
  const shown = users.filter((u) => tab === 'All' || u.status === tab)
  const set = async (status, message) => { if (await act('user_status', { id, status })) { setId(null); toast(message) } }
  const pick = (next) => { setId(next); setAsking(false); setSure(false) }
  const reset = async () => {
    const a = await act('password_reset', { id })
    if (a) { setGiven({ id, name: picked.name, password: a.password }); pick(null) }
  }
  const cancel = async (user) => { if (await act('password_cancel', { id: user })) { setGiven(null); pick(null); toast('Cancelled. Their password did not change') } }
  const add = async () => {
    if (!form.name.trim() || !form.email.trim()) return toast('Enter the full name and email')
    const a = await act('official_add', form)
    if (a) { setGiven({ name: form.name, password: a.password }); setAdding(false); setForm({ name: '', email: '' }) }
  }
  return (
    <Screen nav="profile">
      <TopBar label="Profile" to="/account" />
      <Heading eyebrow="Accounts" title="Users">Only a Market Official can add another Market Official.</Heading>
      <ChipPicker label="Status" options={['All', ...(users.some((u) => u.status === 'For approval') ? ['For approval'] : []), 'Active', 'Suspended']} value={tab} onChange={setTab} />
      {shown.map((u) => <ListRow key={u.id} icon={u.type.startsWith('Farmer') ? 'user' : 'shield'} title={u.name} onClick={() => pick(u.id)}>{u.type} · {u.oneTime ? 'One-time password waiting' : u.status}</ListRow>)}
      {!shown.length && <Empty icon="users" title="No users here" />}
      <Button variant="secondary" icon="plus" className="w-full" onClick={() => setAdding(true)}>Add a Market Official</Button>
      {picked && asking && (
        <Sheet title="Make a one-time password?" onClose={() => pick(null)}>
          <p className="type-strong">{picked.name}</p>
          <p className="type-body text-muted">{picked.type} · {picked.email}</p>
          <Notice icon="shield" title="Nothing changes yet">Their old password works until they choose a new one. You can cancel it until then.</Notice>
          <label className="type-body flex min-h-48 items-center gap-10">
            <input type="checkbox" checked={sure} onChange={() => setSure(!sure)} className="size-18 shrink-0 accent-maroon" />I checked the ID. This is the right account
          </label>
          <ButtonRow><Button variant="secondary" onClick={() => setAsking(false)}>No, go back</Button><Button icon="lock" disabled={!sure} onClick={reset}>Yes, make it</Button></ButtonRow>
        </Sheet>
      )}
      {picked && !asking && (
        <Sheet title={picked.name} onClose={() => pick(null)}>
          <div><StatusChip status={picked.status} /></div>
          <p className="type-body text-muted">{picked.type} · {picked.email}</p>
          {own && <Notice icon="shield" title="This is you">You cannot change your own account here.</Notice>}
          {!own && picked.status === 'For approval' && <ButtonRow><Button variant="secondary" onClick={() => set('declined', 'Request declined')}>Decline</Button><Button icon="check" onClick={() => set('active', 'Account approved')}>Approve</Button></ButtonRow>}
          {!own && picked.status === 'Active' && <>
            {picked.oneTime && <Notice icon="clock" title="One-time password waiting">It works until {dateOf(picked.oneTime)}, {new Date(picked.oneTime).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}.</Notice>}
            {picked.oneTime ? <Button variant="secondary" icon="close" className="w-full" onClick={() => cancel(id)}>Cancel the one-time password</Button>
              : <Button variant="secondary" icon="lock" className="w-full" onClick={() => setAsking(true)}>Give a one-time password</Button>}
            <Button className="w-full" onClick={() => set('suspended', 'Account suspended')}>Suspend account</Button>
          </>}
          {!own && picked.status === 'Suspended' && <Button className="w-full" onClick={() => set('active', 'Account active again')}>Make active again</Button>}
        </Sheet>
      )}
      {given && (
        <Sheet title="One-time password" onClose={() => setGiven(null)}>
          <p className="type-body text-muted">For {given.name}. It is shown only once.</p>
          <p className="rounded-13 bg-blush py-14 text-center text-[22px] leading-27 font-bold break-all text-maroon select-all">{given.password}</p>
          <Notice icon="lock" title="Give it in person">It works for 24 hours. When they log in with it, they must choose their own password.</Notice>
          {given.id && <Button variant="secondary" icon="close" className="w-full" onClick={() => cancel(given.id)}>Wrong account? Cancel it</Button>}
          <Button className="w-full" onClick={() => setGiven(null)}>Done</Button>
        </Sheet>
      )}
      {adding && (
        <Sheet title="Add a Market Official" onClose={() => setAdding(false)}>
          <Field label="Full name" icon="user" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
          <Field label="Email" icon="mail" type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
          <Notice icon="shield" title="Can be used right away">This account can approve cows and transfers.</Notice>
          <Button className="w-full" icon="check" onClick={add}>Add account</Button>
        </Sheet>
      )}
    </Screen>
  )
}

export function Reports() {
  const { reports, users, me, act } = useStore()
  const toast = useToast()
  const [tab, setTab] = useState('Reports')
  const [picked, setPicked] = useState(null)
  const shown = reports.filter((r) => (tab === 'Done' ? r.done : !r.done && r.kind === (tab === 'Reports' ? 'Report' : 'Message')))
  const close = async (message) => { if (await act('report_done', { id: picked.id })) { setPicked(null); toast(message) } }
  const about = picked && users.find((u) => u.id === picked.aboutId && u.id !== me.id)
  return (
    <Screen nav="profile">
      <TopBar label="Profile" to="/account" />
      <Heading eyebrow="Needs attention" title="Reports">Problems reported by users, and their questions.</Heading>
      <ChipPicker label="Show" options={['Reports', 'Messages', 'Done']} value={tab} onChange={setTab} />
      {shown.map((r) => <ListRow key={r.id} icon={r.kind === 'Report' ? 'warning' : 'message'} title={r.title} onClick={() => setPicked(r)}>{r.by} · {r.date}</ListRow>)}
      {!shown.length && <Empty icon="check" title="Nothing here">There is nothing to answer right now.</Empty>}
      {picked && (
        <Sheet title={picked.title} onClose={() => setPicked(null)}>
          <p className="type-body">{picked.detail}</p>
          <p className="type-small text-muted">Sent by {picked.by} · {picked.date}{picked.about ? ` · About ${picked.about}` : ''}</p>
          {!picked.done && about?.status === 'Active' && <Button variant="secondary" className="w-full" onClick={async () => { if (await act('user_status', { id: about.id, status: 'suspended' })) close('Account suspended') }}>Suspend {picked.about}</Button>}
          {!picked.done && <Button icon="check" className="w-full" onClick={() => close('Marked as done')}>Mark as done</Button>}
        </Sheet>
      )}
    </Screen>
  )
}

/** Finding a cow from a photo needs a trained matching model, which the system does not have yet. */
export function WhoseCow() {
  const { me } = useStore()
  return (
    <Screen nav={me.role === 'farmer' ? 'account' : 'profile'}>
      <TopBar label={me.role === 'farmer' ? 'Account' : 'Profile'} to="/account" />
      <Heading eyebrow="Ownership check" title="Whose Cow?">Find a registered cow with its certificate.</Heading>
      <ListRow icon="scan" title="Scan the QR code" to="/verify">On the certificate or the receipt</ListRow>
      <ListRow icon="qr" title="Enter the reference number" to="/verify/reference">COW-2026-0000</ListRow>
      <Notice icon="camera" title="Photo search is not ready">The system cannot match a cow from a photo yet.</Notice>
    </Screen>
  )
}

/** A farmer asks to link a cow that an official registered for them */
export function ClaimCow() {
  const { act } = useStore()
  const web = useWebsite()
  const toast = useToast()
  const [id, setId] = useState('')
  const [sent, setSent] = useState(false)
  const send = async () => {
    const ref = id.trim().toUpperCase()
    if (!/^COW-\d{4}-\d{3,}$/.test(ref)) return toast('Use the format COW-2026-0000')
    if (await act('claim', { id: ref })) setSent(true)
  }
  return (
    <Screen actions={sent ? <Button to={web ? '/cows' : '/home'} icon="arrow">{web ? 'Go to My Cows' : 'Back to Home'}</Button> : <Button icon="arrow" onClick={send}>Send request</Button>}>
      <TopBar label="Account" to="/account" />
      <Heading eyebrow="Receipt" title={sent ? 'Request sent' : 'Add a cow'}>{sent ? 'Show your receipt and ID to a Market Official to finish.' : 'Did an official register a cow for you? Enter the number on your receipt.'}</Heading>
      {sent
        ? <Notice icon="clock" title="Waiting for a check">The cow appears in My Cows after your receipt and ID are checked.</Notice>
        : <Field label="Reference number" icon="qr" placeholder="COW-2026-0000" autoCapitalize="characters" value={id} onChange={(e) => setId(e.target.value)} />}
    </Screen>
  )
}
