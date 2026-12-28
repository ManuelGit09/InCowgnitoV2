import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import Icon from '../components/Icon.jsx'
import { Eyebrow, Heading, IconButton, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Chip } from '../components/Chip.jsx'
import { Field } from '../components/Field.jsx'
import { InfoCard, ListRow, Notice } from '../components/Cards.jsx'
import { Empty, StatusChip } from '../components/Extra.jsx'
import { useToast } from '../components/Toast.jsx'
import { CowPhoto, useFile } from '../components/Photo.jsx'
import { photoFrom } from '../api.js'
import { cowInQr, useQrCamera } from '../qr.js'
import { timeNow, today, useStore } from '../store.jsx'

export function VerifyOwnership() {
  const toast = useToast()
  const navigate = useNavigate()
  const video = useRef(null)
  const found = useCallback((id) => navigate(`/verify/result/${id}`), [navigate])
  const { live, flash } = useQrCamera(video, found, toast)
  const [input, choose] = useFile(async (file) => {
    try {
      const id = await cowInQr(await photoFrom(file, 1600))
      if (id) found(id)
      else toast('No InCOWgnito QR code found in this photo')
    } catch (e) { toast(e.message) }
  })
  return (
    <Screen theme="dark" nav="verify" gap={15}>
      <TopBar dark />
      <Heading dark gap={7} eyebrow="Digital ownership registry" title="Verify ownership">Scan the QR code on the certificate to check the current record.</Heading>
      {input}
      <div className="bg-scanner relative flex h-376 shrink-0 items-center justify-center overflow-hidden rounded-24 shadow-[inset_0_0_0_1px_var(--color-maroon-soft)]">
        <video ref={video} autoPlay playsInline muted className={`absolute inset-0 size-full object-cover ${live ? '' : 'invisible'}`} />
        <div className="relative size-249">
          <Icon name="cornersQr" className="absolute inset-0 text-gold" />
          {!live && <>
          <Icon name="qrCard" className="absolute top-19.5 left-[25.6px] text-blush" />
          <p className="type-eyebrow absolute top-58 left-[131.5px] -translate-x-1/2 rotate-[6.5deg] whitespace-nowrap text-maroon">Type A certificate</p>
          <Icon name="qrArt" className="absolute top-84 left-[85.3px] text-ink" />
          <p className="absolute top-173 left-116.5 -translate-x-1/2 rotate-[6.5deg] text-[12px] leading-15 font-bold whitespace-nowrap text-maroon">COW-2026-0000</p>
          </>}
          <span className="absolute top-134.5 left-8.5 h-2 w-232 bg-gold" aria-hidden="true" />
        </div>
      </div>
      <div className="flex items-center justify-between">
        <IconButton icon="bolt" label="Flash" tone="dark" onClick={flash} />
        <Button variant="gold" icon="scan" onClick={() => (live ? toast('Point the camera at the QR code') : choose(true))} className="w-165">Scan QR code</Button>
        <IconButton icon="image" label="Choose a QR image" tone="dark" onClick={() => choose(false)} />
      </div>
      <div className="flex flex-col gap-6 text-center text-blush">
        <p className="type-small font-medium">Line up the QR code inside the corners.</p>
        <p className="text-[11px] leading-13">The scan checks the registry, not the printed name alone.</p>
      </div>
      <Link to="/verify/reference" className="touch type-small mx-auto flex h-44 items-center px-14 font-semibold text-gold underline underline-offset-3">Enter a reference number instead</Link>
    </Screen>
  )
}

export function EnterReference() {
  const navigate = useNavigate()
  const toast = useToast()
  const [id, setId] = useState('')
  const check = () => {
    const ref = id.trim().toUpperCase()
    if (!/^COW-\d{4}-\d{4}$/.test(ref)) return toast('Use the format COW-2026-0000')
    navigate(`/verify/result/${ref}`)
  }
  return (
    <Screen actions={<Button icon="arrow" onClick={check}>Check reference</Button>}>
      <TopBar label="Ownership verification" to="/verify" />
      <Heading eyebrow="Digital ownership registry" title="Enter a reference">Type the reference number printed on the receipt or certificate.</Heading>
      <Field label="Reference number" icon="qr" placeholder="COW-2026-0000" autoCapitalize="characters" value={id} onChange={(e) => setId(e.target.value)} />
      <Notice icon="shield" title="What you will see">Your own cow opens its certificate. Other owners’ names are partly hidden, for example JU*N D.</Notice>
    </Screen>
  )
}

