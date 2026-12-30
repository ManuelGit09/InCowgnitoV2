import { useEffect, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import { Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import Icon from '../components/Icon.jsx'
import { Eyebrow, Heading, IconButton, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Chip } from '../components/Chip.jsx'
import { Field, SelectField } from '../components/Field.jsx'
import { CertificateTypePicker, IconTile, InfoCard, ListRow, Notice, Stepper } from '../components/Cards.jsx'
import { QrCode, StatusChip, usePhotoChoice } from '../components/Extra.jsx'
import { useToast } from '../components/Toast.jsx'
import { CowPhoto, useFile } from '../components/Photo.jsx'
import { photoFrom, readFile, shrink } from '../api.js'
import { useDistance } from '../distance.js'
import { checkCowPhoto } from '../photoCheck.js'
import { otherCow, otherCowText } from '../coat.js'
import { printPage } from '../phone.js'
import { isRegistered, homeOf, isChecking, resultOf, useStore, VIEWS } from '../store.jsx'

const NAMES = { front: 'Front', back: 'Back', left: 'Left', right: 'Right' }
/** Photos of this registration. A correction starts with the photos the server already has. */
const useShots = () => {
  const { draft, findCow } = useStore()
  return { ...(draft?.fix ? findCow(draft.fix)?.photos : {}), ...draft?.photos }
}
const TITLES = { front: 'Front of the cow', back: 'Back of the cow', left: 'Left side of the cow', right: 'Right side of the cow' }
/** Asks for the camera or a file, then shows the photo for checking */
function useCowPhoto() {
  const { setDraft } = useStore()
  const navigate = useNavigate()
  const toast = useToast()
  const [question, ask] = usePhotoChoice(async (file, view) => {
    try { setDraft({ shot: { view, photo: await photoFrom(file) } }); navigate('/register/review') } catch (e) { toast(e.message) }
  }, { onCamera: (view) => navigate(`/register/camera?view=${view}`) })
  return [question, (view) => ask(TITLES[view], view)]
}
/** Position inside a w by h photo, in percent, so the overlay follows the photo size */
const place = (w, h, left, top, width, height) => ({ left: `${(left / w) * 100}%`, top: `${(top / h) * 100}%`, width: `${(width / w) * 100}%`, height: `${(height / h) * 100}%` })

export function Photos() {
  const { me, draft, setDraft } = useStore()
  const shots = useShots()
  const navigate = useNavigate()
  const toast = useToast()
  const missing = VIEWS.filter((v) => !shots[v])
  const [question, ask] = useCowPhoto()
  const next = () => (missing.length ? toast(`Still needed: ${missing.map((v) => NAMES[v].toLowerCase()).join(', ')}`) : navigate('/register/document'))
  return (
    <Screen actions={<><Button variant="secondary" onClick={() => ask(missing[0] ?? 'front')}>Add photo</Button><Button icon="arrow" onClick={next}>Continue</Button></>}>
      {draft?.fix ? <TopBar label={draft.fix} to={`/cows/${draft.fix}`} /> : <TopBar label="New registration" to={me.role === 'farmer' ? '/home' : '/register/owner'} />}
      {question}
      <Stepper step={1} />
      <Heading eyebrow="Step 01 / 03" title="Capture cattle photos">Take one clear photo from each angle. Keep the whole animal in frame.</Heading>
      <SectionTitle small aside={<Chip icon={missing.length ? 'camera' : 'check'}>{4 - missing.length} {missing.length === 3 ? 'view' : 'views'} captured</Chip>}>Required views</SectionTitle>
      <div className="web-photos grid grid-cols-2 gap-9">
        {VIEWS.map((v) => (
          <button key={v} type="button" onClick={() => ask(v)} aria-label={`${NAMES[v]} view. ${shots[v] ? 'Change photo' : 'Add photo'}`} className="rounded-13 text-left bg-white px-7 pt-7 pb-8 outline-card">
            {shots[v]
              ? <CowPhoto cow={{ photos: shots }} view={v} className="aspect-[154.5/101] w-full rounded-9" />
              : <span className="flex aspect-[154.5/101] w-full items-center justify-center rounded-9 bg-blush text-maroon"><Icon name="camera" /></span>}
            <span className="mt-4 flex h-16 items-center justify-between text-[13px] leading-16 font-semibold">{NAMES[v]}{shots[v] && <Icon name="check" size={16} className="text-maroon" />}</span>
          </button>
        ))}
      </div>
      {missing.length < 4 && <Button variant="secondary" className="w-full" onClick={() => setDraft({ photos: Object.fromEntries(VIEWS.map((v) => [v, null])), coats: {} })}>Remove all photos</Button>}
      <Notice icon="cow" title="One cow only">All four photos must be of the cow you are registering.</Notice>
      <Notice tone="warning" icon="warning" title="Check focus before continuing">If the head, hooves, or flank are blurry, tap a photo to retake it.</Notice>
    </Screen>
  )
}

/** Live camera where the browser allows it (HTTPS or this PC). Elsewhere the shutter opens the phone's own camera app. */
function useLiveCamera(video) {
  const [live, setLive] = useState(false)
  useEffect(() => {
    let stream
    let here = true
    navigator.mediaDevices?.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1920 } } }).then((s) => {
      if (!here) return s.getTracks().forEach((t) => t.stop())
      stream = s
      video.current.srcObject = s
      setLive(true)
    }, () => {})
    return () => { here = false; stream?.getTracks().forEach((t) => t.stop()) }
  }, [video])
  return live
}

