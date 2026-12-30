import { useState } from 'react'
import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import { Heading, TopBar } from '../components/Heading.jsx'
import { LogoRow } from '../components/Logo.jsx'
import { Field } from '../components/Field.jsx'
import AddressFields from '../components/AddressFields.jsx'
import { IconTile, ListRow, Notice } from '../components/Cards.jsx'
import { useToast } from '../components/Toast.jsx'
import { Navigate, useLocation, useNavigate } from 'react-router-dom'
import { homeOf, useStore } from '../store.jsx'

/** For farmers only. A Market Official is added by another one, in Users. */
export function SignUp() {
  const [name, setName] = useState('')
  const toast = useToast()
  const navigate = useNavigate()
  const [form, setForm] = useState({ email: '', password: '', again: '' })
  const [address, setAddress] = useState({ placeCode: '', street: '' })
  const [busy, setBusy] = useState(false)
  const set = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }) })
  const { act } = useStore()
  const create = async () => {
    if (!name.trim() || !form.email.trim() || !form.password) return toast('Fill in all the details')
    if (!address.placeCode) return toast('Choose your barangay')
    if (form.password !== form.again) return toast('The passwords are not the same')
    setBusy(true)
    const done = await act('signup', { name, email: form.email, password: form.password, place_code: address.placeCode, street: address.street })
    setBusy(false)
    if (done) navigate('/signup/done')
  }
  return (
    <Screen actions={<Button icon="arrow" disabled={busy} onClick={create}>Create account</Button>}>
      <TopBar label="Log in" to="/login" />
      <LogoRow size={43} radius={12} gap={9} art={0.656} />
      <Heading eyebrow="Get started" title="Create an account">For farmers and livestock owners. Register cattle, manage certificates, and verify ownership.</Heading>
      <Field label="Full name" icon="user" placeholder="e.g. Maria Reyes" autoComplete="name" value={name} onChange={(e) => setName(e.target.value)} />
      <Field label="Email" icon="mail" type="email" placeholder="name@example.com" autoComplete="email" {...set('email')} />
      <AddressFields value={address} onChange={setAddress} />
      <p className="type-small text-muted">Used for the map of cattle. Only you and Market Officials can see it.</p>
      <Field label="Password" icon="lock" type="password" placeholder="At least 8 characters" autoComplete="new-password" {...set('password')} />
      <Field label="Confirm password" icon="lock" type="password" placeholder="Re-enter your password" autoComplete="new-password" {...set('again')} />
      <Notice icon="shield" title="Keep your account secure">Use a capital letter, a small letter, a number and a symbol.</Notice>
      <Notice icon="users" title="Are you a Market Official?">Officials cannot sign up here. Ask a Market Official at the municipal office to add your account.</Notice>
    </Screen>
  )
}

export function ResetPassword() {
  const toast = useToast()
  const { act } = useStore()
  const [email, setEmail] = useState('')
  const [sent, setSent] = useState('') // 'email' or 'official'
  const [busy, setBusy] = useState(false)
  const send = async (way) => {
    if (!email.trim()) return toast('Enter your email')
    setBusy(true)
    if (await act('reset_request', { email, way }, 60)) setSent(way)
    setBusy(false)
  }
  return (
    <Screen actions={sent ? <Button icon="arrow" to="/login">Back to log in</Button> : <Button icon="mail" disabled={busy} onClick={() => send('email')}>{busy ? 'Sending…' : 'Send the link to my email'}</Button>}>
      <TopBar label="Log in" to="/login" />
      <div className="mt-36"><IconTile icon={sent ? 'check' : 'mail'} /></div>
      <Heading eyebrow="Account recovery" title={sent === 'email' ? 'Email sent' : sent ? 'Request sent' : 'Forgot your password?'}>{sent ? `For ${email.trim()}` : 'Enter the email of your account. We send a link to it, so you can choose a new password.'}</Heading>
      {!sent && <Field label="Email" icon="mail" type="email" placeholder="name@example.com" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} />}
      {sent === 'email' && <Notice icon="mail" title="Check your email">We sent a link to this email. It can take a few minutes. Look in Spam too. The link works once, for one hour.</Notice>}
      {sent === 'official' && <Notice icon="shield" title="Go to the municipal office">The Market Officials were told. Bring your ID to get a one-time password. With it you choose a new password.</Notice>}
      {sent !== 'official' && <ListRow icon="shield" title="Ask a Market Official instead" onClick={() => !busy && send('official')}>Bring your ID to the municipal office</ListRow>}
    </Screen>
  )
}

/** After a log-in with a one-time password from a Market Official. Nothing else opens before a new password is saved. */
export function ChoosePassword() {
  const toast = useToast()
  const navigate = useNavigate()
  const { key, email } = useLocation().state ?? {}
  const { choosePassword } = useStore()
  const [form, setForm] = useState({ password: '', again: '' })
  const [busy, setBusy] = useState(false)
  const set = (name) => ({ type: 'password', value: form[name], onChange: (e) => setForm({ ...form, [name]: e.target.value }) })
  if (!key) return <Navigate to="/login" replace />
  const save = async () => {
    if (form.password !== form.again) return toast('The passwords are not the same')
    setBusy(true)
    try {
      const user = await choosePassword(key, form.password, form.again)
      toast('Your new password is saved')
      navigate(homeOf(user.role), { replace: true })
    } catch (error) { toast(error.message); setBusy(false) }
  }
  return (
    <Screen actions={<Button icon="check" disabled={busy || !form.password || !form.again} onClick={save}>{busy ? 'Saving…' : 'Save and log in'}</Button>}>
      <TopBar label="Log in" to="/login" />
      <div className="mt-36"><IconTile icon="lock" /></div>
      <Heading eyebrow="One-time password" title="Choose your own password">{`For ${email}. You need it to continue.`}</Heading>
      <Field label="New password" icon="lock" placeholder="At least 8 characters" autoComplete="new-password" {...set('password')} />
      <Field label="Confirm new password" icon="lock" placeholder="Re-enter your new password" autoComplete="new-password" {...set('again')} />
      <Notice icon="shield" title="Use a new password">A capital letter, a small letter, a number and a symbol. The one-time password stops working when you save.</Notice>
    </Screen>
  )
}

export function SignUpDone() {
  return (
    <Screen actions={<Button icon="arrow" to="/login">Go to log in</Button>}>
      <TopBar label="Log in" to="/login" />
      <div className="mt-68"><IconTile icon="check" size={84} radius={25} iconSize={45} /></div>
      <Heading eyebrow="Welcome" title="Account created">You can now log in and register your cattle.</Heading>
      <Notice icon="doc" title="Do you have a receipt?">After logging in, open Account and choose “Add a cow with a receipt”.</Notice>
    </Screen>
  )
}
