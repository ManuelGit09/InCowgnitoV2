import { useState } from 'react'
import Screen from '../components/Screen.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { ListRow, Notice } from '../components/Cards.jsx'
import { Empty } from '../components/Extra.jsx'
import Button from '../components/Button.jsx'
import CattleMap, { cowsText } from '../components/CattleMap.jsx'
import { usePlaceFile } from '../places.js'
import { useStore } from '../store.jsx'

// The municipality of this system. Barangay outlines are made for Batangas (database/places.py).
const PROVINCE = '0401000000', TOWN = '0401020000', TOWN_NAME = 'Padre Garcia'

/** Where the cattle of the municipality are, from the permanent address of each owner. It goes down to the barangay, never to a house. */
export function CowMap() {
  const { cows: all } = useStore()
  const places = usePlaceFile(PROVINCE)
  const maps = usePlaceFile(`map/${PROVINCE}-towns`)
  const [picked, setPicked] = useState()
  if (places === null || maps === null) return <Frame><Notice tone="warning" icon="warning" title="The map did not load">Check the connection, then open this screen again.</Notice></Frame>
  if (!places || !maps) return <Frame><p role="status" className="type-body text-muted">Loading the map…</p></Frame>

  const cows = all.filter((c) => !c.sync && c.status !== 'Rejected')
  const areas = Object.fromEntries(places[TOWN].map(([code, name, lon, lat]) => [code, { name, lon, lat, count: 0 }]))
  const here = cows.filter((c) => areas[c.placeCode])
  here.forEach((c) => { areas[c.placeCode].count += 1 })
  const outside = cows.filter((c) => c.placeCode && !areas[c.placeCode])
  const unplaced = cows.filter((c) => !c.placeCode)
  const rows = Object.entries(areas).filter(([, a]) => a.count).sort((a, b) => b[1].count - a[1].count)
  const spot = areas[picked]
  const shown = spot ? here.filter((c) => c.placeCode === picked) : here
  const pick = (code) => setPicked(code === picked ? undefined : code)
  return (
    <Frame>
      <CattleMap map={maps[TOWN]} areas={areas} picked={picked} onPick={pick} label={`Map of the barangays of ${TOWN_NAME}`} />
      {spot && <Button variant="secondary" className="w-full" onClick={() => setPicked()}>Show all of {TOWN_NAME}</Button>}
      {!spot && (
        <div className="web-side flex shrink-0 flex-col gap-8">
          <SectionTitle aside={<Count n={here.length} />}>Barangays of {TOWN_NAME}</SectionTitle>
          {rows.map(([code, a]) => (
            <button key={code} type="button" onClick={() => pick(code)} className="flex min-h-56 flex-col justify-center gap-7 rounded-13 bg-white px-13 text-left outline-card">
              <span className="type-strong flex justify-between gap-10"><span className="min-w-0 truncate">{a.name}</span><span className="text-maroon">{a.count}</span></span>
              <span className="h-6 rounded-full bg-maroon" style={{ width: `${(a.count / rows[0][1].count) * 100}%` }} />
            </button>
          ))}
          {!rows.length && <Empty icon="pin" title={`No cows in ${TOWN_NAME} yet`}>A cow is shown here when its owner has an address in {TOWN_NAME}.</Empty>}
        </div>
      )}
      {(spot || shown.length > 0) && <SectionTitle aside={<Count n={shown.length} />}>Cows in {spot?.name ?? TOWN_NAME}</SectionTitle>}
      {spot && <ListRow icon="pin" title="Open in Google Maps" href={`https://www.google.com/maps/search/?api=1&query=${spot.lat},${spot.lon}`}>The middle of the barangay, not the house</ListRow>}
      {shown.map((c) => <CowRow key={c.id} cow={c} />)}
      {spot && !shown.length && <Empty icon="pin" title={`No cows in ${spot.name}`} />}
      {!spot && outside.length > 0 && <>
        <SectionTitle aside={<Count n={outside.length} />}>Owners outside {TOWN_NAME}</SectionTitle>
        {outside.map((c) => <CowRow key={c.id} cow={c} />)}
      </>}
      {!spot && unplaced.length > 0 && <>
        <SectionTitle aside={<Count n={unplaced.length} />}>Not on the map yet</SectionTitle>
        <Notice icon="pin" title="The barangay is missing">Owners with an account can add it under Account, Edit profile.</Notice>
        {unplaced.map((c) => <CowRow key={c.id} cow={c} />)}
      </>}
    </Frame>
  )
}

const CowRow = ({ cow }) => <ListRow icon="cow" title={cow.id} to={`/cows/${cow.id}`}>{cow.owner} · {cow.place || 'No address'}</ListRow>
const Count = ({ n }) => <span className="type-small font-semibold text-maroon">{cowsText(n)}</span>

const Frame = ({ children }) => (
  <Screen nav="registry" wide>
    <TopBar label="Registry" to="/registry" />
    <Heading eyebrow={`${TOWN_NAME}, Batangas`} title="Cattle map">Where the owners of the cattle live, by barangay.</Heading>
    {children}
  </Screen>
)
