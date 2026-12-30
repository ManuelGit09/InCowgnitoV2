import { useMemo, useState } from 'react'
import Screen from '../components/Screen.jsx'
import { Heading, SectionTitle, TopBar } from '../components/Heading.jsx'
import { ListRow } from '../components/Cards.jsx'
import { ChipPicker, Empty } from '../components/Extra.jsx'
import TrendChart, { ShareBars } from '../components/TrendChart.jsx'
import { lengthOf, PERIODS, trendsOf } from '../trends.js'
import { homeOf, useStore } from '../store.jsx'

const Card = ({ title, about, children }) => (
  <section className="web-cell flex shrink-0 flex-col gap-10 rounded-15 bg-white px-14 py-14 outline-card">
    <div className="flex flex-col gap-4"><h2 className="type-strong">{title}</h2>{about && <p className="type-small text-muted">{about}</p>}</div>
    {children}
  </section>
)
const Figures = ({ items }) => (
  <div className="shrink-0"><dl className="grid grid-cols-2 gap-10 md:grid-cols-4">
    {items.map(([label, value, note]) => (
      <div key={label} className="flex flex-col gap-4 rounded-13 bg-white px-13 py-12 outline-card">
        <dt className="type-small font-medium text-muted">{label}</dt>
        <dd className="text-[23px] leading-28 font-bold text-maroon">{value}</dd>
        <dd className="type-small text-muted">{note}</dd>
      </div>
    ))}
  </dl></div>
)
const cowsText = (n) => `${n} ${n === 1 ? 'cow' : 'cows'}`

/** Monitoring for Market Officials: how many cows come in, what is decided, and what is registered now */
export default function Trends() {
  const { cows, refusals, transfers, me } = useStore()
  const [period, setPeriod] = useState('30 days')
  const [table, setTable] = useState(false)
  const t = useMemo(() => trendsOf({ cows: cows.filter((c) => !c.sync), refusals, transfers }, period), [cows, refusals, transfers, period])
  const last = PERIODS[period] ? `last ${period}` : 'last 12 months'
  const more = t.received - t.before
  const change = !t.before ? `None in the ${period} before` : more ? `${Math.abs(more)} ${more > 0 ? 'more' : 'fewer'} than the ${period} before` : `Same as the ${period} before`
  const filled = t.points.filter((p) => p.received || p.approved || p.refused)
  return (
    <Screen nav="home" wide>
      <TopBar label="Home" to={homeOf(me.role)} />
      <Heading eyebrow="Monitoring" title="Trends and charts">Registrations, decisions and the cattle that are registered now.</Heading>
      <ChipPicker label="Period" options={Object.keys(PERIODS)} value={period} onChange={setPeriod} />

      <SectionTitle>In the {last}</SectionTitle>
      <Figures items={[
        ['Registrations received', t.received, change],
        ['Approved', t.approved, 'Now registered'],
        ['Rejected', t.rejected, 'By a Market Official'],
        ['Refused', t.doubles, 'Already registered'],
      ]} />
      <div className="grid shrink-0 gap-14 lg:grid-cols-2">
      <Card title="Registration trend" about={`Registrations received for each ${PERIODS[period] ? 'day' : 'month'}`}>
        <TrendChart key={period} points={t.points} of="received" about="Registration trend" say={(p) => `${p.received} received, ${p.approved} approved, ${p.refused} rejected`} />
      </Card>
      <Card title="Total registered cattle" about="Cows registered now, counted from the day they were approved">
        <TrendChart key={period} line points={t.points} of="total" about="Total registered cattle" say={(p) => `${cowsText(p.total)} registered, ${p.approved} new`} />
      </Card>
      </div>
      <button type="button" aria-expanded={table} onClick={() => setTable(!table)} className="h-48 shrink-0 self-start text-left text-[13px] font-semibold text-maroon underline underline-offset-2">{table ? 'Hide the table' : 'Show the numbers as a table'}</button>
      {table && (filled.length
        ? <div className="shrink-0 overflow-x-auto rounded-15 bg-white px-13 py-5 outline-card">
          <table className="w-full text-right text-[13px] leading-16 tabular-nums">
            <thead><tr className="border-b border-line text-muted">{[PERIODS[period] ? 'Day' : 'Month', 'Received', 'Approved', 'Rejected', 'Total'].map((h, i) => <th key={h} scope="col" className={`py-10 font-medium ${i ? 'pl-8' : 'text-left'}`}>{h}</th>)}</tr></thead>
            <tbody>{filled.map((p) => <tr key={p.name} className="border-b border-line last:border-0"><th scope="row" className="py-10 text-left font-medium">{p.name}</th>{[p.received, p.approved, p.refused, p.total].map((n, i) => <td key={i} className="py-10 pl-8">{n}</td>)}</tr>)}</tbody>
          </table>
        </div>
        : <Empty icon="clock" title="No registrations in this time">Choose a longer period.</Empty>)}
      <Figures items={[
        ['Waiting now', t.waiting, t.late ? `${t.late} longer than 48 hours` : 'None longer than 48 hours'],
        ['Needs correction now', t.correction, 'Sent back to the owner'],
        ['Time to decide', lengthOf(t.decisionTime), 'Average, from sending to decision'],
        ['Ownership transfers', t.transferred, `Completed in the ${last}`],
      ]} />

      <SectionTitle aside={<span className="type-small font-semibold text-maroon">{cowsText(t.registered)}</span>}>Registered cattle now</SectionTitle>
      <Card title="Active and inactive" about="Both are registered and counted. An inactive cow cannot be sold or transferred.">
        <ShareBars rows={[['Active', t.active], ['Inactive', t.registered - t.active]]} empty="No registered cattle yet." />
      </Card>
      <Card title="Breed"><ShareBars rows={t.breeds} /></Card>
      <Card title="Gender"><ShareBars rows={t.genders} /></Card>
      <Card title="Purpose"><ShareBars rows={t.purposes} /></Card>
      <Card title="Barangays with the most cattle" about="From the address of the owner">
        <ShareBars rows={t.places.length > 6 ? [...t.places.slice(0, 5), ['All others', t.places.slice(5).reduce((n, p) => n + p[1], 0)]] : t.places} />
      </Card>
      <ListRow icon="pin" title="Open the cattle map" to="/registry/map">All barangays of Padre Garcia</ListRow>
    </Screen>
  )
}
