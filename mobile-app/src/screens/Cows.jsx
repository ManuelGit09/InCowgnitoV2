import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import { Heading, IconButton, SectionTitle, TopBar } from '../components/Heading.jsx'
import { FilterChip } from '../components/Chip.jsx'
import { Field, SearchField } from '../components/Field.jsx'
import { IconTile, InfoCard, ListRow, Notice } from '../components/Cards.jsx'
import CertificatePages from '../components/CertificatePage.jsx'
import CowDrawing, { bodyPart, isDrawn, MARKS, pointsOf, SIDES } from '../components/CowDrawing.jsx'
import { ChipPicker, Empty, Sheet, StatusChip } from '../components/Extra.jsx'
import { useToast } from '../components/Toast.jsx'
import { NotSentActions } from '../components/NotSent.jsx'
import { CowPhoto } from '../components/Photo.jsx'
import { call } from '../api.js'
import { printPage } from '../phone.js'
import { homeOf, isRegistered, timeNow, today, useStore } from '../store.jsx'

const BREEDS = ['Brahman', 'Holstein', 'Native']
const STATUSES = ['Active', 'Inactive', 'Pending review', 'Needs correction', 'Rejected', 'Waiting to sync', 'Not accepted']
const kind = (cow) => ([cow.breed, cow.gender].filter(Boolean).join(' · ') || (cow.sync ? 'Breed waits for sync' : 'Breed to be checked'))

export const CowCard = ({ cow }) => (
  <Link to={`/cows/${cow.id}`} className="block min-h-224 overflow-hidden rounded-16 bg-white p-1 pb-11 lift">
    <CowPhoto cow={cow} className="h-131 w-full rounded-t-[15px]" />
    <span className="flex flex-col items-start px-11 pt-9.5">
      <span className="text-[14px] leading-17 font-bold">{cow.id}</span>
      <span className="type-small mt-7.5 text-muted">{kind(cow)}</span>
      <StatusChip status={cow.status} className="mt-6" />
    </span>
  </Link>
)

export function MyCows() {
  const navigate = useNavigate()
  const { myCows } = useStore()
  const [search, setSearch] = useState('')
  const [breed, setBreed] = useState('')
  const [status, setStatus] = useState('')
  const [panel, setPanel] = useState(false)
  const found = myCows.filter((c) => (!breed || c.breed === breed) && (!status || c.status === status) && `${c.id} ${c.breed}`.toLowerCase().includes(search.trim().toLowerCase()))
  const count = found.length
  return (
    <Screen nav="cows" wide>
      <TopBar action={<IconButton icon="plus" label="Register a cow" onClick={() => navigate('/register/photos')} />} />
      <Heading eyebrow="Digital herd registry" title="My Cows">Search, track, and manage your cattle records.</Heading>
      <SearchField label="Search by cow ID or breed" value={search} onChange={setSearch} onFilter={() => setPanel(true)} />
      <div className="flex flex-wrap gap-7">
        <FilterChip label="All breeds" options={BREEDS} value={breed} onChange={setBreed} />
        <FilterChip label="All statuses" options={STATUSES} value={status} onChange={setStatus} />
      </div>
      <SectionTitle aside={<span className="type-small font-semibold text-maroon">{count} {count === 1 ? 'record' : 'records'}</span>}>Your herd</SectionTitle>
      <div className="grid grid-cols-2 gap-10 md:grid-cols-3">
        {found.map((cow) => <CowCard key={cow.id} cow={cow} />)}
      </div>
      {!found.length && <p className="type-body text-muted">No cows match your search.</p>}
      {panel && (
        <Sheet title="Filter cows" onClose={() => setPanel(false)}>
          <p className="type-label">Breed</p>
          <ChipPicker label="Breed" options={['All breeds', ...BREEDS]} value={breed || 'All breeds'} onChange={(v) => setBreed(v === 'All breeds' ? '' : v)} />
          <p className="type-label">Status</p>
          <ChipPicker label="Status" options={['All statuses', ...STATUSES]} value={status || 'All statuses'} onChange={(v) => setStatus(v === 'All statuses' ? '' : v)} />
          <Button className="mt-7 w-full" onClick={() => setPanel(false)}>Show {found.length} {found.length === 1 ? 'cow' : 'cows'}</Button>
        </Sheet>
      )}
    </Screen>
  )
}

