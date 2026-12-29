import { useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Field, SearchField } from '../components/Field.jsx'
import { InfoCard, ListRow, Notice } from '../components/Cards.jsx'
import { Empty } from '../components/Extra.jsx'
import AddressFields from '../components/AddressFields.jsx'
import { ContactFields } from './Notices.jsx'
import { useToast } from '../components/Toast.jsx'
import { isRegistered, useStore } from '../store.jsx'

/** First step when an official registers a cow for a farmer */
export function CowOwner() {
  const { draft, setDraft, owners } = useStore()
  const navigate = useNavigate()
  const toast = useToast()
  const [form, setForm] = useState({ ownerId: draft?.ownerId ?? null, owner: draft?.owner ?? '', place: draft?.place ?? '', placeCode: draft?.placeCode ?? '', street: draft?.street ?? '', phone: draft?.phone ?? '', email: draft?.email ?? '' })
  const [agreed, setAgreed] = useState(Boolean(draft?.owner))
  // Typing another name means it is no longer the account that was picked.
  const set = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, ...(key === 'owner' && { ownerId: null }), [key]: e.target.value }) })
  const typed = form.owner.trim().toLowerCase()
  const matches = typed.length > 1 && !form.ownerId ? owners.filter((o) => o.name.toLowerCase().includes(typed) && (o.id || o.name !== form.owner)) : []
  const next = () => {
    if (!form.owner.trim()) return toast('Enter the owner’s name')
    // An account has its own address.
    if (!form.ownerId && !form.placeCode) return toast('Choose the barangay of the owner')
    // An account has its own email. Everyone else needs an email or a mobile number for the decision.
    if (!form.ownerId && !form.email.trim() && !form.phone.trim()) return toast('Enter the owner’s email or mobile number')
    if (!form.ownerId && form.email.trim() && !/^\S+@\S+\.\S+$/.test(form.email.trim())) return toast('This email address is not complete')
    if (!form.ownerId && form.phone.trim() && !/^(\+?63|0)?9\d{9}$/.test(form.phone.replace(/[\s().-]/g, ''))) return toast('Write the mobile number like 0917 123 4567')
    if (!agreed) return toast('The farmer must agree first')
    setDraft({ ...form, owner: form.owner.trim() })
    navigate('/register/photos')
  }
  return (
    <Screen nav={undefined} actions={<Button icon="arrow" onClick={next}>Continue to photos</Button>}>
      <TopBar />
      <Heading eyebrow="New registration" title="Cow owner">Who owns this cow? An account is not needed.</Heading>
      <Field label="Owner’s full name" icon="user" placeholder="e.g. Maria Reyes" {...set('owner')} />
      {form.ownerId && <Notice icon="check" title="Has an account">The cow will appear in this farmer’s My Cows.</Notice>}
      {matches.slice(0, 3).map((o) => <ListRow key={o.key} icon="user" title={o.name} onClick={() => setForm({ ownerId: o.id, owner: o.name, place: o.place ?? '', placeCode: o.id ? '' : o.placeCode ?? '', street: '', phone: o.phone ?? '', email: o.email ?? '' })}>{o.place || 'No address'} · {o.account ? 'has an account' : 'already in the records'}</ListRow>)}
      {form.ownerId
        ? <InfoCard rows={[['Address', form.place || 'Not given yet']]} />
        : <AddressFields key={form.placeCode && !form.street ? 'picked' : 'typed'} title="Owner’s permanent address" value={form} onChange={(address) => setForm({ ...form, ...address })} />}
      {!form.ownerId && <ContactFields set={set} />}
      <label className={`flex shrink-0 cursor-pointer items-center gap-11 rounded-13 px-14 py-13 ${agreed ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
        <input type="checkbox" checked={agreed} onChange={() => setAgreed(!agreed)} className="size-18 shrink-0 accent-maroon" />
        <span className="type-small font-medium">The farmer agrees that the municipality keeps these details.</span>
      </label>
    </Screen>
  )
}

export function Owners() {
  const { owners } = useStore()
  const [search, setSearch] = useState('')
  const shown = owners.filter((o) => `${o.name} ${o.place}`.toLowerCase().includes(search.trim().toLowerCase())).sort((a, b) => b.claims.length - a.claims.length)
  return (
    <Screen nav="registry">
      <TopBar />
      <Heading eyebrow="Farmer records" title="Owners">Help farmers, with or without an account.</Heading>
      <SearchField label="Search owner or place" value={search} onChange={setSearch} />
      {shown.map((o) => <ListRow key={o.key} icon={o.claims.length ? 'clock' : 'user'} title={o.name} to={`/owners/${encodeURIComponent(o.key)}`}>{o.claims.length ? 'Request to link a cow' : o.account ? 'Has an account' : 'No account'} · {o.place || 'No address'}</ListRow>)}
      {!shown.length && <Empty icon="user" title="No owner found" />}
    </Screen>
  )
}

export function OwnerDetail() {
  const { key } = useParams()
  const { owners, cows, act, pins, resetPin } = useStore()
  const toast = useToast()
  const owner = owners.find((o) => o.key === key)
  if (!owner) return <Navigate to="/owners" replace />
  const theirs = cows.filter((c) => (owner.id ? c.ownerId === owner.id : !c.ownerId && c.owner === owner.name))
  const answer = async (no, yes) => {
    if (await act('claim_answer', { no, yes })) toast(yes ? 'Cow linked to this account' : 'Request declined')
  }
  return (
    <Screen nav="registry">
      <TopBar label="Owners" to="/owners" />
      <Heading eyebrow="Farmer record" title={owner.name} />
      <InfoCard rows={[['Address', owner.place || 'Not given'], ['Mobile number', owner.phone || 'Not given'], ['Email', owner.email || 'Not given'], ['Account', owner.account ? 'Yes' : 'None']]} />
      {owner.claims.map((c) => <div key={c.id} className="flex shrink-0 flex-col gap-10">
        <Notice tone="warning" icon="warning" title="Request to link a cow">{c.cow}, recorded for {c.owner ?? 'another owner'}. Check the farmer’s receipt and ID before you accept.</Notice>
        <ButtonRow><Button variant="secondary" onClick={() => answer(c.id, false)}>Decline</Button><Button icon="check" onClick={() => answer(c.id, true)}>Link cow</Button></ButtonRow>
      </div>)}
      <SectionTitle>Cows</SectionTitle>
      {theirs.map((c) => (
        <div key={c.id} className="web-cell flex shrink-0 flex-col gap-8">
          <ListRow icon="cow" title={c.id} to={`/cows/${c.id}`}>{c.breed || 'Breed to be checked'} · {c.status}</ListRow>
          <ButtonRow>
            <Button variant="secondary" className="touch h-44! disabled:opacity-50" disabled={!isRegistered(c)} to={isRegistered(c) ? `/cows/${c.id}/certificate` : undefined}>Certificate</Button>
            <Button variant="secondary" className="touch h-44! disabled:opacity-50" disabled={Boolean(c.sync)} onClick={() => resetPin(c.id)}>{c.hasPin ? 'Reset PIN' : 'Make a PIN'}</Button>
          </ButtonRow>
          {pins[c.id] && c.hasPin !== false && <Notice icon="lock" title={`New PIN: ${pins[c.id]}`}>Tell only the owner. It prints the certificate one time. The old PIN no longer works.</Notice>}
        </div>
      ))}
      {!theirs.length && <Empty icon="cow" title="No cows yet" />}
    </Screen>
  )
}