export function CowCamera() {
  const navigate = useNavigate()
  const toast = useToast()
  const { setDraft } = useStore()
  const [params] = useSearchParams()
  const view = VIEWS.includes(params.get('view')) ? params.get('view') : 'front'
  const video = useRef(null)
  const live = useLiveCamera(video)
  const distance = useDistance(video, live)
  const use = (photo) => { setDraft({ shot: { view, photo } }); navigate('/register/review') }
  const [input, choose] = useFile(async (file) => { try { use(await photoFrom(file)) } catch (e) { toast(e.message) } })
  const take = () => (live && video.current.videoWidth ? use(shrink(video.current, video.current.videoWidth, video.current.videoHeight)) : choose(true))
  const controls = (
    <div className="mb-1 flex w-full items-center justify-center gap-25 pt-8">
      <IconButton icon="image" label="Choose from gallery" tone="dark" onClick={() => choose(false)} />
      <button type="button" aria-label="Take photo" onClick={take} className="flex size-66 items-center justify-center rounded-full border-3 border-gold bg-white text-maroon">
        <Icon name="camera" />
      </button>
      <IconButton icon="close" label="Close camera" tone="dark" onClick={() => navigate('/register/photos')} />
      {input}
    </div>
  )
  return (
    <Screen theme="dark" actions={controls}>
      <TopBar dark label="Cow camera" to="/register/photos" />
      {/* On short phones the photo gets smaller so the shutter button stays on screen */}
      <div className="mx-auto -mt-1 w-full max-w-[max(220px,calc((100dvh-330px)*0.752))]">
        <div className="relative w-full shrink-0 overflow-hidden rounded-18 bg-scanner" style={{ aspectRatio: '346 / 460' }}>
          <video ref={video} autoPlay playsInline muted className={`size-full object-cover ${live ? '' : 'invisible'}`} />
          <span className="absolute text-gold" style={place(346, 460, 16.5, 89.5, 313, 263)}><Icon name="cornersCamera" stretch /></span>
          <span role="status" className="absolute inset-x-12 top-23 flex justify-center">
            {distance && <Chip tone="cream" icon="warning">{distance === 'far' ? 'TOO FAR. MOVE CLOSER' : 'TOO NEAR. MOVE BACK'}</Chip>}
          </span>
          {!live && <span className="type-small absolute inset-x-22 top-1/2 -translate-y-1/2 text-center text-blush">Tap the white button to open the camera</span>}
          <Chip tone="dark" className="absolute right-21 bottom-23">{view.toUpperCase()} VIEW</Chip>
        </div>
      </div>
      <div className="flex flex-col items-center gap-4 text-center">
        <p className="text-[15px] leading-18 font-semibold">Fit the entire cow inside the frame</p>
        <p className="type-small text-blush">Hold steady and leave space around the hooves.</p>
      </div>
    </Screen>
  )
}

const Suggestion = ({ label, value, wait }) => (
  <div className="flex h-66 flex-col gap-6 rounded-13 bg-white px-13 pt-13 outline-card">
    <Eyebrow>{label}</Eyebrow>
    {value
      ? <p className="text-[18px] leading-22 font-bold">{value}</p>
      : <p className="flex h-22 items-center gap-6 text-[13px] font-semibold text-muted">{wait}</p>}
  </div>
)

