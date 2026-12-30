import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import { Eyebrow, Heading, IconButton, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Chip } from '../components/Chip.jsx'
import { Field } from '../components/Field.jsx'
import AddressFields from '../components/AddressFields.jsx'
import { ListRow, Notice } from '../components/Cards.jsx'
import { useToast } from '../components/Toast.jsx'
import { Avatar } from '../components/Photo.jsx'
import { photoFrom } from '../api.js'
import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Sheet, usePhotoChoice } from '../components/Extra.jsx'
import { phone } from '../phone.js'
import { useStore } from '../store.jsx'

const ProfileFact = ({ label, value }) => (
  <div className="flex flex-col gap-4">
    <Eyebrow className="whitespace-nowrap text-blush">{label}</Eyebrow>
    <p className="text-[17px] leading-21 font-bold">{value}</p>
  </div>
)

/** The rows of the Account page, grouped by what they are for: [group, rows][] */
function settingsFor({ me, unread, unreadChats, apk, website }) {
  const farmer = me.role === 'farmer'
  const update = phone && apk > phone.version
  return [
    ['Account privacy', [
      { icon: 'pencil', title: 'Edit profile', to: '/account/edit', text: 'Your name, photo, email and address' },
      { icon: 'lock', title: 'Change password', to: '/account/password', text: 'Keep your account safe' },
    ]],
    ['Messages and notifications', [
      { icon: 'message', title: 'Notifications', to: '/notices', text: unread ? `${unread} not read yet` : farmer ? 'Decisions about your cows' : 'News about cows and transfers' },
      ...(farmer
        ? [{ icon: 'users', title: 'Messages', to: '/chats', text: unreadChats ? `${unreadChats} new` : 'Marketplace chats and transfers' }]
        : [{ icon: 'mail', title: 'Messages to owners', to: '/messages', text: 'Emails, texts and calls about decisions' },
          { icon: 'warning', title: 'Reports and messages', to: '/reports', text: 'Reports from users and questions' }]),
    ]],
    ...(farmer ? [] : [['Owners and accounts', [
      { icon: 'user', title: 'Owners', to: '/owners', text: 'Farmers, their cows, receipts and PINs' },
      { icon: 'users', title: 'Users', to: '/users', text: 'Add officials, suspend accounts' },
    ]]]),
    [farmer ? 'Cows and ownership' : 'Check a cow', [
      ...(farmer ? [{ icon: 'doc', title: 'Add a cow with a receipt', to: '/claim', text: 'Link a cow that an official registered for you' }] : []),
      { icon: 'search', title: 'Whose Cow?', to: '/whose-cow', text: 'Find a registered cow and its owner' },
      ...(farmer ? [] : [{ icon: 'scan', title: 'Verify a certificate', to: '/verify', text: 'Scan a QR code or enter a reference' }]),
    ]],
    ['History', [
      { icon: 'clipboard', title: 'Action history', to: '/history', text: farmer ? 'Decisions on your cows, and who decided' : 'Approved or rejected, and who decided' },
      ...(farmer ? [{ icon: 'clock', title: 'Ownership history', to: '/account/history', text: 'View recorded transfers' }] : []),
    ]],
    ['App', [
      ...(phone ? [{ icon: 'download', title: update ? 'Update the app' : 'App updates', to: '/update', text: update ? 'A new version is ready' : 'Automatic update on or off' }] : []),
      ...(!phone && apk > 0 ? [{ icon: 'download', title: 'Download the app', onClick: () => window.open(`${website}get-app.php`, '_self'), text: 'Install it on an Android phone' }] : []),
    ]],
  ].filter(([, rows]) => rows.length)
}

export function Account() {
  const store = useStore()
  const { me: user, myCows, waiting, logout } = store
  const navigate = useNavigate()
  const [asking, setAsking] = useState(false)
  const farmer = user.role === 'farmer'
  const leave = async () => { await logout(); navigate('/login', { replace: true }) }
  return (
    <Screen nav={farmer ? 'account' : 'profile'} gap={12}>
      <TopBar />
      <Heading eyebrow="Profile & preferences" title="Account">Manage your details and registry activity.</Heading>
      <section className="bg-hero flex h-179 shrink-0 flex-col items-start rounded-20 px-14 pt-14 text-white">
        <div className="flex items-center gap-10">
          <Avatar user={user} size={60} />
          <div className="flex min-w-0 flex-col gap-3">
            <p className="text-[21px] leading-25 font-bold">{user.name}</p>
            <p className="type-small text-blush">{user.email}</p>
          </div>
        </div>
        <Chip tone="white" icon={farmer ? 'user' : 'shield'} className="mt-9">{user.type}</Chip>
        <div className="mt-9 grid w-full grid-cols-2 gap-9 max-[340px]:grid-cols-[1fr_auto] border-t border-maroon-soft pt-9">
          <ProfileFact label="Member since" value={user.since} />
          {farmer ? <ProfileFact label="Total registrations" value={myCows.length} /> : <ProfileFact label="Office" value={user.place || 'Not set'} />}
        </div>
      </section>
      {settingsFor(store).map(([title, rows]) => (
        <section key={title} className="flex shrink-0 flex-col gap-9 pt-6">
          <SectionTitle>{title}</SectionTitle>
          {rows.map(({ text, ...row }) => <ListRow key={row.title} {...row}>{text}</ListRow>)}
        </section>
      ))}
      <Button variant="secondary" icon="logout" onClick={() => (waiting ? setAsking(true) : leave())} className="w-full">Log out</Button>
      {asking && (
        <Sheet title="Log out now?" onClose={() => setAsking(false)}>
          <Notice tone="warning" icon="warning" title={`${waiting} waiting to sync`}>Registrations that are not synced exist only on this phone. Logging out deletes them.</Notice>
          <Button className="w-full" onClick={() => setAsking(false)}>Stay logged in</Button>
          <Button variant="secondary" className="w-full" onClick={leave}>Delete them and log out</Button>
        </Sheet>
      )}
    </Screen>
  )
}