/** Where the registration is now, from sending to approval */
function Progress({ cow }) {
  const at = cow.sync === 'waiting' ? 0 : cow.status === 'Pending review' ? 1 : 2
  const steps = [['Sent to the registry', at ? 'Received' : cow.reason ? 'Not accepted' : 'Waiting for internet'], ['Checked by the municipality', at < 1 ? 'Not started' : at === 1 ? 'Pending until approved' : 'Checked'], ['Decision', at < 2 ? 'Not yet' : cow.status]]
  return (
    <ol className="flex shrink-0 flex-col rounded-15 bg-white px-13 py-5 outline-card">
      {steps.map(([title, note], i) => (
        <li key={title} className="flex items-center gap-10 border-b border-line py-8 last:border-0">
          <IconTile icon={i < at ? 'check' : 'clock'} size={34} radius={10} iconSize={19} className={i < at ? 'bg-blush text-maroon' : 'bg-cream text-maroon-dark'} />
          <span className="flex flex-col gap-3"><span className="text-[13px] leading-16 font-semibold">{title}</span><span className="type-small text-muted">{note}</span></span>
        </li>
      ))}
    </ol>
  )
}

/** Gets the cow in the address if this person may open it */
function useCow() {
  const { id } = useParams()
  const store = useStore()
  const cow = store.findCow(id)
  const allowed = cow && (store.isMine(cow) || store.me.role !== 'farmer')
  // The registry shows only what the server has, so an official comes from the home page
  const home = Boolean(cow?.sync) && store.me.role === 'official'
  const back = home ? ['Home', homeOf('official')] : { farmer: ['My Cows', '/cows'], official: ['Registry', '/registry'] }[store.me.role]
  return { ...store, cow: allowed ? cow : null, back, tab: home ? 'home' : { farmer: 'cows', official: 'registry' }[store.me.role] }
}
const Leave = () => <Navigate to={homeOf(useStore().me.role)} replace />

const REMIND = 30 * 86400e3 // the same 30 days as REMIND_DAYS on the server

