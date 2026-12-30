import { useState } from 'react'
import { Link } from 'react-router-dom'
import Button from './Button.jsx'
import Icon from './Icon.jsx'
import { ListRow } from './Cards.jsx'
import { Field } from './Field.jsx'
import { Sheet } from './Extra.jsx'
import { useToast } from './Toast.jsx'
import { useStore } from '../store.jsx'

/** Registrations that the server did not accept. They stay on the home page with the reason until the person removes them. */
export function NotSentList() {
  const { refused } = useStore()
  return refused.map((cow) => (
    <Link key={cow.id} to={`/cows/${cow.id}`} className="type-small flex shrink-0 items-center rounded-13 bg-cream py-10 pr-14 text-maroon-dark">
      <Icon name="warning" size={19} box={38} className="text-maroon" />
      <span className="flex min-w-0 flex-1 flex-col gap-3"><span className="font-bold">{cow.id} was not accepted</span><span>{cow.reason}</span></span>
      <Icon name="chevronRight" size={18} className="ml-8 text-maroon" />
    </Link>
  ))
}

/** What can be done with a registration that was not accepted */
export function NotSentActions({ cow, onRemove }) {
  const { me, online, findCow, sendAgain } = useStore()
  const toast = useToast()
  const [email, setEmail] = useState(null) // the corrected address, while its panel is open
  const [busy, setBusy] = useState(false)
  const other = findCow(cow.reason.match(/COW-\d{4}-\d{4}/)?.[0])
  const again = async (change) => {
    if (change && !/^\S+@\S+\.\S+$/.test(change.email)) return toast('This email address is not complete')
    setBusy(true)
    await sendAgain(cow.id, change)
    setBusy(false)
    setEmail(null)
  }
  return (
    <>
      {other && other.id !== cow.id && <ListRow icon="cow" title={`Open ${other.id}`} to={`/cows/${other.id}`}>The cow that is already registered</ListRow>}
      {me.role === 'official' && !cow.ownerId && <ListRow icon="mail" title="Correct the owner’s email" onClick={() => setEmail(cow.contact.email)}>{cow.contact.email || cow.contact.phone || 'No email or mobile number'}</ListRow>}
      <Button icon="sync" disabled={!online || busy} className="w-full disabled:opacity-50" onClick={() => again()}>{busy ? 'Sending…' : 'Send again'}</Button>
      <Button variant="secondary" icon="close" disabled={busy} className="w-full disabled:opacity-50" onClick={onRemove}>Remove from this phone</Button>
      {email !== null && (
        <Sheet title="Email of the owner" onClose={() => setEmail(null)}>
          <Field label="Email" icon="mail" type="email" placeholder="name@gmail.com" value={email} onChange={(e) => setEmail(e.target.value)} />
          <p className="type-small text-muted">The registration is checked again. If it is still refused, the reason is sent to this address.</p>
          <Button icon="arrow" disabled={!online || busy} className="w-full disabled:opacity-50" onClick={() => again({ email: email.trim() })}>{busy ? 'Sending…' : 'Save and send'}</Button>
        </Sheet>
      )}
    </>
  )
}
