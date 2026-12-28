import { useState } from 'react'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { FilterChip } from '../components/Chip.jsx'
import { Field, SearchField } from '../components/Field.jsx'
import { ListRow, Notice } from '../components/Cards.jsx'
import { ChipPicker, Empty, Sheet, StatusChip } from '../components/Extra.jsx'
import { useToast } from '../components/Toast.jsx'
import { phone } from '../phone.js'
import { useStore } from '../store.jsx'

const quote = (v) => {
  const text = String(v ?? '')
  const safe = /^[=+\-@]/.test(text) ? `'${text}` : text // stops spreadsheet formulas in names
  return `"${safe.replaceAll('"', '""')}"`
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
      <ButtonRow><Button variant="soft" icon="pin" to="/registry/map">Cows by place</Button><Button variant="soft" icon="download" onClick={save}>Export CSV</Button></ButtonRow>
      <SectionTitle aside={<span className="type-small font-semibold text-maroon">{shown.length} shown</span>}>Cows</SectionTitle>
      {shown.map((c) => <ListRow key={c.id} icon="cow" title={c.id} to={`/cows/${c.id}`}>{c.owner} · {c.status}</ListRow>)}
      {!shown.length && <Empty icon="search" title="No cows match" />}
    </Screen>
  )
}

const byPlace = (cows) => {
  const groups = {}
  for (const c of cows) if (!c.sync) (groups[c.place?.trim() || 'No address given'] ??= []).push(c)
  return groups
}

/** Cows grouped by the address given at registration. The records hold no exact location. */
export function CowMap() {
  const { cows } = useStore()
  const [picked, setPicked] = useState(null)
  const groups = Object.entries(byPlace(cows)).sort((a, b) => b[1].length - a[1].length)
  const [place, list] = groups.find(([p]) => p === picked) ?? groups[0] ?? ['', []]
  const most = groups[0]?.[1].length ?? 1
  return (
    <Screen nav="registry" wide>
      <TopBar label="Registry" to="/registry" />
      <Heading eyebrow="All registered cattle" title="Cows by place">Tap a place to see its cows.</Heading>
      <div className="flex shrink-0 flex-col gap-8">
        {groups.map(([p, inside]) => (
          <button key={p} type="button" aria-pressed={p === place} onClick={() => setPicked(p)} className={`flex min-h-56 flex-col justify-center gap-7 rounded-13 px-13 text-left ${p === place ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
            <span className="type-strong flex justify-between gap-10"><span className="min-w-0 truncate">{p}</span><span className="text-maroon">{inside.length}</span></span>
            <span className="h-6 rounded-full bg-maroon" style={{ width: `${(inside.length / most) * 100}%` }} />
          </button>
        ))}
      </div>
      {place && <SectionTitle>{place}</SectionTitle>}
      {list.map((c) => <ListRow key={c.id} icon="pin" title={c.id} to={`/cows/${c.id}`}>{c.owner} · {c.breed || 'Breed to be checked'}</ListRow>)}
      {!groups.length && <Empty icon="pin" title="No cows yet" />}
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
  const [given, setGiven] = useState(null) // a new password, shown once
  const picked = users.find((u) => u.id === id)
  const own = picked?.id === me.id
  const shown = users.filter((u) => tab === 'All' || u.status === tab)
  const set = async (status, message) => { if (await act('user_status', { id, status })) { setId(null); toast(message) } }
  const reset = async () => {
    const a = await act('password_reset', { id })
    if (a) { setGiven({ name: picked.name, password: a.password }); setId(null) }
  }
  const add = async () => {
    if (!form.name.trim() || !form.email.trim()) return toast('Enter the full name and email')
    const a = await act('official_add', form)
    if (a) { setGiven({ name: form.name, password: a.password }); setAdding(false); setForm({ name: '', email: '' }) }
  }
  return (
    <Screen nav="profile">
      <TopBar label="Profile" to="/account" />
      <Heading eyebrow="Accounts" title="Users">New Market Officials need your approval.</Heading>
      <ChipPicker label="Status" options={['All', 'For approval', 'Active', 'Suspended']} value={tab} onChange={setTab} />
      {shown.map((u) => <ListRow key={u.id} icon={u.type.startsWith('Farmer') ? 'user' : 'shield'} title={u.name} onClick={() => setId(u.id)}>{u.type} · {u.status}</ListRow>)}
      {!shown.length && <Empty icon="users" title="No users here" />}
      <Button variant="secondary" icon="plus" className="w-full" onClick={() => setAdding(true)}>Add a Market Official</Button>
      {picked && (
        <Sheet title={picked.name} onClose={() => setId(null)}>
          <div><StatusChip status={picked.status} /></div>
          <p className="type-body text-muted">{picked.type} · {picked.email}</p>
          {own && <Notice icon="shield" title="This is you">You cannot change your own account here.</Notice>}
          {!own && picked.status === 'For approval' && <ButtonRow><Button variant="secondary" onClick={() => set('declined', 'Request declined')}>Decline</Button><Button icon="check" onClick={() => set('active', 'Account approved')}>Approve</Button></ButtonRow>}
          {!own && picked.status === 'Active' && <>
            <Button variant="secondary" icon="lock" className="w-full" onClick={reset}>Give a new password</Button>
            <Button className="w-full" onClick={() => set('suspended', 'Account suspended')}>Suspend account</Button>
          </>}
          {!own && picked.status === 'Suspended' && <Button className="w-full" onClick={() => set('active', 'Account active again')}>Make active again</Button>}
        </Sheet>
      )}
      {given && (
        <Sheet title="New password" onClose={() => setGiven(null)}>
          <p className="type-body text-muted">For {given.name}. It is shown only once.</p>
          <p className="rounded-13 bg-blush py-14 text-center text-[22px] leading-27 font-bold break-all text-maroon select-all">{given.password}</p>
          <Notice icon="lock" title="Give it in person">Check the person’s ID first. They should change it after logging in.</Notice>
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
  const toast = useToast()
  const [id, setId] = useState('')
  const [sent, setSent] = useState(false)
  const send = async () => {
    const ref = id.trim().toUpperCase()
    if (!/^COW-\d{4}-\d{3,}$/.test(ref)) return toast('Use the format COW-2026-0000')
    if (await act('claim', { id: ref })) setSent(true)
  }
  return (
    <Screen actions={sent ? <Button to="/home" icon="arrow">Back to Home</Button> : <Button icon="arrow" onClick={send}>Send request</Button>}>
      <TopBar label="Account" to="/account" />
      <Heading eyebrow="Receipt" title={sent ? 'Request sent' : 'Add a cow'}>{sent ? 'Show your receipt and ID to a Market Official to finish.' : 'Did an official register a cow for you? Enter the number on your receipt.'}</Heading>
      {sent
        ? <Notice icon="clock" title="Waiting for a check">The cow appears in My Cows after your receipt and ID are checked.</Notice>
        : <Field label="Reference number" icon="qr" placeholder="COW-2026-0000" autoCapitalize="characters" value={id} onChange={(e) => setId(e.target.value)} />}
    </Screen>
  )
}
