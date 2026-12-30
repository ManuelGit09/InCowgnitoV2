import { useState } from 'react'
import { Navigate, useLocation, useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Field, SelectField } from '../components/Field.jsx'
import { InfoCard, ListRow, Notice } from '../components/Cards.jsx'
import { ChipPicker, Empty, StatusChip } from '../components/Extra.jsx'
import { useToast } from '../components/Toast.jsx'
import { homeOf, peso, useStore } from '../store.jsx'

const open = (t) => t.status.startsWith('Waiting')

/** Owners see their own transfers. Market Officials see the ones waiting for their decision. */
export function Transfers() {
  const { me, transfers, myCows } = useStore()
  const official = me.role === 'official'
  const [tab, setTab] = useState(official ? 'To approve' : 'Active')
  const mine = official ? transfers : transfers.filter((t) => [t.fromId, t.toId].includes(me.id))
  const first = official ? (t) => t.status === 'Waiting for official' : open
  const shown = mine.filter((t) => (tab === 'History' ? !open(t) : first(t)))
  const canStart = !official && myCows.some((c) => c.status === 'Active')
  return (
    <Screen nav={official ? 'transfers' : 'home'}>
      <TopBar />
      <Heading eyebrow="Ownership records" title={official ? 'Transfers' : 'Ownership transfer'}>{official ? 'Only a Market Official can approve a transfer.' : 'The buyer accepts first, then a Market Official approves.'}</Heading>
      <ChipPicker label="Show" options={[official ? 'To approve' : 'Active', 'History']} value={tab} onChange={setTab} />
      {shown.map((t) => <ListRow key={t.id} icon="transfer" title={t.cow} to={`/transfers/${t.id}`}>{t.status} · {t.date}</ListRow>)}
      {!shown.length && <Empty icon="transfer" title="Nothing here">{tab === 'History' ? 'Finished transfers will appear here.' : 'No transfer is waiting right now.'}</Empty>}
      {canStart && <Button icon="plus" to="/transfers/new" className="w-full">Start a transfer</Button>}
    </Screen>
  )
}

export function NewTransfer() {
  const { cowId } = useParams()
  const { myCows, transfers, act } = useStore()
  const navigate = useNavigate()
  const toast = useToast()
  const free = myCows.filter((c) => c.status === 'Active' && !transfers.some((t) => t.cow === c.id && open(t)))
  const [cow, setCow] = useState(free.find((c) => c.id === cowId)?.id ?? free[0]?.id)
  const [buyer, setBuyer] = useState('')
  const [price, setPrice] = useState('')
  const send = async () => {
    if (!buyer.trim()) return toast('Enter the buyer’s email')
    const a = await act('transfer_start', { id: cow, email: buyer, price: price.replace(/[^\d.]/g, '') })
    if (a) navigate(`/transfers/${a.transfer}`, { replace: true })
  }
  return (
    <Screen actions={free.length > 0 && <Button icon="arrow" onClick={send}>Send to buyer</Button>}>
      <TopBar label="Ownership transfer" to="/transfers" />
      <Heading eyebrow="Ownership records" title="Start a transfer">You stay the owner until a Market Official approves.</Heading>
      {!free.length && <Empty icon="cow" title="No cow can be transferred now">Only approved, active cows without an open transfer can be chosen.</Empty>}
      {free.length > 0 && <>
        <SelectField label="Cow" options={free.map((c) => c.id)} value={cow} onChange={(e) => setCow(e.target.value)} />
        <Field label="Buyer’s email" icon="mail" type="email" placeholder="Email of the buyer’s account" value={buyer} onChange={(e) => setBuyer(e.target.value)} />
        <Field label="Price in pesos (optional)" placeholder="e.g. 58000" inputMode="numeric" value={price} onChange={(e) => setPrice(e.target.value)} />
        <Notice icon="doc" title="Prepare the Type B paper">The official checks the Katibayan ng Paglilipat before approving.</Notice>
      </>}
    </Screen>
  )
}