export function CowRecord() {
  const [now] = useState(() => Date.now())
  const { cow, me, isMine, online, back, tab, setDraft, act, removeWaiting } = useCow()
  const navigate = useNavigate()
  const toast = useToast()
  if (!cow) return <Leave />
  const own = isMine(cow)
  const registered = isRegistered(cow)
  const { history } = cow
  const active = cow.status === 'Active'
  // An owner without an account asks an official
  const canConfirm = online && (own || (me.role === 'official' && cow.ownerId === null))
  const until = cow.activeUntil && new Date(cow.activeUntil).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
  const soon = active && until && cow.activeUntil - now < REMIND
  const setActive = async (on) => { if (await act('set_active', { id: cow.id, active: on })) toast(on ? 'Active for one year from today' : 'Marked as inactive') }
  const fix = () => {
    setDraft(null)
    setDraft({ fix: cow.id, breed: cow.breed, gender: cow.gender, purpose: cow.purpose, cert: cow.cert, certType: cow.certType })
    navigate('/register/photos')
  }
  return (
    <Screen nav={tab} gap={11}>
      <TopBar label={back[0]} to={back[1]} />
      <div className="web-side web-photo relative h-185 shrink-0 overflow-hidden rounded-16">
        <CowPhoto cow={cow} alt={`Cow ${cow.id}`} className="size-full" />
        <StatusChip status={cow.status} onPhoto className="absolute top-12 left-12" />
      </div>
      <Heading eyebrow={registered ? 'Cattle record' : 'Pre-registration'} title={cow.id}>{kind(cow)}</Heading>

      {!registered && <>
        {cow.reason && <Notice tone="warning" icon="warning" title={cow.status}>{cow.reason}</Notice>}
        {!cow.reason && <Notice icon="clock" title="Still pending">This cow has no certificate yet. It cannot be sold or transferred until it is approved.</Notice>}
        <Progress cow={cow} />
      </>}
      <InfoCard rows={[[registered ? 'Current owner' : 'Owner', cow.owner], ['Purpose', cow.purpose], [registered ? 'Registration date' : 'Submitted', cow.date], ...(active && until ? [['Active until', until]] : [])]} />
      {!registered && <>
        {cow.sync && cow.reason
          ? <NotSentActions cow={cow} onRemove={() => { removeWaiting(cow.id); navigate(back[1], { replace: true }) }} />
          : <ListRow icon="qr" title="Receipt and PIN" to={`/receipt/${cow.id}`}>Show, print or save the receipt</ListRow>}
        {cow.status === 'Needs correction' && (own || cow.enteredBy === me.name) && <Button icon="pencil" className="w-full" onClick={fix}>Correct and submit again</Button>}
      </>}

      {registered && <>
        {cow.status === 'Inactive' && <Notice icon="clock" title="This cow is inactive">The owner marked it as inactive, or nobody confirmed it for one year. It is still registered, but it cannot be sold or transferred. {own ? 'If you still have it, press Active.' : cow.ownerId === null ? 'A Market Official can mark it as active when the owner still has it.' : 'Only the owner can mark it as active.'}</Notice>}
        {soon && <Notice tone="warning" icon="warning" title={own ? 'Do you still have this cow?' : 'Does the owner still have this cow?'}>{canConfirm ? 'Press Still active' : own ? 'Connect to the internet and press Still active' : cow.ownerId === null ? 'A Market Official must confirm it' : 'The owner must confirm it'} before {until}. Otherwise it becomes inactive.</Notice>}
        {canConfirm && <Button variant={active && !soon ? 'secondary' : undefined} icon="check" className="w-full" onClick={() => setActive(true)}>{active ? 'Still active' : 'Active'}</Button>}
        <SectionTitle>Ownership history</SectionTitle>
        {history.map((h, i) => <ListRow key={h.name + h.date} icon={i ? 'clock' : 'shield'} title={h.name}>{h.role} · {h.date}</ListRow>)}
        <Button variant="secondary" icon="shield" to={`/verify/result/${cow.id}`} className="w-full">Verify ownership</Button>
        <SectionTitle>Cow documents</SectionTitle>
        <ListRow icon="doc" title="Certificate" to={`/cows/${cow.id}/certificate`}>{own ? 'Opens without internet' : 'View or print for the owner'}</ListRow>
        {online && <ListRow icon="heart" title="Health and weight" to={`/cows/${cow.id}/health`}>Vaccinations, check-ups and weights</ListRow>}
        {online && <ListRow icon="pencil" title="Form 53 marks" to={`/cows/${cow.id}/form53`}>Brand, scar, cowlick and slit ear</ListRow>}
        {own && online && cow.status === 'Active' && <ButtonRow>
          <Button variant="secondary" icon="market" to="/sell">Sell</Button>
          <Button icon="transfer" to={`/transfers/new/${cow.id}`}>Transfer</Button>
        </ButtonRow>}
        {canConfirm && active && <button type="button" className="type-small mx-auto h-48 px-14 font-semibold text-muted underline underline-offset-2" onClick={() => setActive(false)}>Mark as inactive</button>}
      </>}
    </Screen>
  )
}

/** "22 Dec 2026, 09:12" -> "December 22, 2026", as printed on the certificate */
const printed = (date, month = 'long') => {
  const d = new Date(date.split(',')[0])
  return Number.isNaN(d.getTime()) ? date : d.toLocaleDateString('en-US', { month, day: 'numeric', year: 'numeric' })
}

/** What the certificate prints about a cow */
const certificateOf = (cow, printedBy, verifyUrl, src = (url) => url) => ({
  id: cow.id, owner: cow.owner, breed: cow.breed, sex: cow.gender.toLowerCase(), status: cow.status,
  purpose: cow.purpose === 'Other' ? 'Other' : `For ${cow.purpose}`, registered: printed(cow.date),
  location: cow.place || 'Not given', description: cow.description, marks: cow.marks, coat: cow.coat,
  photos: Object.fromEntries(Object.entries(cow.photos).map(([view, url]) => [view, src(url)])),
  history: cow.history.map((h, i, history) => ({ owner: h.name, how: h.how, from: printed(h.date, 'short'), to: i ? printed(history[i - 1].date, 'short') : '' })),
  printedAt: `${printed(today())} ${timeNow()}`, printedBy, verifyUrl: verifyUrl + cow.id,
})