export function ReviewCapture() {
  const { online, draft, setDraft, act } = useStore()
  const navigate = useNavigate()
  const shot = draft?.shot
  const shots = useShots()
  const [question, ask] = useCowPhoto()
  const [result, setResult] = useState(undefined) // from the server PC. undefined: checking, null: the AI did not answer
  const [local, setLocal] = useState(undefined) // from this phone, before the photo is sent. null: this phone cannot check
  useEffect(() => {
    if (!shot) return
    let here = true
    setLocal(undefined)
    ;(async () => {
      const answer = await checkCowPhoto(shot.photo, document.baseURI)
      if (!answer?.isCow || answer.side !== shot.view) return here && setLocal(answer)
      // The coat must fit the photos that were added before. A photo from the server is looked at once.
      const coats = { ...draft.coats }
      for (const v of VIEWS) if (answer.coat && v !== shot.view && shots[v] && !(v in coats) && here) coats[v] = (await checkCowPhoto(shots[v], document.baseURI))?.coat ?? null
      if (here) setLocal({ ...answer, coats, other: otherCow(coats, shot.view, answer.coat) })
    })()
    return () => { here = false }
  }, [shot?.photo]) // eslint-disable-line react-hooks/exhaustive-deps
  // Only a photo that this phone accepted goes to the server PC. If the phone cannot check, the server PC does.
  const send = online && (local === null || (local?.isCow && local.side === shot?.view && !local.other))
  useEffect(() => {
    if (!shot || !send) return
    let here = true
    setResult(undefined)
    act('analyze', { photo: shot.photo, view: shot.view }, 70).then((a) => here && setResult(a?.result ?? null))
    return () => { here = false }
  }, [shot?.photo, send]) // eslint-disable-line react-hooks/exhaustive-deps
  if (!shot) return <Navigate to="/register/photos" replace />
  const looking = local === undefined || (local === null && online && result === undefined)
  const answer = local ?? (result && { isCow: result.isCow, side: result.isCow && VIEWS.includes(result.view) ? result.view : null })
  const notCow = !looking && answer?.isCow === false
  const wrongSide = !looking && !notCow && answer?.side && answer.side !== shot.view ? answer.side : null
  const checking = send && !looking && result === undefined
  const mixed = !looking && !notCow && !wrongSide && answer?.other
  const refused = notCow || wrongSide || mixed
  const use = () => {
    const found = result?.isCow ? { breed: draft.breed || result.breed, gender: draft.gender || result.gender } : {}
    setDraft({ photos: { ...draft.photos, [shot.view]: shot.photo }, coats: { ...draft.coats, ...local?.coats, [shot.view]: local?.coat ?? null }, shot: undefined, ...found })
    navigate('/register/photos')
  }
  const wait = !online ? 'Waiting for sync' : refused ? 'Not checked' : looking || checking ? 'Checking…' : 'Not found'
  return (
    <Screen actions={refused
      ? <><Button variant="secondary" to="/register/photos">Back</Button><Button onClick={() => ask(shot.view)}>Try another photo</Button></>
      : <><Button variant="secondary" onClick={() => ask(shot.view)}>Retake</Button><Button icon="check" disabled={looking} className="flex-1 disabled:opacity-50" onClick={use}>{looking ? 'Checking…' : 'Use photo'}</Button></>}>
      <TopBar label="Cattle photos" to="/register/photos" />
      {question}
      <Heading eyebrow="AI recognition" title="Review capture">Check the photo before attaching this view.</Heading>
      <div className="web-side relative w-full shrink-0 overflow-hidden rounded-17" style={{ aspectRatio: '346 / 270' }}>
        <img src={shot.photo} alt={`${NAMES[shot.view]} view`} className="size-full object-cover" />
        <span className="absolute text-gold" style={place(346, 270, 16.5, 15.5, 313, 236)}><Icon name="cornersReview" stretch /></span>
        <Chip tone="white" icon="sparkle" className="absolute top-11 left-11">{looking ? 'Checking the photo' : notCow ? 'Not a cow' : mixed ? 'Another cow' : `${NAMES[wrongSide ?? shot.view]} view`}</Chip>
      </div>
      <div role="status" className="contents">
        {looking && <Notice icon="sparkle" title="Checking the photo">Making sure this is the {shot.view} side of the same cow.</Notice>}
        {notCow && <Notice tone="warning" icon="warning" title="No cow found in this photo">This photo cannot be used. Take or upload a clear photo with the whole cow in the frame.</Notice>}
        {wrongSide && <Notice tone="warning" icon="warning" title={`This looks like the ${wrongSide} side`}>This photo cannot be used for the {shot.view} side. Try another photo that shows the {shot.view} of the cow.</Notice>}
        {mixed && <Notice tone="warning" icon="warning" title="This looks like another cow">{otherCowText(answer.coats, mixed, answer.coat)} If the {mixed} photo is the wrong one, go back and press Remove all photos.</Notice>}
        {!looking && !answer && <Notice tone="warning" icon="warning" title="This phone cannot check the photo">Make sure it shows the {shot.view} side of the cow. The server PC checks it after it is sent.</Notice>}
        {!looking && answer?.isCow && !refused && <Notice icon="check" title="Cow found">This is the {shot.view} side.</Notice>}
      </div>
      <div className="grid grid-cols-2 gap-9">
        <Suggestion label="Breed" value={result?.isCow && result.breed} wait={wait} /><Suggestion label="Gender" value={result?.isCow && result.gender} wait={wait} />
      </div>
      {!online && !refused && <Notice tone="warning" icon="sync" title="You’re offline">The breed and gender will be checked after syncing.</Notice>}
      {checking && <Notice icon="sparkle" title="The server PC is looking at the photo">You can wait for the breed and gender, or continue now.</Notice>}
      {send && !looking && result === null && <Notice tone="warning" icon="warning" title="The AI is not answering">You can still use the photo and choose the breed and gender yourself.</Notice>}
    </Screen>
  )
}