export function TransferDetail() {
  const { id } = useParams()
  const { me, transfers, act } = useStore()
  const { state } = useLocation() // chat: opened from a conversation, so Back returns there
  const toast = useToast()
  const t = transfers.find((x) => x.id === id)
  const party = t && [t.fromId, t.toId].includes(me.id)
  if (!t || !(party || me.role === 'official')) return <Navigate to={homeOf(me.role)} replace />
  const official = me.role === 'official'
  const set = async (answer, message) => { if (await act('transfer_answer', { no: t.no, answer })) toast(message) }
  const other = me.id === t.fromId ? { id: t.toId, name: t.to } : { id: t.fromId, name: t.from }
  const rows = [['Breed', t.breed], ['Seller', t.from], ['Buyer', t.to], ['Price', t.price ? peso(t.price) : 'Not given'], ['Started', t.date]]
  if (t.decidedBy) rows.push(['Decided by', t.decidedBy])
  return (
    <Screen nav={official ? 'transfers' : 'home'}>
      {state?.chat ? <TopBar label={other.name} to={`/chats/${state.chat}`} /> : <TopBar label={official ? 'Transfers' : 'Ownership transfer'} to="/transfers" />}
      <Heading eyebrow={t.id} title={t.cow} />
      <div><StatusChip status={t.status} /></div>
      <InfoCard rows={rows} />
      {!official && !state?.chat && <ListRow icon="message" title={`Message ${other.name}`} to={`/chats/u${other.id}`}>{me.id === t.fromId ? 'Buyer' : 'Seller'} of this cow</ListRow>}
      {t.status === 'Waiting for buyer' && me.id === t.toId && <>
        <Notice icon="shield" title="Do you want this cow?">After you accept, a Market Official makes the final decision.</Notice>
        <ButtonRow>
          <Button variant="secondary" onClick={() => set('decline', 'Transfer declined')}>Decline</Button>
          <Button icon="check" onClick={() => set('accept', 'Accepted. Waiting for approval')}>Accept</Button>
        </ButtonRow>
      </>}
      {open(t) && me.id === t.fromId && <>
        <Notice icon="clock" title={t.status}>You are still the owner until the transfer is approved.</Notice>
        <Button variant="secondary" icon="close" className="w-full" onClick={() => set('cancel', 'Transfer cancelled')}>Cancel transfer</Button>
      </>}
      {t.status === 'Waiting for official' && me.id === t.toId && <Notice icon="clock" title="Waiting for a Market Official">You will become the owner once it is approved.</Notice>}
      {official && t.status === 'Waiting for official' && (party
        ? <Notice tone="warning" icon="warning" title="You are part of this transfer">Another Market Official must decide.</Notice>
        : <>
          <Notice icon="doc" title="Check before approving">Compare the Type B paper with the seller, the buyer and the cow.</Notice>
          <ButtonRow>
            <Button variant="secondary" onClick={() => set('reject', 'Transfer rejected')}>Reject</Button>
            <Button icon="check" onClick={() => set('approve', 'Transfer approved')}>Approve</Button>
          </ButtonRow>
        </>)}
      {official && t.status === 'Waiting for buyer' && <Notice icon="clock" title="Waiting for the buyer">You can decide after the buyer accepts.</Notice>}
    </Screen>
  )
}

/** Account > Ownership history */
export function OwnershipHistory() {
  const { me, transfers } = useStore()
  const done = transfers.filter((t) => t.status === 'Completed' && [t.fromId, t.toId].includes(me.id))
  return (
    <Screen nav="account">
      <TopBar label="Account" to="/account" />
      <Heading eyebrow="Ownership records" title="Ownership history">Cows you received or passed to a new owner.</Heading>
      <SectionTitle>Recorded transfers</SectionTitle>
      {done.map((t) => <ListRow key={t.id} icon="transfer" title={t.cow} to={`/transfers/${t.id}`}>{t.toId === me.id ? `From ${t.from}` : `To ${t.to}`} · {t.date}</ListRow>)}
      {!done.length && <Empty icon="clock" title="No transfers yet">Approved transfers will appear here.</Empty>}
    </Screen>
  )
}
