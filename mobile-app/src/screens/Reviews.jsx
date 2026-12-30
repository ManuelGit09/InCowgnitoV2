import { Fragment, useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import Icon from '../components/Icon.jsx'
import { Field, SearchField, SelectField } from '../components/Field.jsx'
import { InfoCard, ListRow, Notice } from '../components/Cards.jsx'
import { ChipPicker, Empty, Sheet, StatusChip } from '../components/Extra.jsx'
import Double from '../components/Double.jsx'
import { OwnerContact } from './Notices.jsx'
import { useToast } from '../components/Toast.jsx'
import { CowPhoto } from '../components/Photo.jsx'
import { isChecking, resultOf, useStore, VIEWS } from '../store.jsx'

const tabs = { Pending: ['Pending review'], 'Needs correction': ['Needs correction'], Decided: ['Active', 'Inactive', 'Rejected'], 'Registered twice?': null }

/** Cows to approve. For Market Officials. */
export function Reviews() {
  const { cows, ready } = useStore()
  const [tab, setTab] = useState('Pending')
  const [search, setSearch] = useState('')
  const shown = cows.filter((c) => (tabs[tab] ? tabs[tab].includes(c.status) : c.duplicates?.length) && `${c.id} ${c.owner}`.toLowerCase().includes(search.trim().toLowerCase()))
  const groups = tab !== 'Pending' ? [['', shown]] : [
    ['Ready to approve', shown.filter((c) => ready.includes(c))],
    ['The server PC is checking', shown.filter(isChecking)],
    ['For another Market Official', shown.filter((c) => !ready.includes(c) && !isChecking(c))],
  ]
  return (
    <Screen nav="reviews" wide>
      <TopBar />
      <Heading eyebrow="Cows to approve" title="Reviews">Check each cow in person before you approve it.</Heading>
      <SearchField label="Search reference or owner" value={search} onChange={setSearch} />
      <ChipPicker label="Status" options={Object.keys(tabs)} value={tab} onChange={setTab} />
      {groups.filter(([, list]) => list.length).map(([title, list]) => (
        <Fragment key={title}>
          {title && <SectionTitle>{title} ({list.length})</SectionTitle>}
          {list.map((c) => <ListRow key={c.id} icon={isChecking(c) ? 'sync' : 'clipboard'} title={c.owner} to={`/reviews/${c.id}`}>{c.id} · {isChecking(c) ? 'The result comes by itself' : ready.includes(c) ? resultOf(c) : c.breed || 'Breed to be checked'}</ListRow>)}
        </Fragment>
      ))}
      {!shown.length && <Empty icon="check" title="Nothing to show">No registrations here right now.</Empty>}
    </Screen>
  )
}

const PARTS = { front: 'front photo', back: 'back photo', left: 'left photo', right: 'right photo', certificate: 'certificate', compare: 'other cows' }
const checks = ['I saw the actual cow', 'The photos match the cow', 'The original certificate matches']
const reasons = { 'Needs correction': ['Certificate photo is blurry', 'Photo shows the wrong side', 'Owner’s name does not match'], Rejected: ['Possible duplicate', 'Certificate is not valid', 'Cow does not match the photos'] }

export function ReviewDetail() {
  const { id } = useParams()
  const { me, findCow, act } = useStore()
  const [seen, setSeen] = useState({ breed: '', gender: '' })
  const navigate = useNavigate()
  const toast = useToast()
  const [done, setDone] = useState([])
  const [text, setText] = useState(null) // the corrected description
  const [different, setDifferent] = useState(false)
  const [sameCow, setSameCow] = useState(false)
  const [asking, setAsking] = useState(null)
  const [reason, setReason] = useState('')
  const cow = findCow(id)
  if (!cow || cow.sync === 'waiting') return <Navigate to="/reviews" replace />
  const decide = async (status, why) => {
    if (!await act('decide', { id, status: { Active: 'approved', Rejected: 'rejected', 'Needs correction': 'correction' }[status], reason: why, different, same_cow: sameCow, ...seen, ...(text !== null && { description: text }) })) return
    if (textOwner) { toast('Saved. Now text or call the owner'); return navigate('/messages', { replace: true }) }
    toast(status === 'Active' ? 'Cow approved' : status === 'Rejected' ? 'Registration rejected' : 'Sent back for correction')
    navigate('/reviews', { replace: true })
  }
  // The decision must reach the owner.
  const unreachable = !cow.ownerId && !cow.contact?.email && !cow.contact?.phone
  const textOwner = !cow.ownerId && !cow.contact?.email
  const blocked = cow.ownerId === me.id ? 'This is your own cow' : null
  const pending = cow.status === 'Pending review'
  const doubles = cow.duplicates ?? []
  // The server PC identifies, describes and reads first. New results arrive with the next sync.
  const { left = [], problems = [], wrongSide = [], paper = {}, breedDoubt, mixed, breed: aiBreed, gender: aiGender } = cow.check ?? {}
  const checking = pending && left.length > 0
  const mustCompare = doubles.some((d) => d.approved)
  const rows = [['Owner', cow.owner], ['Entered by', cow.enteredBy], ['Breed and gender', [cow.breed, cow.gender].filter(Boolean).join(' · ') || 'To be checked'], ['Purpose', cow.purpose], ['Certificate', cow.cert || 'Not given'], ['Address', cow.place || 'Not given'], ['Submitted', cow.date]]
  if (cow.decidedBy) rows.push(['Decided by', cow.decidedBy])
  return (
    <Screen nav="reviews" gap={11}>
      <TopBar label="Reviews" to="/reviews" />
      <Heading eyebrow="Registration review" title={cow.id} />
      <div><StatusChip status={cow.status} /></div>
      {cow.reason && <Notice tone="warning" icon="warning" title="Reason given">{cow.reason}</Notice>}
      <div className="grid grid-cols-4 gap-7">
        {VIEWS.map((v) => <a key={v} href={cow.photos[v]} target="_blank" rel="noreferrer"><CowPhoto cow={cow} view={v} alt={`${v} view. Open full size`} className="aspect-[81.25/55] w-full rounded-9" /></a>)}
      </div>
      <InfoCard rows={rows} />
      {!cow.ownerId && <OwnerContact cow={cow} />}
      {doubles.map((d) => (d.approved && ['Active', 'Inactive'].includes(cow.status) && findCow(d.id)) ? <Double key={d.id} cow={cow} other={findCow(d.id)} why={d.why} /> : <ListRow key={d.id} icon="warning" title={`Same cow as ${d.id}?`} to={`/reviews/${d.id}`}>{d.why.join('. ')}</ListRow>)}
      {cow.document
        ? <a href={cow.document} target="_blank" rel="noreferrer" className="type-strong flex h-50 shrink-0 items-center justify-center gap-8.5 rounded-14 bg-white text-maroon outline-card"><Icon name="doc" size={18} box={16} />Open the certificate</a>
        : <Notice tone="warning" icon="doc" title="No certificate photo">Ask the owner for the original paper.</Notice>}
      {pending && blocked && <Notice tone="warning" icon="warning" title={blocked}>Another Market Official must decide.</Notice>}
      {pending && (checking
        ? <Notice icon="sync" title="The server PC is checking this cow">Still to do: {left.map((p) => PARTS[p]).join(', ')}. You can approve when it is finished.</Notice>
        : <Notice icon="check" title="Checked by the server PC">Compare the result with the cow and the paper. Make sure all four photos show the same cow.</Notice>)}
      {(aiBreed || cow.description || Object.keys(paper).length > 0) && <>
        <SectionTitle>What the server PC found</SectionTitle>
        <InfoCard rows={[['Breed and gender', [aiBreed, aiGender].filter(Boolean).join(' · ') || 'Not found'], ...Object.entries(paper).map(([k, v]) => [`${k} on the certificate`, v])]} />
        {cow.description && <Notice icon="cow" title="Description">{cow.description}</Notice>}
      </>}
      {pending && aiBreed && cow.breed && aiBreed !== cow.breed && <Notice tone="warning" icon="warning" title="The breed is different">The registration says {cow.breed}, but the AI sees {aiBreed}.</Notice>}
      {pending && wrongSide.length > 0 && <Notice tone="warning" icon="warning" title="Look at these photos">The AI does not see the right side of a cow in: {wrongSide.join(', ')}.</Notice>}
      {pending && problems.map((p) => <Notice key={p.part} tone="warning" icon="warning" title={`Not checked: ${PARTS[p.part]}`}>{p.why}</Notice>)}
      {pending && !blocked && <>
        <SectionTitle>Checked in person</SectionTitle>
        {checks.map((text) => {
          const on = done.includes(text)
          return (
            <label key={text} className={`type-strong flex h-50 shrink-0 cursor-pointer items-center gap-11 rounded-13 px-14 ${on ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
              <input type="checkbox" checked={on} onChange={() => setDone(on ? done.filter((x) => x !== text) : [...done, text])} className="size-18 accent-maroon" />{text}
            </label>
          )
        })}
        {mustCompare && (
          <label className={`type-strong flex min-h-50 shrink-0 cursor-pointer items-center gap-11 rounded-13 px-14 py-8 ${different ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
            <input type="checkbox" checked={different} onChange={() => setDifferent(!different)} className="size-18 shrink-0 accent-maroon" />I compared both. These are different cows
          </label>
        )}
        {mixed && <>
          <Notice tone="warning" icon="warning" title="Are these photos of one cow?">{mixed}</Notice>
          <label className={`type-strong flex min-h-50 shrink-0 cursor-pointer items-center gap-11 rounded-13 px-14 py-8 ${sameCow ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
            <input type="checkbox" checked={sameCow} onChange={() => setSameCow(!sameCow)} className="size-18 shrink-0 accent-maroon" />I compared the four photos. They show the same cow
          </label>
        </>}
        {breedDoubt && <Notice tone="warning" icon="warning" title="Check the breed">{breedDoubt}</Notice>}
        <div className="grid shrink-0 grid-cols-2 gap-8">
          <SelectField label="Breed you see" options={['Choose', 'Brahman', 'Holstein', 'Native']} value={seen.breed || cow.breed || 'Choose'} onChange={(e) => setSeen({ ...seen, breed: e.target.value })} />
          <SelectField label="Gender you see" options={['Choose', 'Female', 'Male']} value={seen.gender || cow.gender || 'Choose'} onChange={(e) => setSeen({ ...seen, gender: e.target.value })} />
        </div>
        <Field label="Description on the certificate" maxLength={240} value={text ?? cow.description ?? ''} onChange={(e) => setText(e.target.value)} />
        <Button icon="check" className="w-full disabled:opacity-50" disabled={checking || unreachable || done.length < checks.length || (mustCompare && !different) || (Boolean(mixed) && !sameCow)} onClick={() => decide('Active')}>Approve registration</Button>
        <div className="grid shrink-0 grid-cols-2 gap-8">
          <Button variant="secondary" className="disabled:opacity-50" disabled={unreachable} onClick={() => { setReason(''); setAsking('Needs correction') }}>Needs correction</Button>
          <Button variant="secondary" className="disabled:opacity-50" disabled={unreachable} onClick={() => { setReason(''); setAsking('Rejected') }}>Reject</Button>
        </div>
      </>}
      <ListRow icon="clock" title="Decisions on this cow" to={`/history/${cow.id}`}>Approved or rejected, and who decided</ListRow>
      {asking && (
        <Sheet title={asking === 'Rejected' ? 'Reject registration' : 'What needs correction?'} onClose={() => setAsking(null)}>
          <ChipPicker label="Common reasons" options={reasons[asking]} value={reason} onChange={setReason} />
          <Field label="Reason shown to the owner" value={reason} onChange={(e) => setReason(e.target.value)} />
          <Button className="w-full disabled:opacity-50" disabled={!reason.trim()} onClick={() => decide(asking, reason.trim())}>{asking === 'Rejected' ? 'Reject registration' : 'Send back to owner'}</Button>
        </Sheet>
      )}
    </Screen>
  )
}