export function Document() {
  const { draft, setDraft, online } = useStore()
  const toast = useToast()
  const type = draft?.certType || 'Type A'
  const [question, ask] = usePhotoChoice(async (file) => {
    try {
      const pdf = file.type === 'application/pdf'
      if (pdf && file.size > 6 * 1024 * 1024) return toast('The PDF is larger than 6 MB')
      setDraft({ document: pdf ? await readFile(file) : await photoFrom(file, 1800), documentName: file.name, certType: type })
    } catch (e) { toast(e.message) }
  }, { accept: 'image/*,application/pdf', upload: 'Upload a photo or PDF' })
  return (
    <Screen actions={<Button icon="arrow" to="/register/details">Review registration</Button>}>
      <TopBar label="New registration" to="/register/photos" />
      <Stepper step={2} />
      <Heading eyebrow="Step 02 / 03" title="Add a certificate">Choose the document that establishes ownership or records a transfer.</Heading>
      <CertificateTypePicker value={type} onChange={(certType) => setDraft({ certType })} />
      <SectionTitle>Supporting document</SectionTitle>
      <ListRow icon="doc" title={draft?.document ? draft.documentName || 'Certificate photo' : 'No document yet'}>{draft?.document ? `${type} · 1 page attached` : 'Scan or upload the certificate'}</ListRow>
      <ButtonRow>
        <Button variant="secondary" icon="scan" to="/scan">Scan certificate</Button>
        <Button variant="secondary" icon="upload" onClick={() => ask('Photo of the certificate')}>Add a file</Button>
      </ButtonRow>
      {question}
      <Notice icon="doc" title="Make every field readable">{online ? 'Include the entire page, without glare, shadows, or cropped edges.' : 'You’re offline. The photo is saved, and you can type the certificate number in the next step.'}</Notice>
    </Screen>
  )
}

