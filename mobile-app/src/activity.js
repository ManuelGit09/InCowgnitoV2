import { dateOf, isRegistered, today } from './store.jsx'

/** "Today, 8:42 AM", "Yesterday" or "22 Dec 2026" */
export const when = (ms) => {
  const day = dateOf(ms)
  if (day === today()) return `Today, ${new Date(ms).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })}`
  return day === dateOf(Date.now() - 864e5) ? 'Yesterday' : day
}

/** What really happened to these cows and transfers, newest first */
export function activityOf(cows, transfers) {
  const list = cows.flatMap((c) => [
    c.at && { at: c.at, icon: 'cow', title: c.sync ? 'Cow saved on this phone' : 'Cow registered', cow: c.id, to: `/cows/${c.id}` },
    c.decidedAt && { at: c.decidedAt, icon: isRegistered(c) ? 'check' : 'close', ok: isRegistered(c), decision: true, cow: c.id, to: `/cows/${c.id}`,
      title: isRegistered(c) ? 'Registration approved' : c.status === 'Rejected' ? 'Registration rejected' : 'Correction needed' },
  ]).concat(transfers.map((t) => ({ at: t.decidedAt ?? t.at, icon: 'transfer', cow: t.cow, to: `/transfers/${t.id}`, decision: Boolean(t.decidedAt),
    title: { Completed: 'Ownership transfer completed', Rejected: 'Ownership transfer rejected', Cancelled: 'Ownership transfer cancelled' }[t.status] ?? 'Ownership transfer requested' })))
  return list.filter(Boolean).sort((a, b) => b.at - a.at)
}
