import { useCallback, useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import Icon from '../components/Icon.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Field, SearchField } from '../components/Field.jsx'
import { ListRow, Notice } from '../components/Cards.jsx'
import { Chip } from '../components/Chip.jsx'
import { ChipPicker, Empty, Sheet } from '../components/Extra.jsx'
import { useToast } from '../components/Toast.jsx'
import { phone } from '../phone.js'
import { when } from '../activity.js'
import { dateOf, useStore } from '../store.jsx'

const card = 'web-cell flex w-full shrink-0 flex-col gap-5 rounded-15 bg-white px-14 py-13 text-left outline-card'
const moment = (ms) => `${dateOf(ms)}, ${new Date(ms).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}`

/** Decisions and other news. Opening this screen marks them as read. */
export function Notices() {
  const { notices, act, online } = useStore()
  const navigate = useNavigate()
  const [fresh] = useState(() => new Set(notices.filter((n) => !n.read).map((n) => n.id))) // keeps the "New" mark while the screen is open
  const newest = notices.find((n) => !n.read)?.id
  useEffect(() => { if (newest && online) act('notices_read', { until: newest }) }, [newest, online, act])
  return (
    <Screen>
      <TopBar />
      <Heading eyebrow="Your account" title="Notifications">Decisions and news about your cows, transfers and account.</Heading>
      {notices.map((n) => {
        const Tag = n.link ? 'button' : 'div'
        return (
          <Tag key={n.id} {...(n.link && { type: 'button', onClick: () => navigate(n.link) })} className={card}>
            <span className="flex w-full items-start justify-between gap-10"><span className="type-strong">{n.title}</span>{(fresh.has(n.id) || !n.read) && <Chip tone="cream">New</Chip>}</span>
            <span className="type-body text-ink">{n.text}</span>
            <span className="type-small text-muted">{when(n.at)}</span>
          </Tag>
        )
      })}
      {!notices.length && <Empty icon="message" title="No notifications yet">When something is decided, you read it here.</Empty>}
    </Screen>
  )
}

const DECISIONS = { All: '', Approved: 'approved', Rejected: 'rejected', 'Sent back': 'correction' }
const LOOK = { approved: ['blush', 'check'], rejected: ['dark', 'close'], correction: ['cream', 'clock'] }

/** Which registrations were approved, rejected or sent back, and who decided. Farmers see those of their own cows. */
export function History() {
  const { cow = '' } = useParams()
  return <HistoryList key={cow} cow={cow} />
}
function HistoryList({ cow }) {
  const { me, act } = useStore()
  const official = me.role === 'official'
  const [decision, setDecision] = useState('All')
  const [search, setSearch] = useState(cow)
  const [found, setFound] = useState(null) // null: still loading
  const [failed, setFailed] = useState(false)
  const load = useCallback(async (before) => (await act('history', { decision: DECISIONS[decision], search, before }))?.history, [act, decision, search])
  useEffect(() => {
    let here = true
    const timer = setTimeout(async () => { // waits until the person stops typing
      setFound(null)
      const h = await load()
      if (!here) return
      setFailed(!h)
      if (h) setFound(h)
    }, 300)
    return () => { here = false; clearTimeout(timer) }
  }, [load])
  const older = async () => {
    const h = await load(found.lines.at(-1).id)
    if (h) setFound({ more: h.more, lines: [...found.lines, ...h.lines] })
  }
  return (
    <Screen>
      <TopBar label="Account" to="/account" />
      <Heading eyebrow="Registrations" title="Action history">{official ? 'Each registration that was approved, rejected or sent back, and who decided.' : 'The decisions on your cows, and who decided.'}</Heading>
      <SearchField label={official ? 'Search cow, owner or official' : 'Search cow or official'} value={search} onChange={setSearch} />
      <ChipPicker label="Decision" options={Object.keys(DECISIONS)} value={decision} onChange={setDecision} />
      {found?.lines.map((l) => (
        <article key={l.id} className={card}>
          <p><Chip tone={LOOK[l.decision][0]} icon={LOOK[l.decision][1]}>{l.action}</Chip></p>
          <p className="type-strong">{[l.cow, l.target].filter(Boolean).join(' · ')}</p>
          <p className="type-body text-ink">Decided by <b>{l.who}</b>{l.mine ? ' (you)' : ''}</p>
          {l.changes.map((c) => <p key={c.name} className="type-small break-words text-ink">{c.name}: {c.new}</p>)}
          <p className="type-small text-muted">{moment(l.at)}</p>
        </article>
      ))}
      {!found && !failed && <p role="status" className="type-body text-muted">Loading the decisions…</p>}
      {failed && <Notice tone="warning" icon="warning" title="The history could not be loaded">Check the connection, then open this screen again.</Notice>}
      {found && !found.lines.length && (search || decision !== 'All'
        ? <Empty icon="clock" title="Nothing found">Change the search or the decision.</Empty>
        : <Empty icon="clock" title="No decisions yet">Decisions on registrations appear here.</Empty>)}
      {found?.more && <Button variant="secondary" className="w-full" onClick={older}>Older decisions</Button>}
    </Screen>
  )
}

const STATUS = { waiting: ['clock', 'Email is waiting'], sent: ['check', 'Email sent'], told: ['check', 'Told by an official'], failed: ['close', 'Not sent'] }

/** Owners with only a mobile number: an official sends the text or calls */
export function Messages() {
  const { messages, mail, act } = useStore()
  const toast = useToast()
  const todo = messages.filter((m) => m.status === 'todo')
  const rest = messages.filter((m) => m.status !== 'todo').slice(0, 30)
  const text = (m) => { const to = `sms:${m.phone}?body=${encodeURIComponent(m.text)}`; if (phone) phone.open(to); else location.href = to }
  const told = async (m) => { if (await act('message_told', { id: m.id })) toast('Marked as told') }
  return (
    <Screen>
      <TopBar />
      <Heading eyebrow="Decisions" title="Messages to owners">Emails are sent by the server PC. Owners with only a mobile number need a text or a call from you.</Heading>
      {!mail && <Notice tone="warning" icon="mail" title="Emails are not sent yet">Gmail must be set up in the InCOWgnito window on the server PC. Waiting emails are then sent.</Notice>}
      <SectionTitle>To text or call</SectionTitle>
      {todo.map((m) => (
        <article key={m.id} className={card}>
          <p className="type-strong">{m.name}</p>
          <p className="type-small text-muted">{m.phone || 'No mobile number'}{m.problem ? ` · ${m.problem}: ${m.email}` : ''}</p>
          <p className="type-body break-words">{m.text}</p>
          <div className="pt-5"><ButtonRow><Button variant="secondary" disabled={!m.phone} className="disabled:opacity-50" onClick={() => text(m)}>Send text</Button><Button icon="check" onClick={() => told(m)}>Mark as told</Button></ButtonRow></div>
        </article>
      ))}
      {!todo.length && <Empty icon="check" title="No owner is waiting">Nobody needs a text or a call now.</Empty>}
      {rest.length > 0 && <SectionTitle>Sent and waiting</SectionTitle>}
      {rest.map((m) => (
        <article key={m.id} className={card}>
          <p className="type-strong">{m.title}</p>
          <p className="type-small break-words text-muted">{m.name} · {m.email || m.phone} · {when(m.at)}{m.by ? ` · ${m.by}` : ''}</p>
          <p className="flex items-center gap-6 text-[12px] leading-15 font-semibold text-maroon"><Icon name={STATUS[m.status][0]} size={14} />{STATUS[m.status][1]}</p>
        </article>
      ))}
    </Screen>
  )
}

/** Email and mobile number of an owner without an account. The decision is sent there. */
export function OwnerContact({ cow }) {
  const { act } = useStore()
  const toast = useToast()
  const [open, setOpen] = useState(false)
  const [form, setForm] = useState({ email: '', phone: '' })
  const { email, phone: number } = cow.contact ?? {}
  const none = !email && !number
  const set = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }) })
  const save = async () => { if (await act('owner_contact', { id: cow.id, ...form })) { setOpen(false); toast('Contact saved') } }
  return <>
    {none && <Notice tone="warning" icon="warning" title="No email or mobile number">Add one before you decide, so {cow.owner} gets the decision.</Notice>}
    <ListRow icon="mail" title={none ? 'Add a contact' : 'Contact of the owner'} onClick={() => { setForm({ email: email ?? '', phone: number ?? '' }); setOpen(true) }}>{[email, number].filter(Boolean).join(' · ') || 'Email or mobile number'}</ListRow>
    {open && (
      <Sheet title={`Contact of ${cow.owner}`} onClose={() => setOpen(false)}>
        <ContactFields set={set} />
        <Button icon="check" className="w-full" onClick={save}>Save contact</Button>
      </Sheet>
    )}
  </>
}
export const ContactFields = ({ set }) => <>
  <Field label="Email" icon="mail" type="email" placeholder="name@gmail.com" {...set('email')} />
  <Field label="Mobile number" inputMode="tel" placeholder="0917 123 4567" {...set('phone')} />
  <p className="type-small text-muted">One of the two is needed. The decision is sent there. The email is used first.</p>
</>