const CHOOSE = 'Choose'
export function Details() {
  const { online, me, draft, setDraft, submitCow } = useStore()
  const shots = useShots()
  const navigate = useNavigate()
  const toast = useToast()
  const [sending, setSending] = useState(false)
  const purpose = draft?.purpose ?? 'Breeding'
  const submit = async () => {
    // Officials register for someone else, so the owner must be chosen first.
    if (me.role !== 'farmer' && !draft?.owner && !draft?.fix) {
      toast('Choose the owner first')
      return navigate('/register/owner')
    }
    if (VIEWS.some((v) => !shots[v])) {
      toast('Take all four photos first')
      return navigate('/register/photos')
    }
    setSending(true)
    const id = await submitCow()
    if (id) navigate(`/register/submitted/${id}`, { replace: true })
    else setSending(false)
  }
  const unknown = online ? CHOOSE : 'Waiting for sync'
  const select = (key) => ({ value: draft?.[key] || unknown, onChange: (e) => setDraft({ [key]: e.target.value === unknown ? '' : e.target.value }) })
  const found = draft?.breed && draft?.gender
  return (
    <Screen gap={11} actions={<Button icon="check" disabled={sending} className="flex-1 disabled:opacity-50" onClick={submit}>{sending ? 'Sending…' : draft?.fix ? 'Submit again' : 'Submit registration'}</Button>}>
      <TopBar label="New registration" to="/register/document" />
      <Stepper step={3} />
      <Heading eyebrow="Step 03 / 03" title="Review details">Confirm the AI suggestions and tell us how you’ll use this cow.</Heading>
      <div className="grid grid-cols-4 gap-7">
        {VIEWS.map((v) => <CowPhoto key={v} cow={{ photos: shots }} view={v} alt={`${NAMES[v]} view`} className="aspect-[81.25/55] w-full rounded-9" />)}
      </div>
      <SectionTitle>AI suggestions</SectionTitle>
      <div className="grid grid-cols-2 gap-8">
        <SelectField label="Breed" options={[unknown, 'Brahman', 'Holstein', 'Native']} {...select('breed')} />
        <SelectField label="Gender" options={[unknown, 'Female', 'Male']} {...select('gender')} />
      </div>
      {!online
        ? <Notice tone="warning" icon="sync" title="AI check waits for sync">You can still submit. Choose the breed and gender only if you are sure.</Notice>
        : found
          ? <Notice icon="sparkle" title="Please check">Confirm or correct the breed and gender before submitting.</Notice>
          : <Notice tone="warning" icon="sparkle" title="Breed or gender is missing">Choose it if you know it. If not, the person who checks the cow will choose.</Notice>}
      {me.role !== 'farmer' && !draft?.fix && <ListRow icon="user" title={draft?.owner ?? 'Choose the owner'} to="/register/owner">Owner of this cow</ListRow>}
      {me.role !== 'farmer' && !draft?.fix && !draft?.ownerId && draft?.email && <Notice icon="mail" title={draft.email}>Is this email right? The decision for the owner is sent there. Tap the owner to correct it.</Notice>}
      <SectionTitle>Cattle purpose</SectionTitle>
      <div role="radiogroup" aria-label="Cattle purpose" className="flex flex-wrap gap-7">
        {['Breeding', 'Dairy', 'Meat', 'Other'].map((p) => (
          <Chip key={p} as="button" type="button" role="radio" aria-checked={p === purpose} onClick={() => setDraft({ purpose: p })} icon={p === purpose ? 'check' : undefined} tone={p === purpose ? 'blush' : 'white'}>{p}</Chip>
        ))}
      </div>
      <Field label="Certificate number" icon="doc" placeholder="Number printed on the paper" value={draft?.cert ?? ''} onChange={(e) => setDraft({ cert: e.target.value })} />
      <ListRow icon="doc" title="Ownership certificate" to="/register/document">{draft?.document ? `${draft.certType || 'Type A'} · attached` : 'Not attached'}</ListRow>
    </Screen>
  )
}

export function Submitted() {
  const { id } = useParams()
  const { me, findCow, ready, fromWebsite } = useStore()
  const cow = findCow(id)
  if (!cow) return <Navigate to={homeOf(me.role)} replace />
  const [checking, finished] = [isChecking(cow), ready.includes(cow)] // only for Market Officials
  const offline = cow.sync === 'waiting'
  const none = offline ? 'Waiting for sync' : 'To be checked'
  return (
    <Screen actions={finished ? <Button icon="check" to={`/reviews/${cow.id}`}>Review and approve</Button> : <Button icon="arrow" to={homeOf(me.role)}>{fromWebsite ? 'Go to the Overview' : 'Back to Home'}</Button>}>
      <TopBar label="Registration" to={homeOf(me.role)} />
      <div className="mt-36"><IconTile icon={!offline ? 'check' : cow.reason ? 'warning' : 'sync'} size={84} radius={25} iconSize={45} /></div>
      {offline && cow.reason
        ? <Heading eyebrow="Saved on this phone" title="Not accepted">This registration is not in the registry. It stays on this phone, and on your home page, until you remove it.</Heading>
        : offline
        ? <Heading eyebrow="Saved on this phone" title="Waiting to sync">No internet right now. This registration will be sent by itself when you reconnect.</Heading>
        : <Heading eyebrow="Registry update" title="Registration submitted">The cattle record has been sent for review. Use the reference below to track it.</Heading>}
      <InfoCard rows={[['Reference', cow.id], ['Breed and gender', cow.breed ? `${cow.breed} · ${cow.gender || none}` : none], ['Status', cow.status]]} />
      {cow.reason && offline
        ? <><Notice tone="warning" icon="warning" title="Why it was not accepted">{cow.reason}</Notice><ListRow icon="doc" title="What you can do" to={`/cows/${cow.id}`}>Send again or remove it</ListRow></>
        : <ListRow icon="qr" title="Receipt and PIN" to={`/receipt/${cow.id}`}>Show, print or save the receipt</ListRow>}
      {checking && <Notice icon="sync" title="The server PC is checking this cow">It identifies the cow, describes it and reads the certificate. The result appears here by itself.</Notice>}
      {finished && <Notice icon="check" title="Checked. Ready to approve">{resultOf(cow)}</Notice>}
      {!checking && !finished && !(offline && cow.reason) && <Notice icon="clock" title="What happens next?">The cow stays pending until a Market Official approves it.</Notice>}
    </Screen>
  )
}

