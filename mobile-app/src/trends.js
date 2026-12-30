import { isRegistered } from './store.jsx'

// The figures of the page "Trends and charts". Everything comes from the records the phone already has, so it also works offline.
const DAY = 864e5
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
export const PERIODS = { '7 days': 7, '30 days': 30, '12 months': 0 }

/** The days or months of a period, oldest first: { label, name, from, to }. back: 1 gives the same period before it. */
export function bucketsOf(period, back = 0, now = new Date()) {
  const days = PERIODS[period]
  const [y, m, d] = [now.getFullYear(), now.getMonth(), now.getDate()]
  if (!days) {
    return Array.from({ length: 12 }, (_, i) => {
      const at = m - 11 + i - 12 * back
      const from = new Date(y, at, 1)
      return { label: MONTHS[from.getMonth()], name: `${MONTHS[from.getMonth()]} ${from.getFullYear()}`, from: +from, to: +new Date(y, at + 1, 1) }
    })
  }
  return Array.from({ length: days }, (_, i) => {
    const at = d - days + 1 + i - days * back
    const from = new Date(y, m, at)
    const label = `${from.getDate()} ${MONTHS[from.getMonth()]}`
    return { label, name: label, from: +from, to: +new Date(y, m, at + 1) }
  })
}

const between = (at, { from, to }) => at >= from && at < to
const wholeOf = (buckets) => ({ from: buckets[0].from, to: buckets.at(-1).to })
const approvedAt = (c) => c.decidedAt ?? c.at
/** [name, count][], the largest first */
const countBy = (list, name) => Object.entries(list.reduce((all, x) => ({ ...all, [name(x)]: (all[name(x)] ?? 0) + 1 }), {})).sort((a, b) => b[1] - a[1])

/** cows: only what the server has. now is given by tests. */
export function trendsOf({ cows, refusals, transfers }, period, now = new Date()) {
  const buckets = bucketsOf(period, 0, now)
  const whole = wholeOf(buckets)
  const registered = cows.filter(isRegistered)
  const rejected = cows.filter((c) => c.status === 'Rejected')
  const received = cows.filter((c) => between(c.at, whole))
  const decided = [...registered, ...rejected].filter((c) => c.decidedAt && between(c.decidedAt, whole))
  const waiting = cows.filter((c) => c.status === 'Pending review')
  return {
    points: buckets.map((b) => ({
      ...b,
      received: cows.filter((c) => between(c.at, b)).length,
      approved: registered.filter((c) => between(approvedAt(c), b)).length,
      refused: rejected.filter((c) => c.decidedAt && between(c.decidedAt, b)).length,
      total: registered.filter((c) => approvedAt(c) < b.to).length,
    })),
    received: received.length,
    before: cows.filter((c) => between(c.at, wholeOf(bucketsOf(period, 1, now)))).length,
    approved: registered.filter((c) => between(approvedAt(c), whole)).length,
    rejected: rejected.filter((c) => c.decidedAt && between(c.decidedAt, whole)).length,
    doubles: refusals.filter((r) => between(r.at, whole)).length,
    transferred: transfers.filter((t) => t.status === 'Completed' && between(t.decidedAt ?? t.at, whole)).length,
    decisionTime: decided.length ? decided.reduce((sum, c) => sum + Math.max(0, c.decidedAt - c.at), 0) / decided.length : null,
    registered: registered.length,
    active: registered.filter((c) => c.status === 'Active').length,
    waiting: waiting.length,
    late: waiting.filter((c) => +now - c.at > 2 * DAY).length,
    correction: cows.filter((c) => c.status === 'Needs correction').length,
    breeds: countBy(registered, (c) => c.breed || 'Not recorded'),
    genders: countBy(registered, (c) => c.gender || 'Not recorded'),
    purposes: countBy(registered, (c) => c.purpose || 'Not given'),
    places: countBy(registered, (c) => (c.placeCode && c.place ? c.place.split(', ').slice(-3, -1).join(', ') : 'No barangay given')),
  }
}

/** 95 minutes -> "2 hours" */
export function lengthOf(ms) {
  if (ms === null) return 'None yet'
  const [n, unit] = ms < 60 * 6e4 ? [ms / 6e4, 'minute'] : ms < 2 * DAY ? [ms / 36e5, 'hour'] : [ms / DAY, 'day']
  const whole = Math.max(1, Math.round(n))
  return `${whole} ${unit}${whole === 1 ? '' : 's'}`
}

/** A round top line that divides into four whole steps */
export function topOf(most) {
  const step = Math.max(1, most / 4)
  const size = 10 ** Math.floor(Math.log10(step))
  return 4 * size * [1, 2, 5, 10].find((n) => n * size >= step)
}
