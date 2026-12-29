import { useState } from 'react'
import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import Icon from '../components/Icon.jsx'
import { Heading, TopBar } from '../components/Heading.jsx'
import { LogoRow } from '../components/Logo.jsx'
import { Field } from '../components/Field.jsx'
import AddressFields from '../components/AddressFields.jsx'
import { IconTile, Notice } from '../components/Cards.jsx'
import { useToast } from '../components/Toast.jsx'
import { useLocation, useNavigate } from 'react-router-dom'
import { useStore } from '../store.jsx'

const accountTypes = [['Farmer / Livestock Owner', 'cow'], ['Market Official', 'shield']]

export function SignUp() {
  const [type, setType] = useState(accountTypes[0][0])
  const [name, setName] = useState('')
  const toast = useToast()
  const navigate = useNavigate()
  const [form, setForm] = useState({ email: '', password: '', again: '' })
  const [address, setAddress] = useState({ placeCode: '', street: '' })
  const [busy, setBusy] = useState(false)
  const set = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }) })
  const { act } = useStore()
  const official = type === 'Market Official'
  const create = async () => {
    if (!name.trim() || !form.email.trim() || !form.password) return toast('Fill in all the details')
    if (!address.placeCode) return toast('Choose your barangay')
    if (form.password !== form.again) return toast('The passwords are not the same')
    setBusy(true)
    const done = await act('signup', { name, type, email: form.email, password: form.password, place_code: address.placeCode, street: address.street })
    setBusy(false)
    if (done) navigate('/signup/done', { state: { official } })
  }
  return (
    <Screen actions={<Button icon="arrow" disabled={busy} onClick={create}>Create account</Button>}>
      <TopBar label="Log in" to="/login" />
      <LogoRow size={43} radius={12} gap={9} art={0.656} />
      <Heading eyebrow="Get started" title="Create an account">Register cattle, manage certificates, and verify ownership.</Heading>
      <div className="flex flex-col gap-6">
        <p id="account-type" className="type-label leading-15">Account type</p>
        <div role="radiogroup" aria-labelledby="account-type" className="grid grid-cols-2 gap-7">
          {accountTypes.map(([name, icon]) => {
            const on = type === name
            return (
              <button key={name} type="button" role="radio" aria-checked={on} onClick={() => setType(name)}
                className={`flex h-72 flex-col items-start rounded-13 pt-10 pr-8 pl-11 text-left text-maroon ${on ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
                <span className="flex h-18 w-17 items-center justify-center"><Icon name={icon} /></span>
                <span className="type-small mt-4 max-w-130 font-semibold">{name}</span>
              </button>
            )
          })}
        </div>
      </div>
      <Field label="Full name" icon="user" placeholder="e.g. Maria Reyes" autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} />
      <Field label="Email" icon="mail" type="email" placeholder="name@example.com" autoComplete="email" {...set('email')} />
      <AddressFields value={address} onChange={setAddress} />
      <p className="type-small text-muted">Used for the map of cattle. Only you and Market Officials can see it.</p>
      <Field label="Password" icon="lock" type="password" placeholder="At least 8 characters" autoComplete="new-password" {...set('password')} />
      <Field label="Confirm password" icon="lock" type="password" placeholder="Re-enter your password" autoComplete="new-password" {...set('again')} />
      {official
        ? <Notice icon="shield" title="Needs approval">A Market Official must approve this account before you can log in.</Notice>
        : <Notice icon="shield" title="Keep your account secure">Use a capital letter, a small letter, a number and a symbol.</Notice>}
    </Screen>
  )
}

export function ResetPassword() {
  const toast = useToast()
  const { act } = useStore()
  const [email, setEmail] = useState('')
  const [sent, setSent] = useState(false)
  const send = async () => {
    if (!email.trim()) return toast('Enter your email')
    if (await act('reset_request', { email })) setSent(true)
  }
  return (
    <Screen actions={sent ? <Button icon="arrow" to="/login">Back to log in</Button> : <Button icon="arrow" onClick={send}>Send request</Button>}>
      <TopBar label="Log in" to="/login" />
      <div className="mt-36"><IconTile icon="mail" /></div>
      <Heading eyebrow="Account recovery" title="Reset password">Enter the email address linked to your account to ask for a new password.</Heading>
      <Field label="Email" icon="mail" type="email" placeholder="name@example.com" autoComplete="email" value={email} readOnly={sent} onChange={(e) => setEmail(e.target.value)} />
      <Notice icon={sent ? 'check' : 'mail'} title={sent ? 'Request sent' : 'How it works'}>{sent ? 'If the email is registered, a Market Official can now give you a new password. Bring your ID to the municipal office.' : 'A Market Official checks your ID and gives you a temporary password.'}</Notice>
    </Screen>
  )
}

export function SignUpDone() {
  const official = useLocation().state?.official
  return (
    <Screen actions={<Button icon="arrow" to="/login">Go to log in</Button>}>
      <TopBar label="Log in" to="/login" />
      <div className="mt-68"><IconTile icon={official ? 'clock' : 'check'} size={84} radius={25} iconSize={45} /></div>
      {official
        ? <Heading eyebrow="Waiting for approval" title="Request sent">A Market Official will check your request. You can log in after it is approved.</Heading>
        : <Heading eyebrow="Welcome" title="Account created">You can now log in and register your cattle.</Heading>}
      {!official && <Notice icon="doc" title="Do you have a receipt?">After logging in, open Account and choose “Add a cow with a receipt”.</Notice>}
    </Screen>
  )
}
