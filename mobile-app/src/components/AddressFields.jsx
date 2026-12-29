import { useEffect, useState } from 'react'
import { ChooseField, Field } from './Field.jsx'
import { Notice } from './Cards.jsx'
import { townOf, usePlaceFile } from '../places.js'

/**
 * Permanent address: province, municipality, barangay, and the street if there is one.
 * value: { placeCode, street }. onChange gets the same, plus place: the whole address as text.
 */
export default function AddressFields({ value, onChange, title = 'Permanent address' }) {
  const index = usePlaceFile('index')
  const [picked, setPicked] = useState({ province: '', town: '' })
  // The system is used in Batangas, so it is chosen first.
  useEffect(() => {
    if (!index) return
    const now = value.placeCode && townOf(index, value.placeCode)
    setPicked(now ? { province: now.province, town: now.town } : { province: index.find((p) => p[1] === 'Batangas')[0], town: '' })
  }, [index]) // eslint-disable-line react-hooks/exhaustive-deps
  const { province, town } = picked
  const lists = usePlaceFile(province)
  const towns = index?.find((p) => p[0] === province)?.[2] ?? []
  const barangays = lists?.[town] ?? []
  const change = (more) => {
    const next = { ...value, ...more }
    const name = barangays.find((b) => b[0] === next.placeCode)?.[1]
    const place = name ? [next.street.trim(), name, towns.find((t) => t[0] === town)[1], index.find((p) => p[0] === province)[1]].filter(Boolean).join(', ') : ''
    onChange({ ...next, place })
  }
  const pick = (next) => { setPicked(next); onChange({ ...value, placeCode: '', place: '' }) }
  if (index === null || lists === null) return <Notice tone="warning" icon="warning" title="The list of places did not load">Check the connection, then open this screen again.</Notice>
  return (
    <>
      <p className="type-strong mt-4 font-bold">{title}</p>
      <ChooseField label="Province" options={index ?? []} value={province} disabled={!index} onChange={(e) => pick({ province: e.target.value, town: '' })} />
      <ChooseField label="City or municipality" options={towns} value={town} disabled={!towns.length} onChange={(e) => pick({ province, town: e.target.value })} />
      <ChooseField label="Barangay" options={barangays} value={value.placeCode} disabled={!barangays.length} onChange={(e) => change({ placeCode: e.target.value })} />
      <Field label="House number, street or purok (optional)" icon="pin" maxLength={90} autoComplete="street-address" value={value.street} onChange={(e) => change({ street: e.target.value })} />
    </>
  )
}
