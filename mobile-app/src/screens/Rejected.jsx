import { Link } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Chip } from '../components/Chip.jsx'
import { Empty } from '../components/Extra.jsx'
import { NotSentList } from '../components/NotSent.jsx'
import { when } from '../activity.js'
import { homeOf, useStore } from '../store.jsx'

const card = 'web-cell flex w-full shrink-0 flex-col gap-5 rounded-15 bg-white px-14 py-13 text-left outline-card'

function Case({ to, chip, title, text, note }) {
  const Tag = to ? Link : 'div'
  return (
    <Tag {...(to && { to })} className={card}>
      <span><Chip tone="dark" icon="close">{chip}</Chip></span>
      <span className="type-strong">{title}</span>
      <span className="type-body break-words text-ink">{text}</span>
      <span className="type-small text-muted">{note}</span>
    </Tag>
  )
}

/** Every registration that was not accepted: rejected by an official, or refused because the cow is already registered */
export default function Rejected() {
  const { me, cows, refused, refusals } = useStore()
  const official = me.role === 'official'
  const rejected = cows.filter((c) => c.status === 'Rejected').sort((a, b) => (b.decidedAt ?? b.at) - (a.decidedAt ?? a.at))
  return (
    <Screen nav="home">
      <TopBar label="Home" to={homeOf(me.role)} />
      <Heading eyebrow="Registrations" title="Rejected registrations">{official ? 'Rejected by a Market Official, or refused because the cow is already registered.' : 'Your registrations that were not accepted, and why.'}</Heading>
      {refused.length > 0 && <><SectionTitle>Still on this phone ({refused.length})</SectionTitle><NotSentList /></>}
      {rejected.length > 0 && <SectionTitle>Rejected by an official ({rejected.length})</SectionTitle>}
      {rejected.map((c) => (
        <Case key={c.id} to={official ? `/reviews/${c.id}` : `/cows/${c.id}`} chip="Rejected" title={official ? `${c.id} · ${c.owner}` : c.id} text={`Reason: ${c.reason || 'Not given'}`}
          note={[c.decidedBy && `Decided by ${c.decidedBy}`, when(c.decidedAt ?? c.at)].filter(Boolean).join(' · ')} />
      ))}
      {refusals.length > 0 && <SectionTitle>Already registered ({refusals.length})</SectionTitle>}
      {refusals.map((r) => <Case key={r.id} to={r.link} chip="Refused" title={r.title} text={r.text} note={[r.by && `Sent by ${r.by}`, when(r.at)].filter(Boolean).join(' · ')} />)}
      {!refused.length && !rejected.length && !refusals.length && <Empty icon="check" title="Nothing was rejected">Registrations that are not accepted appear here with the reason.</Empty>}
    </Screen>
  )
}