export function VerificationResult() {
  const { id } = useParams()
  const { act } = useStore()
  const [cow, setCow] = useState(undefined) // undefined: still asking, null: not found
  const [failed, setFailed] = useState(false)
  const [pin, setPin] = useState('')
  const [open, setOpen] = useState(null)
  useEffect(() => {
    let here = true
    setCow(undefined)
    act('verify', { id }).then((a) => { if (here) { if (a) setCow(a.cow); else setFailed(true) } })
    return () => { here = false }
  }, [id, act])
  const own = cow?.own
  const full = cow?.full

  if (cow === undefined) return (
    <Screen nav="verify">
      <TopBar label="Ownership verification" to="/verify" />
      <Heading eyebrow="Registry check" title={failed ? 'Could not check' : 'Checking…'}>{failed ? 'The registry did not answer. Go back and try again.' : id}</Heading>
    </Screen>
  )
  if (!cow) return (
    <Screen nav="verify">
      <TopBar label="Ownership verification" to="/verify" />
      <Heading eyebrow="No match" title="Not found">{id} is not in the registry.</Heading>
      <Empty icon="warning" title="Check the number again">If the receipt is new, the phone that made it may not have synced yet.</Empty>
      <Button variant="secondary" icon="scan" to="/verify" className="w-full">Scan another QR</Button>
    </Screen>
  )
  // The owner's own QR code opens the certificate.
  if (own && cow.registered) return <Navigate to={`/cows/${cow.id}/certificate`} replace />
  // A pending cow shows its status only, never the owner or the certificate.
  if (!cow.registered) return (
    <Screen nav="verify">
      <TopBar label="Ownership verification" to="/verify" />
      <Heading eyebrow="Registration status" title="Not registered yet">This cow is not verified. Do not use the receipt as proof of ownership.</Heading>
      <InfoCard rows={[['Reference', cow.id], ['Status', cow.status]]} />
      <div><StatusChip status={cow.status} /></div>
      {full && <ListRow icon="doc" title="Open the registration" to={`/cows/${cow.id}`}>{cow.owner}</ListRow>}
      <Button variant="secondary" icon="scan" to="/verify" className="w-full">Scan another QR</Button>
    </Screen>
  )
  const checkPin = async () => {
    const a = await act('pin_open', { id: cow.id, pin })
    if (a) setOpen(a.details)
    else setPin('')
  }
  const rows = [['Registered owner', cow.owner], ['Ownership status', cow.status === 'Active' ? 'Active ownership' : 'Inactive']]
  if (full) rows.push(['Certificate', cow.cert || 'Not given'])
  if (open && !full) rows.push(['Purpose', open.purpose], ['Registration date', open.date])
  rows.push(['Verified on', `${today()}, ${timeNow()}`])
  return (
    <Screen nav="verify">
      <TopBar label="Ownership verification" to="/verify" />
      <Heading eyebrow="Registry match" title="Ownership verified">The certificate matches the current registry record.</Heading>
      <section className="bg-hero relative flex h-156 shrink-0 flex-col items-start rounded-20 px-16 pt-17.5 text-white">
        <Chip tone="cream" icon="shield">CERTIFICATE VALID</Chip>
        <Eyebrow className="mt-10.5 text-blush">Registration ID</Eyebrow>
        <p className="mt-10 text-[29px] leading-35 font-bold">{cow.id}</p>
        <p className="type-body mt-10 text-blush">{cow.breed} · {cow.gender}</p>
        <Icon name="shield" size={30.5} className="absolute top-17 right-21" />
      </section>
      <SectionTitle>Current ownership</SectionTitle>
      <InfoCard rowHeight={35} rows={rows} />
      {full && <Button icon="download" className="w-full" to={`/cows/${cow.id}/certificate`}>Print for the owner</Button>}
      <CowPhoto cow={cow} alt={`Registered photo of ${cow.id}`} className="h-150 w-full shrink-0 rounded-16" />
      {!full && !open && <Notice icon="lock" title="The name is partly hidden">Only the owner and Market Officials can see the full name or open the certificate.</Notice>}
      {!full && !open && (
        <div className="flex items-end gap-8">
          <Field label="Owner’s PIN (optional)" icon="lock" className="flex-1" inputMode="numeric" maxLength={6} placeholder="6 digits" value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))} />
          <Button variant="soft" className="h-48! px-18" onClick={checkPin}>Open</Button>
        </div>
      )}
      <Button variant="secondary" icon="scan" to="/verify" className="w-full">Scan another QR</Button>
    </Screen>
  )
}