export function Receipt() {
  const { id } = useParams()
  const { me, findCow, isMine, pins, resetPin, online, verifyUrl } = useStore()
  const [shown, setShown] = useState(false)
  const cow = findCow(id)
  if (!cow || !(isMine(cow) || me.role !== 'farmer')) return <Navigate to={homeOf(me.role)} replace />
  const pin = cow.hasPin === false ? undefined : pins[id] // a used PIN is not shown again
  const approved = isRegistered(cow)
  const waits = cow.sync === 'waiting'
  return (
    <Screen actions={<Button icon="download" onClick={() => printPage(`Receipt ${id}`)}>Print or save receipt</Button>}>
      <TopBar label="Registration" to={`/cows/${id}`} />
      <Heading eyebrow="Temporary receipt" title={approved ? 'Receipt and PIN' : 'Your receipt'}>{approved ? 'This cow is approved. The certificate replaces the receipt.' : 'Keep this until the cow is approved. It is not proof of ownership.'}</Heading>
      {createPortal(
        <div className="print-only p-60 text-ink">
          <p className="text-[21px] font-bold">InCOWgnito · Temporary receipt</p>
          <p className="mt-8 mb-22">Not proof of ownership. Keep it until the cow is approved.</p>
          <QrCode value={verifyUrl + cow.id} size={180} />
          {[['Reference', cow.id], ['Status', cow.status], ['Owner', cow.owner], ['Purpose', cow.purpose], ['Date', cow.date], ['Entered by', cow.enteredBy]].map(([k, v]) => <p key={k} className="mt-10"><b>{k}:</b> {v}</p>)}
        </div>, document.body)}
      <section className="flex shrink-0 flex-col items-center rounded-18 bg-blush px-14 pt-18 pb-14">
        <StatusChip status={cow.status} onPhoto />
        <div className="mt-12"><QrCode value={verifyUrl + cow.id} size={132} /></div>
        <p className="mt-12 text-[21px] leading-25 font-bold text-maroon">{cow.id}</p>
        <p className="type-small mt-2 text-muted">Reference number</p>
      </section>
      <InfoCard rows={[['Owner', cow.owner], ['Purpose', cow.purpose], ['Date', cow.date], ['Entered by', cow.enteredBy]]} />
      <SectionTitle>Owner’s PIN</SectionTitle>
      <div className="flex h-64 shrink-0 items-center justify-between rounded-15 bg-white pr-10 pl-15 outline-card">
        <span className={`text-[21px] leading-25 font-bold tracking-[0.18em] ${pin ? '' : 'text-muted'}`}>{pin && shown ? pin : '••••••'}</span>
        {pin
          ? <IconButton icon={shown ? 'eyeOff' : 'eye'} label={shown ? 'Hide PIN' : 'Show PIN'} onClick={() => setShown(!shown)} />
          : <Button variant="soft" className="touch h-44! px-14" disabled={!online || waits} onClick={async () => setShown(await resetPin(id))}>Make new PIN</Button>}
      </div>
      <Notice icon="lock" title="The PIN prints the certificate one time">The owner can use it without an account after the cow is approved, with the QR code or the reference number. Keep it private. It is random and not printed on the receipt. Write it down now, because it is not shown again after the app closes.</Notice>
    </Screen>
  )
}