export function EditProfile() {
  const toast = useToast()
  const navigate = useNavigate()
  const { me: user, act } = useStore()
  const [form, setForm] = useState({ name: user.name, email: user.email, phone: user.phone ?? '', placeCode: user.placeCode ?? '', street: user.street ?? '' })
  const [photo, setPhoto] = useState(null)
  const [busy, setBusy] = useState(false)
  const set = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }) })
  const [question, ask] = usePhotoChoice(async (file) => {
    try { setPhoto(await photoFrom(file, 480)) } catch (e) { toast(e.message) }
  })
  const save = async () => {
    if (!form.placeCode) return toast('Choose your barangay')
    setBusy(true)
    const done = await act('profile', { name: form.name, email: form.email, phone: form.phone, place_code: form.placeCode, street: form.street, ...(photo && { photo }) })
    setBusy(false)
    if (done) { toast('Profile saved'); navigate('/account', { replace: true }) }
  }
  return (
    <Screen actions={<Button icon="check" disabled={busy} onClick={save}>Save profile</Button>}>
      <TopBar label="Account" to="/account" />
      <Heading eyebrow="Profile settings" title="Edit profile">Keep your contact details up to date.</Heading>
      {question}
      <div className="flex h-87 shrink-0 items-center rounded-15 bg-white px-11 outline-card">
        <Avatar user={photo ? { ...user, photo } : user} size={65} />
        <div className="ml-12 flex flex-1 flex-col gap-4">
          <p className="type-strong font-bold">Profile photo</p>
          <p className="type-small text-muted">{photo ? 'Tap Save profile to keep it' : 'Choose a new image'}</p>
        </div>
        <IconButton icon="upload" label="Upload a new photo" onClick={() => ask('Profile photo')} />
      </div>
      <Field label="Full name" icon="user" trailing="pencil" {...set('name')} />
      <Field label="Email" icon="mail" type="email" trailing="pencil" {...set('email')} />
      <Field label="Mobile number" inputMode="tel" placeholder="09XX XXX XXXX" trailing="pencil" {...set('phone')} />
      <AddressFields value={form} onChange={({ placeCode, street }) => setForm({ ...form, placeCode, street })} />
      {user.place && !user.placeCode && <Notice icon="pin" title="Your address before">{user.place}</Notice>}
      <Field label="Account type" icon="cow" value={user.type} readOnly trailing="lock" />
      <Notice icon="shield" title="Role changes">Contact your local registry office if your account type needs to change.</Notice>
    </Screen>
  )
}

export function ChangePassword() {
  const toast = useToast()
  const navigate = useNavigate()
  const { act } = useStore()
  const [form, setForm] = useState({ old: '', new: '', again: '' })
  const set = (key) => ({ type: 'password', value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }) })
  const save = async () => {
    if (form.new !== form.again) return toast('The new passwords are not the same')
    if (await act('password', { old: form.old, new: form.new })) { toast('Password changed'); navigate('/account', { replace: true }) }
  }
  return (
    <Screen actions={<Button icon="check" onClick={save}>Update password</Button>}>
      <TopBar label="Account" to="/account" />
      <Heading eyebrow="Security" title="Change password">Use a unique password to protect access to your cattle records.</Heading>
      <Field label="Current password" icon="lock" placeholder="Enter your current password" autoComplete="current-password" {...set('old')} />
      <Field label="New password" icon="lock" placeholder="Enter a new password" autoComplete="new-password" {...set('new')} />
      <Field label="Confirm new password" icon="lock" placeholder="Re-enter your new password" autoComplete="new-password" {...set('again')} />
      <Notice icon="lock" title="At least 8 characters">Use a capital letter, a small letter, a number and a symbol.</Notice>
    </Screen>
  )
}
