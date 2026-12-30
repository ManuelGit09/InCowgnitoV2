import { useState } from 'react'
import Button from './Button.jsx'
import { SectionTitle } from './Heading.jsx'
import { Field } from './Field.jsx'
import { ListRow, Notice } from './Cards.jsx'
import { CowPhoto } from './Photo.jsx'
import { useToast } from './Toast.jsx'
import { useStore } from '../store.jsx'

const facts = { Owner: (c) => c.owner, Certificate: (c) => c.cert || 'Not given', Breed: (c) => c.breed || 'Not given', Gender: (c) => c.gender || 'Not given', Sent: (c) => c.date, Now: (c) => c.status }

/** Two approved cows that look like the same cow. The official keeps one, or both. The server part is api/double.php */
export default function Double({ cow, other, why }) {
  const { me, act } = useStore()
  const toast = useToast()
  const [keep, setKeep] = useState('')
  const [reason, setReason] = useState('')
  const [sure, setSure] = useState(false)
  const mine = [cow.ownerId, other.ownerId].includes(me.id)
  const choices = [
    [cow.id, `Same cow. Keep ${cow.id}`, `${other.id} is removed and its owner is told.`],
    [other.id, `Same cow. Keep ${other.id}`, `${cow.id} is removed and its owner is told.`],
    ['both', 'Different cows. Keep both', 'The warning goes away. Write how you know it.'],
  ]
  const save = async () => {
    if (await act('double_settle', { id: cow.id, other: other.id, keep, reason, sure })) toast(keep === 'both' ? 'Saved. Both stay registered' : `${keep} stays registered`)
  }
  return (
    <section className="flex shrink-0 flex-col gap-11 rounded-17 bg-white p-14 outline-card" aria-label={`Compare with ${other.id}`}>
      <SectionTitle>Registered twice?</SectionTitle>
      <Notice tone="warning" icon="warning" title={`This looks like ${other.id}`}>{why.join('. ')}.</Notice>
      <div className="grid grid-cols-2 gap-8">
        {[['left', cow], ['left', other], ['right', cow], ['right', other]].map(([view, c]) => (
          <figure key={view + c.id}>
            <CowPhoto cow={c} view={view} alt={`${view} side of ${c.id}`} className="aspect-4/3 w-full rounded-9" />
            <figcaption className="type-small mt-4 text-muted">{c.id}, {view}</figcaption>
          </figure>
        ))}
      </div>
      <table className="type-small w-full table-fixed text-left">
        <thead><tr><th scope="col" className="w-78 py-7 font-medium text-muted">Compare</th>{[cow, other].map((c) => <th key={c.id} scope="col" className="px-6 py-7 font-bold">{c.id}</th>)}</tr></thead>
        <tbody>
          {Object.entries(facts).map(([name, of]) => (
            <tr key={name} className="border-t border-line align-top">
              <th scope="row" className="py-7 font-medium text-muted">{name}</th>
              {[cow, other].map((c) => <td key={c.id} className={`px-6 py-7 break-words ${of(cow) !== of(other) ? 'bg-cream font-semibold' : ''}`}>{of(c)}</td>)}
            </tr>
          ))}
        </tbody>
      </table>
      <ListRow icon="cow" title={`Open ${other.id}`} to={`/reviews/${other.id}`}>All photos and the certificate</ListRow>
      {mine ? <Notice icon="warning" title="Another official must settle this">You own one of these cows.</Notice> : <>
        <fieldset className="flex flex-col gap-8">
          <legend className="type-label mb-8">What did you find?</legend>
          {choices.map(([value, title, text]) => (
            <label key={value} className={`flex min-h-50 cursor-pointer items-center gap-11 rounded-13 px-14 py-9 ${keep === value ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
              <input type="radio" name={`keep-${other.id}`} checked={keep === value} onChange={() => setKeep(value)} className="size-18 shrink-0 accent-maroon" />
              <span><span className="type-strong block">{title}</span><span className="type-small block text-muted">{text}</span></span>
            </label>
          ))}
        </fieldset>
        {keep === 'both' && <Field label="How do you know?" maxLength={250} placeholder="e.g. I saw both. The brands are different" value={reason} onChange={(e) => setReason(e.target.value)} />}
        <label className={`type-strong flex min-h-50 cursor-pointer items-center gap-11 rounded-13 px-14 py-8 ${sure ? 'bg-blush outline-active' : 'bg-white outline-card'}`}>
          <input type="checkbox" checked={sure} onChange={() => setSure(!sure)} className="size-18 shrink-0 accent-maroon" />I compared the photos and the papers of both
        </label>
        <Button icon="check" className="w-full disabled:opacity-50" disabled={!keep || !sure || (keep === 'both' && !reason.trim())} onClick={save}>Save the decision</Button>
      </>}
    </section>
  )
}
