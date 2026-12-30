import { dateOf } from './store.jsx'

const timeOf = (ms) => new Date(ms).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })

/** What happened in one transfer, in the words of the person who reads it */
function eventsOf(t, me) {
  const seller = t.fromId === me.id
  const event = (at, text, last) => ({ key: `${t.id}-${last ? 2 : 1}`, transfer: t, at, text, day: dateOf(at), time: timeOf(at) })
  const news = {
    'Waiting for official': `${seller ? t.to : 'You'} accepted ${t.cow}. A Market Official decides next.`,
    Completed: `A Market Official approved the transfer. ${seller ? `${t.to} is` : 'You are'} now the owner of ${t.cow}.`,
    Rejected: t.decidedBy ? `A Market Official rejected the transfer of ${t.cow}.` : `${seller ? t.to : 'You'} declined ${t.cow}.`,
    Cancelled: `${seller ? 'You' : t.from} cancelled the transfer of ${t.cow}.`,
  }[t.status]
  const first = event(t.at, seller ? `You asked to transfer ${t.cow} to ${t.to}.` : `${t.from} wants to transfer ${t.cow} to you.`)
  return news && t.decidedAt ? [first, event(t.decidedAt, news, true)] : [first]
}

/** One conversation for each person, newest first: the chat messages, and the ownership transfers between the two. */
export function threadsOf(chats, transfers, me) {
  const all = new Map(chats.map((c) => [c.id, { ...c, unread: c.unread ?? 0, items: c.messages.map((m, i) => ({ ...m, key: `m${m.id ?? i}`, at: m.at < 1e12 ? m.at * 1000 : m.at })) }]))
  for (const t of transfers) {
    if (![t.fromId, t.toId].includes(me.id)) continue
    const [id, name] = t.fromId === me.id ? [t.toId, t.to] : [t.fromId, t.from]
    const thread = all.get(`u${id}`) ?? { id: `u${id}`, withId: id, name, listing: '', unread: 0, messages: [], items: [] }
    all.set(thread.id, { ...thread, items: [...thread.items, ...eventsOf(t, me)], answer: thread.answer || (t.toId === me.id && t.status === 'Waiting for buyer') })
  }
  return [...all.values()].filter((c) => c.items.length)
    .map((c) => ({ ...c, items: c.items.sort((a, b) => a.at - b.at) }))
    .sort((a, b) => b.items.at(-1).at - a.items.at(-1).at)
}
