import { useEffect, useState } from 'react'
import { Navigate, useNavigate } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import { Heading, TopBar } from '../components/Heading.jsx'
import { Chip } from '../components/Chip.jsx'
import { Field, SelectField } from '../components/Field.jsx'
import { CertificateTypePicker, IconTile, Notice } from '../components/Cards.jsx'
import { useToast } from '../components/Toast.jsx'
import { usePhotoChoice } from '../components/Extra.jsx'
import { photoFrom } from '../api.js'
import { useStore } from '../store.jsx'

export function ScanCertificate() {
  const { draft, setDraft } = useStore()
  const toast = useToast()
  const navigate = useNavigate()
  const type = draft?.certType || 'Type A'
  const [question, ask] = usePhotoChoice(async (file) => {
    try {
      setDraft({ document: await photoFrom(file, 1800), documentName: 'Certificate photo', certType: type, read: undefined })
      navigate('/scan/reading')
    } catch (e) { toast(e.message) }
  })
  return (
    <Screen actions={<Button icon="camera" onClick={() => ask('Photo of the certificate')}>Add the certificate</Button>}>
      <TopBar label={draft?.photos ? 'New registration' : 'Home'} to={draft?.photos ? '/register/document' : undefined} />
      {question}
      <Heading eyebrow="Document scanner" title="Scan a certificate">Capture a page or upload a file to extract its details.</Heading>
      <CertificateTypePicker value={type} onChange={(certType) => setDraft({ certType })} />
      <div className="flex h-190 shrink-0 flex-col items-center rounded-18 bg-blush pt-36 text-center">
        <IconTile icon="scan" size={62} radius={17} iconSize={33} className="bg-white text-maroon" />
        <p className="mt-11.5 text-[15px] leading-18 font-semibold text-maroon">Place the whole page in frame</p>
        <p className="type-small mt-11 text-muted">Use even light and keep all four corners visible.</p>
      </div>
      <Notice icon="doc" title="Accepted formats">JPG or PNG. Scan one certificate at a time. The page is read by Google Gemini, the same as on the website.</Notice>
    </Screen>
  )
}

const Page = ({ src, children }) => (
  <div className="relative mt-71 flex h-249 shrink-0 items-center justify-center overflow-hidden rounded-17 bg-blush">
    <img src={src} alt="Your certificate" className="max-h-210 max-w-[86%] rounded-5 object-contain shadow-[0_4px_12px_rgb(72_19_38/0.12)]" />{children}
  </div>
)

export function ReadingCertificate() {
  const { online, draft, setDraft, act } = useStore()
  const navigate = useNavigate()
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    if (!online || !draft?.document) return
    let here = true
    act('read_certificate', { photo: draft.document, type: draft.certType }, 170).then((a) => {
      if (!here) return
      const r = a?.result
      if (!r) return setFailed(true)
      const b = draft.certType === 'Type B'
      setDraft({ cert: r.top_right_btg_number || r.original_certificate_no || '', read: { owner: (b ? r.buyer_name : r.owner_name) || '', place: (b ? r.place_of_issuance : r.owner_address) || '', date: (b ? r.transfer_date : r.transaction_date) || '' } })
      navigate('/scan/review', { replace: true })
    })
    return () => { here = false }
  }, []) // eslint-disable-line react-hooks/exhaustive-deps
  if (!draft?.document) return <Navigate to="/scan" replace />
  if (!online || failed) return (
    <Screen actions={<Button icon="arrow" to="/scan/review">Type the details</Button>}>
      <TopBar label="Certificate scanner" to="/scan" />
      <Page src={draft.document} />
      <div className="flex flex-col items-center text-center">
        <Chip icon={failed ? 'warning' : 'sync'} tone="cream">{failed ? 'NOT READ' : 'NO INTERNET'}</Chip>
        <h1 className="mt-10 text-[28px] leading-34 font-bold">Photo saved</h1>
        <p className="type-body mt-9 text-muted">{failed ? 'The certificate reader is not answering. You can type the details yourself.' : 'Reading needs internet. You can type the details yourself.'}</p>
      </div>
    </Screen>
  )
  return (
    <Screen>
      <TopBar label="Certificate scanner" to="/scan" />
      <Page src={draft.document}><span className="scan-line absolute inset-x-0 top-110 mx-auto h-3 w-266 max-w-[90%] rounded-full bg-gold" aria-hidden="true" /></Page>
      <div className="flex flex-col items-center text-center" role="status">
        <Chip icon="sparkle">OCR IN PROGRESS</Chip>
        <h1 className="mt-10 text-[28px] leading-34 font-bold">Reading certificate</h1>
        <p className="type-body mt-9 text-muted">Extracting the certificate number, owner name, and address. This can take a minute.</p>
      </div>
    </Screen>
  )
}

export function ReviewCertificate() {
  const { draft, setDraft, me } = useStore()
  if (!draft?.document) return <Navigate to="/scan" replace />
  const read = draft.read ?? { owner: '', place: '', date: '' }
  const set = (key) => ({ value: read[key], trailing: 'pencil', onChange: (e) => setDraft({ read: { ...read, [key]: e.target.value } }) })
  const different = me.role === 'farmer' && read.owner && read.owner.trim().toLowerCase() !== me.name.toLowerCase()
  const next = draft.photos && Object.keys(draft.photos).length === 4 ? '/register/details' : '/register/photos'
  return (
    <Screen actions={<><Button variant="secondary" to="/scan">Retake</Button><Button icon="check" to={next}>Confirm details</Button></>}>
      <TopBar label="Certificate scanner" to="/scan" />
      <Heading eyebrow="OCR results" title="Review certificate">Check the extracted fields against the document. <br />Tap any field to correct it.</Heading>
      <div className="flex h-121 shrink-0 items-center justify-center rounded-17 bg-blush"><img src={draft.document} alt="Your certificate" className="max-h-100 max-w-[86%] rounded-5 object-contain" /></div>
      <div className="grid grid-cols-2 gap-8">
        <SelectField label="Certificate type" options={['Type A', 'Type B']} value={draft.certType || 'Type A'} onChange={(e) => setDraft({ certType: e.target.value })} />
        <Field label="Certificate number" trailing="pencil" value={draft.cert ?? ''} onChange={(e) => setDraft({ cert: e.target.value })} />
      </div>
      <Field label="Name on the certificate" icon="user" {...set('owner')} />
      <Field label="Address or office" icon="pin" {...set('place')} />
      <Field label="Date on the certificate" icon="clock" {...set('date')} />
      {different
        ? <Notice tone="warning" icon="warning" title="The name is different">Your account name is {me.name}. The person who checks the cow will compare the names.</Notice>
        : <Notice tone="warning" icon="warning" title="Double-check every field">Compare each one with the paper before you continue.</Notice>}
    </Screen>
  )
}
