import { useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button, { ButtonRow } from '../components/Button.jsx'
import Icon from '../components/Icon.jsx'
import { Heading, IconButton, SectionTitle, TopBar } from '../components/Heading.jsx'
import { Chip, FilterChip } from '../components/Chip.jsx'
import { ChooseField, Field, SearchField, SelectField } from '../components/Field.jsx'
import { InfoCard, ListRow, Notice } from '../components/Cards.jsx'
import { useToast } from '../components/Toast.jsx'
import { CowPhoto } from '../components/Photo.jsx'
import { ChipPicker, Empty, Sheet } from '../components/Extra.jsx'
import { useWebsite } from '../components/Website.jsx'
import { MessagesButton } from './Chats.jsx'
import { townOf, usePlaceFile } from '../places.js'
import { peso, useStore } from '../store.jsx'

const VerifiedOwner = (props) => <Chip tone="white" icon="shield" {...props}>Verified owner</Chip>
const priceRanges = { 'Below ₱60,000': (p) => p < 60000, '₱60,000 and up': (p) => p >= 60000 }
// The server measures from the middle of my municipality to the middle of the other one, in a straight line (howFar in api/places.php).
const within = (most) => (l) => l.km != null && l.km <= most
const ranges = { 'My municipality': (l) => l.near === 'town', 'Within 10 km': within(10), 'Within 25 km': within(25), 'Within 50 km': within(50), 'Within 100 km': within(100), 'My province': (l) => l.near === 'town' || l.near === 'province' }
const awayText = (l) => (l.near === 'town' ? 'In your municipality' : l.km != null ? `About ${l.km} km away` : '')
const useSave = (id) => {
  const toast = useToast()
  const { saved, act } = useStore()
  const isSaved = saved.includes(id)
  const toggle = async () => {
    if (await act('listing_save', { id, on: !isSaved })) toast(isSaved ? 'Removed from saved listings' : 'Listing saved')
  }
  return [isSaved, toggle]
}

function ListingCard({ item }) {
  const [isSaved, save] = useSave(item.id)
  return (
    <article className="relative flex flex-col overflow-hidden rounded-17 bg-white p-1 pb-11 lift">
      <CowPhoto cow={item} className="h-152 w-full rounded-t-[16px]" />
      <VerifiedOwner className="absolute top-11 left-11" />
      <div className="px-12 pt-10.5">
        <h3 className="flex justify-between text-[16px] leading-19 font-bold">
          <Link to={`/market/${item.id}`} className="after:absolute after:inset-0">{item.title}</Link>
          <span className="text-maroon">{peso(item.price)}</span>
        </h3>
        <p className="type-small mt-5 font-medium text-muted">{item.gender} · {item.age} · {item.weight}</p>
        <p className="type-small mt-5 flex items-center text-muted"><Icon name="pin" size={15} box={14} className="mr-5 text-maroon" />{[item.city, item.province].filter(Boolean).join(', ')}</p>
        {awayText(item) && <p className="type-small mt-3 pl-19 text-muted">{awayText(item)}</p>}
      </div>
      <IconButton icon="heart" label={`Save ${item.title}`} aria-pressed={isSaved} className={`absolute top-10 right-10 ${isSaved ? 'bg-maroon! text-white!' : ''}`} onClick={save} />
    </article>
  )
}

export function Marketplace() {
  const navigate = useNavigate()
  const { listings, me } = useStore()
  const web = useWebsite()
  const [panel, setPanel] = useState(false)
  const [search, setSearch] = useState('')
  const [breed, setBreed] = useState('')
  const [city, setCity] = useState('')
  const [price, setPrice] = useState('')
  const [range, setRange] = useState('')
  const found = listings.filter((l) => (!breed || l.breed === breed) && (!city || l.city === city) && (!price || priceRanges[price](l.price)) && (!range || ranges[range](l))
    && `${l.title} ${l.city} ${l.province}`.toLowerCase().includes(search.trim().toLowerCase()))
  if (range) found.sort((a, b) => (a.km ?? 1e9) - (b.km ?? 1e9)) // the nearest first
  return (
    <Screen nav="market" gap={11} wide>
      <TopBar action={web ? <>
        <Button variant="soft" icon="heart" to="/market/saved" className="px-18">Saved</Button>
        <Button variant="gold" icon="plus" to="/sell" className="px-18">Sell a cow</Button>
      </> : (
        <div className="flex gap-8">
          <MessagesButton />
          <IconButton icon="heart" label="Saved listings" onClick={() => navigate('/market/saved')} />
        </div>
      )} />
      <Heading eyebrow="Verified cattle market" title="Marketplace">Browse listings from verified livestock owners.</Heading>
      <SearchField label="Search breed or location" value={search} onChange={setSearch} onFilter={() => setPanel(true)} />
      <div className="flex flex-wrap gap-7">
        <FilterChip label="All breeds" options={['Brahman', 'Holstein', 'Native']} value={breed} onChange={setBreed} />
        <FilterChip label="Location" options={[...new Set(listings.map((l) => l.city))]} value={city} onChange={setCity} />
        {me.placeCode && <FilterChip label="Distance" options={Object.keys(ranges)} value={range} onChange={setRange} />}
        <FilterChip label="Price range" options={Object.keys(priceRanges)} value={price} onChange={setPrice} />
      </div>
      <SectionTitle aside={<span className="type-small font-semibold text-maroon">{found.length} {found.length === 1 ? 'listing' : 'listings'}</span>}>Available cattle</SectionTitle>
      <div className="web-cards grid gap-11 md:grid-cols-2">
        {found.map((item) => <ListingCard key={item.id} item={item} />)}
      </div>
      {!found.length && <p className="type-body text-muted">{range ? 'No listings in this distance. Try a larger one.' : 'No listings match your search.'}</p>}
      {me.role === 'farmer' && !web && <Button variant="secondary" icon="plus" to="/sell" className="w-full">Sell a cow</Button>}
      {panel && (
        <Sheet title="Filter listings" onClose={() => setPanel(false)}>
          <p className="type-label">Breed</p>
          <ChipPicker label="Breed" options={['All breeds', 'Brahman', 'Holstein', 'Native']} value={breed || 'All breeds'} onChange={(v) => setBreed(v === 'All breeds' ? '' : v)} />
          <p className="type-label">Location</p>
          <ChipPicker label="Location" options={['All locations', ...new Set(listings.map((l) => l.city))]} value={city || 'All locations'} onChange={(v) => setCity(v === 'All locations' ? '' : v)} />
          <p className="type-label">Distance from your municipality</p>
          {me.placeCode
            ? <ChipPicker label="Distance" options={['Any distance', ...Object.keys(ranges)]} value={range || 'Any distance'} onChange={(v) => setRange(v === 'Any distance' ? '' : v)} />
            : <ListRow icon="pin" title="Add your address first" to="/account/edit">Then you can see how far each cow is</ListRow>}
          <p className="type-label">Price range</p>
          <ChipPicker label="Price range" options={['Any price', ...Object.keys(priceRanges)]} value={price || 'Any price'} onChange={(v) => setPrice(v === 'Any price' ? '' : v)} />
          <Button className="mt-7 w-full" onClick={() => setPanel(false)}>Show {found.length} {found.length === 1 ? 'listing' : 'listings'}</Button>
        </Sheet>
      )}
    </Screen>
  )
}

const useListing = () => {
  const { id } = useParams()
  const { listings } = useStore()
  return listings.find((l) => l.id === id) 
}

export function Listing() {
  const item = useListing()
  return item ? <ListingPage item={item} /> : <Navigate to="/market" replace />
}

function ListingPage({ item }) {
  const [isSaved, save] = useSave(item.id)
  const { me, act } = useStore()
  const navigate = useNavigate()
  const toast = useToast()
  const own = item.sellerId === me.id
  const report = async () => {
    if (await act('report_listing', { id: item.id })) toast('Report sent to the Market Officials')
  }
  return (
    <Screen nav="market" gap={10}>
      <TopBar label="Marketplace" to="/market" action={<IconButton icon="heart" label="Save listing" onClick={save} />} />
      <div className="web-side relative shrink-0 overflow-hidden rounded-16">
        <CowPhoto cow={item} alt={item.title} className="aspect-[346/198] w-full" />
        <VerifiedOwner className="absolute top-10 left-10" />
      </div>
      <Heading eyebrow="Marketplace listing" title={item.title} />
      <div className="flex h-34 shrink-0 items-center justify-between">
        <p className="text-[26px] leading-31 font-bold text-maroon">{peso(item.price)}</p>
        <Chip icon="pin">{item.city}, {item.province}</Chip>
      </div>
      <InfoCard rowHeight={35} rows={[['Gender', item.gender], ['Age', item.age], ['Weight', item.weight]]} />
      <ListRow icon="user" title={own ? `${item.seller} (you)` : item.seller}>Verified livestock owner</ListRow>
      {own && <Button variant="secondary" icon="close" className="w-full" onClick={async () => { if (await act('listing_remove', { id: item.id })) { navigate('/market', { replace: true }); toast('Listing removed') } }}>Remove listing</Button>}
      {!own && me.role === 'farmer' && (
        <ButtonRow>
          <Button variant="secondary" icon="heart" aria-pressed={isSaved} onClick={save}>{isSaved ? 'Saved' : 'Save listing'}</Button>
          <Button icon="message" to={`/market/${item.id}/message`}>Message seller</Button>
        </ButtonRow>
      )}
      {!own && me.role === 'farmer' && <button type="button" onClick={report} className="touch type-small mx-auto h-44 px-14 font-semibold text-muted underline underline-offset-2">Report this listing</button>}
    </Screen>
  )
}

/** The same screen serves "Message seller" and the saved conversations. */
export function SavedListings() {
  const { listings, saved } = useStore()
  const found = listings.filter((l) => saved.includes(l.id))
  return (
    <Screen nav="market" wide>
      <TopBar label="Marketplace" to="/market" />
      <Heading eyebrow="Verified cattle market" title="Saved listings">Cattle you want to look at again.</Heading>
      <div className="web-cards grid gap-11 md:grid-cols-2">{found.map((item) => <ListingCard key={item.id} item={item} />)}</div>
      {!found.length && <Empty icon="heart" title="Nothing saved yet">Press the heart on a listing to keep it here.</Empty>}
    </Screen>
  )
}

export function SellCow() {
  const { me, myCows, listings, transfers, act } = useStore()
  const navigate = useNavigate()
  const toast = useToast()
  const [form, setForm] = useState({ price: '', age: '', weight: '' })
  // The place is chosen from the list, so buyers can filter by distance. My own municipality is chosen first.
  const index = usePlaceFile('index')
  const [where, setWhere] = useState(null)
  const home = index && me.placeCode ? townOf(index, me.placeCode) : null
  const { province = '', town = '' } = where ?? home ?? {}
  const area = index?.find((p) => p[0] === province)
  const towns = area?.[2] ?? []
  const city = towns.find((t) => t[0] === town)?.[1]
  const set = (key) => ({ value: form[key], onChange: (e) => setForm({ ...form, [key]: e.target.value }) })
  // Only approved, active cows that are not already listed or being transferred can be sold.
  const free = myCows.filter((c) => c.status === 'Active' && !listings.some((l) => l.cow === c.id) && !transfers.some((t) => t.cow === c.id && t.status.startsWith('Waiting')))
  const [pick, setPick] = useState(free[0]?.id)
  const cow = free.find((c) => c.id === pick)
  const post = async () => {
    const price = Number(form.price.replace(/[^\d.]/g, ''))
    if (!price || !form.age || !form.weight || !city) return toast('Fill in the price, age, weight and municipality')
    const a = await act('listing_add', { id: cow.id, ...form, city, province: area[1], price })
    if (a) navigate(`/market/${a.listing}`, { replace: true })
  }
  return (
    <Screen actions={cow && <Button icon="check" onClick={post}>Post listing</Button>}>
      <TopBar label="Marketplace" to="/market" />
      <Heading eyebrow="Marketplace listing" title="Sell a cow">Only approved cows in your name can be listed.</Heading>
      {!cow && <Empty icon="market" title="No cow can be listed now">Cows that are pending, inactive, already listed or being transferred cannot be sold.</Empty>}
      {cow && <>
        <SelectField label="Cow" options={free.map((c) => c.id)} value={pick} onChange={(e) => setPick(e.target.value)} />
        <Field label="Price in pesos" placeholder="e.g. 58000" inputMode="numeric" {...set('price')} />
        <div className="web-cell grid grid-cols-2 gap-8"><Field label="Age" placeholder="e.g. 2 years" {...set('age')} /><Field label="Weight in kg" placeholder="e.g. 310" inputMode="numeric" {...set('weight')} /></div>
        <div className="web-cell grid grid-cols-2 gap-8">
          <ChooseField label="Province" options={index ?? []} value={province} disabled={!index} onChange={(e) => setWhere({ province: e.target.value, town: '' })} />
          <ChooseField label="City or municipality" options={towns} value={town} disabled={!towns.length} onChange={(e) => setWhere({ province, town: e.target.value })} />
        </div>
        {index === null && <Notice tone="warning" icon="warning" title="The list of places did not load">Check the connection, then open this screen again.</Notice>}
        <Notice icon="shield" title="Buyers see “Verified owner”">Your cow’s registration is approved, so the badge is added for you.</Notice>
      </>}
    </Screen>
  )
}