/** The approved A4 certificate, the same on screen, on paper and in the PDF */
export function Certificate() {
  const { cow, tab, me, isMine, lastSync, online, src, verifyUrl } = useCow()
  const [large, setLarge] = useState(false)
  if (!cow || !isRegistered(cow)) return <Leave />
  const content = certificateOf(cow, me.name, verifyUrl, src)
  const print = () => printPage(`Certificate ${cow.id}`)
  return (
    <Screen nav={tab}>
      <TopBar label={cow.id} title={`Certificate of ${cow.id}`} to={`/cows/${cow.id}`} />
      <button type="button" aria-label="Enlarge certificate" onClick={() => setLarge(true)} className="web-side flex w-full shrink-0 flex-col gap-10 lift">
        <CertificatePages c={content} className="w-full outline-card" />
      </button>
      <Button variant="secondary" icon="search" className="w-full" onClick={() => setLarge(true)}>Enlarge</Button>
      <Button icon="download" className="w-full" onClick={print}>{isMine(cow) ? 'Download certificate PDF' : 'Print for the owner'}</Button>
      <Notice icon="sync" title={online ? 'Latest copy' : 'Saved copy'}>{online ? 'This copy is up to date.' : `Saved at the last sync: ${lastSync}. Scan the QR code for the latest status.`}</Notice>
      {large && (
        <div role="dialog" aria-modal="true" aria-label="Certificate" className="fixed inset-0 z-40 overflow-auto bg-maroon-dark">
          <div className="sticky top-0 left-0 z-1 flex h-0 w-dvw justify-end"><IconButton icon="close" label="Close" onClick={() => setLarge(false)} className="mt-12 mr-12 shrink-0" /></div>
          <div className="mx-auto flex w-900 flex-col gap-14"><CertificatePages c={content} className="w-full" /></div>
        </div>
      )}
      {createPortal(<div className="print-only"><CertificatePages c={content} /></div>, document.body)}
    </Screen>
  )
}

/** For an owner without an account: the PIN opens the certificate, it is printed one time, and then the page is empty again. */
export function PrintOnce() {
  const { id } = useParams()
  const { website } = useStore()
  const toast = useToast()
  const [pin, setPin] = useState('')
  const [busy, setBusy] = useState(false)
  const [paper, setPaper] = useState(null)
  const [done, setDone] = useState(false)
  useEffect(() => {
    if (!paper) return
    let sent = false
    const printing = () => { sent = true }
    // The first touch or key after the print window closes. "afterprint" is too early on some phones.
    const back = () => { if (sent) { setPaper(null); setDone(true) } }
    const leaving = (e) => { if (!sent) e.preventDefault() }
    const events = [['beforeprint', printing], ['pointerdown', back], ['keydown', back], ['beforeunload', leaving]]
    events.forEach(([name, run]) => window.addEventListener(name, run, true))
    return () => events.forEach(([name, run]) => window.removeEventListener(name, run, true))
  }, [paper])
  const open = async () => {
    if (!/^\d{6}$/.test(pin)) return toast('The PIN has 6 digits')
    setBusy(true)
    try {
      const { cow, verifyUrl } = await call(null, 'certificate_once', { id, pin })
      setPaper(certificateOf(cow, cow.owner, verifyUrl))
    } catch (error) { toast(error.message) }
    setPin('')
    setBusy(false)
  }
  return (
    <Screen>
      <TopBar label="Check this cow" href={`${website}verify.php?id=${encodeURIComponent(id)}`} />
      <Heading eyebrow="Owner without an account" title={done ? 'The PIN is used' : 'Print the certificate'}>{done ? `The certificate of ${id} was opened for printing.` : id}</Heading>
      {!paper && !done && <>
        <Notice tone="warning" icon="lock" title="The PIN works one time only">Prepare the printer first. On a phone you can choose “Save as PDF”.</Notice>
        <Field label="Owner’s PIN" icon="lock" type="password" inputMode="numeric" autoComplete="off" maxLength={6} placeholder="6 digits" value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))} onKeyDown={(e) => { if (e.key === 'Enter' && !busy) open() }} />
        <Button icon="arrow" className="w-full disabled:opacity-50" disabled={busy} onClick={open}>{busy ? 'Opening…' : 'Open the certificate'}</Button>
        <p className="type-small text-muted">No PIN, or was it used already? Ask a Market Official at the municipal office for a new one.</p>
      </>}
      {paper && <>
        <Notice tone="warning" icon="warning" title="Print it now">Do not close this page before you print. After printing, the certificate disappears and the PIN no longer works.</Notice>
        <Button icon="download" className="w-full" onClick={() => printPage(`Certificate ${id}`)}>Print or save as PDF</Button>
        <CertificatePages c={paper} className="w-full outline-card" />
        {createPortal(<div className="print-only"><CertificatePages c={paper} /></div>, document.body)}
      </>}
      {done && <Notice icon="shield" title="Did the printing fail?">Ask a Market Official at the municipal office for a new PIN or a printed copy.</Notice>}
    </Screen>
  )
}

const dateLabel = (d) => new Date(`${d}T00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const localToday = () => { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10) }

export function Health() {
  const { cow, tab, act } = useCow()
  const toast = useToast()
  const [adding, setAdding] = useState(false)
  const [form, setForm] = useState({ type: 'Weight', detail: '', date: localToday() })
  if (!cow || !isRegistered(cow)) return <Leave />
  const records = [...(cow.health ?? [])].sort((a, b) => b.date.localeCompare(a.date))
  const weights = records.filter((r) => r.type === 'Weight').slice(0, 6).reverse()
  const top = Math.max(...weights.map((w) => Number(w.detail)), 1)
  const save = async () => {
    const weight = form.type === 'Weight'
    if (!form.detail.trim() || (weight && !(Number(form.detail) > 0))) return toast(weight ? 'Enter the weight in kg' : 'Enter the details')
    if (!form.date || form.date > localToday()) return toast('Choose a date that is not in the future')
    if (!await act('health_add', { id: cow.id, ...form })) return
    setAdding(false)
    setForm({ ...form, detail: '' })
  }
  return (
    <Screen nav={tab}>
      <TopBar label={cow.id} to={`/cows/${cow.id}`} />
      <Heading eyebrow="Cow documents" title="Health and weight">Keep vaccinations, treatments and weights in one place.</Heading>
      {weights.length > 0 && (
        <section className="web-side shrink-0 rounded-15 bg-white px-14 pt-13 pb-12 outline-card">
          <h2 className="type-section">Weight in kg</h2>
          <div className="mt-13 flex h-110 items-end justify-around gap-8 border-b border-line">
            {weights.map((w, i) => (
              <div key={i} className="flex h-full flex-1 flex-col items-center justify-end gap-4">
                <span className="text-[11px] leading-13 font-semibold">{w.detail}</span>
                <span className={`w-24 rounded-t-4 ${i === weights.length - 1 ? 'bg-maroon' : 'bg-chart'}`} style={{ height: `${(Number(w.detail) / top) * 78}%` }} />
              </div>
            ))}
          </div>
          <div className="mt-6 flex justify-around gap-8">{weights.map((w, i) => <span key={i} className="flex-1 text-center text-[10px] leading-12 text-muted">{dateLabel(w.date).slice(0, 6)}</span>)}</div>
        </section>
      )}
      <SectionTitle>Records</SectionTitle>
      {records.map((r, i) => <ListRow key={i} icon={r.type === 'Weight' ? 'clipboard' : 'heart'} title={r.type === 'Weight' ? `${r.detail} kg` : r.detail}>{r.type} · {dateLabel(r.date)}</ListRow>)}
      {!records.length && <Empty icon="heart" title="No records yet">Add the first vaccination, check-up or weight.</Empty>}
      <Button icon="plus" className="w-full" onClick={() => setAdding(true)}>Add a record</Button>
      {adding && (
        <Sheet title="Add a record" onClose={() => setAdding(false)}>
          <ChipPicker label="Type" options={['Weight', 'Vaccination', 'Treatment', 'Check-up', 'Note']} value={form.type} onChange={(type) => setForm({ ...form, type })} />
          <Field label={form.type === 'Weight' ? 'Weight in kg' : 'Details'} inputMode={form.type === 'Weight' ? 'decimal' : 'text'} value={form.detail} onChange={(e) => setForm({ ...form, detail: e.target.value })} />
          <Field label="Date" type="date" max={localToday()} value={form.date} onChange={(e) => setForm({ ...form, date: e.target.value })} />
          <Button className="w-full" icon="check" onClick={save}>Save record</Button>
        </Sheet>
      )}
    </Screen>
  )
}

const howTo = { Brand: 'Draw the brand with your finger or the mouse.', Scar: 'Draw a line along the scar.', Cowlick: 'Tap the place of the cowlick.', 'Slit ear': 'Tap the ear with the slit.' }

/** Marks drawn here appear on the certificate */
export function Form53() {
  const { cow, tab, act } = useCow()
  const toast = useToast()
  const [tool, setTool] = useState('Brand')
  const [side, setSide] = useState('Right')
  const [marks, setMarks] = useState(cow?.marks ?? [])
  const [wrong, setWrong] = useState([]) // patches the AI marked by mistake
  const drawing = useRef(false)
  if (!cow || !isRegistered(cow)) return <Leave />
  const point = (e) => {
    const box = e.currentTarget.getBoundingClientRect()
    const at = (v, start, size, max) => Math.round(Math.min(Math.max((v - start) / size, 0), 1) * max)
    return [at(e.clientX, box.left, box.width, 800), at(e.clientY, box.top, box.height, 573)]
  }
  const start = (e) => {
    if (!e.isPrimary || e.button > 0) return
    const first = point(e)
    drawing.current = isDrawn(tool)
    if (drawing.current) e.currentTarget.setPointerCapture(e.pointerId)
    setMarks((all) => [...all, { tool, side, points: [first] }])
  }
  const move = (e) => {
    if (!drawing.current || !e.isPrimary) return
    const next = point(e)
    setMarks((all) => {
      const last = all.at(-1)
      const [x, y] = last.points.at(-1)
      if (Math.hypot(next[0] - x, next[1] - y) < 5) return all
      return [...all.slice(0, -1), { ...last, points: [...last.points, next] }]
    })
  }
  const stop = () => { drawing.current = false }
  const undo = () => { setSide(marks.at(-1).side); setMarks(marks.slice(0, -1)) }
  const own = marks.filter((m) => m.side === side)
  const coat = cow.coat && Object.fromEntries(Object.entries(cow.coat).map(([key, look]) => [key, { ...look, patches: look.patches.filter((p) => !wrong.includes(p.id)), marks: (look.marks ?? []).filter((m) => !wrong.includes(m.id)) }]))
  const found = [...(coat?.[side]?.marks ?? []), ...(coat?.[side]?.patches ?? [])]
  return (
    <Screen nav={tab}>
      <TopBar label={cow.id} to={`/cows/${cow.id}`} />
      <Heading eyebrow="Cow documents" title="Form 53 marks">These marks are printed on the certificate.</Heading>
      <ChipPicker label="Side of the cow" options={['Right', 'Left']} value={side} onChange={setSide} />
      <p className="type-strong">{SIDES[side]}</p>
      <div className="web-side shrink-0 rounded-16 bg-white p-8 outline-card">
        <CowDrawing side={side} marks={marks} coat={coat} onPointerDown={start} onPointerMove={move} onPointerUp={stop} onPointerCancel={stop} className="block w-full cursor-crosshair touch-none" />
      </div>
      <ChipPicker label="Mark" options={MARKS} value={tool} onChange={setTool} />
      <p className="type-small text-muted">{howTo[tool]}</p>
      {own.length > 0 && <InfoCard rows={own.map((m) => [m.tool, bodyPart(pointsOf(m), side)])} />}
      {found.length > 0 && <>
        <SectionTitle small>Marks and coat patches found by the AI</SectionTitle>
        <p className="type-small text-muted">Remove what is only a shadow or dirt.</p>
        {found.map((p) => (
          <div key={p.id} className="web-cell flex shrink-0 items-center gap-10 rounded-13 bg-white py-6 pr-6 pl-13 outline-card">
            <span className="size-20 shrink-0 rounded-5 outline-card" style={{ background: p.color }} aria-hidden="true" />
            <p className="type-small flex-1">{p.name}, {p.area}{p.percent && ` · ${p.percent}%`}</p>
            <IconButton icon="close" label={`Remove: ${p.name}, ${p.area}`} onClick={() => setWrong([...wrong, p.id])} />
          </div>
        ))}
      </>}
      <ButtonRow>
        <Button variant="secondary" className="disabled:opacity-50" disabled={!marks.length && !wrong.length} onClick={() => (marks.length ? undo() : setWrong(wrong.slice(0, -1)))}>Undo</Button>
        <Button icon="check" onClick={async () => { if (await act('marks', { id: cow.id, marks: marks.map((m) => ({ ...m, points: pointsOf(m) })), wrongPatches: wrong })) toast('Marks saved to the certificate') }}>Save</Button>
      </ButtonRow>
    </Screen>
  )
}
