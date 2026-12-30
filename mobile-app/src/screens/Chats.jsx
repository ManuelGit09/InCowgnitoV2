import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, Navigate, useNavigate, useParams } from 'react-router-dom'
import Screen, { gutter } from '../components/Screen.jsx'
import { Eyebrow, Heading, IconButton, TopBar } from '../components/Heading.jsx'
import { Count, StatusTag } from '../components/Chip.jsx'
import { SearchField } from '../components/Field.jsx'
import { Empty } from '../components/Extra.jsx'
import Icon from '../components/Icon.jsx'
import { Avatar, CowPhoto } from '../components/Photo.jsx'
import { useToast } from '../components/Toast.jsx'
import { useWebsite } from '../components/Website.jsx'
import { threadsOf } from '../chats.js'
import { when } from '../activity.js'
import { peso, today, useStore } from '../store.jsx'

function useThreads() {
  const { chats, transfers, me } = useStore()
  return useMemo(() => threadsOf(chats, transfers, me), [chats, transfers, me])
}

/** Opens the messages. Shows how many are new. */
export function MessagesButton() {
  const { unreadChats } = useStore()
  const navigate = useNavigate()
  return (
    <span className="relative">
      <IconButton icon="message" label="Messages" onClick={() => navigate('/chats')} />
      <Count n={unreadChats} label="new messages" className="pointer-events-none absolute -top-5 -right-5 bg-maroon" />
    </span>
  )
}

function ThreadRow({ thread: { id, name, unread, answer, items } }) {
  const last = items.at(-1)
  return (
    <Link to={`/chats/${id}`} className="web-cell flex min-h-72 w-full shrink-0 items-center gap-11 rounded-15 bg-white px-12 py-10 text-left outline-card">
      <Avatar user={{ name }} size={48} />
      <span className="flex min-w-0 flex-1 flex-col gap-5">
        <span className="flex items-center justify-between gap-10">
          <span className="type-strong truncate">{name}</span>
          <time className={`type-small shrink-0 tabular-nums ${unread ? 'font-bold text-maroon' : 'text-muted'}`}>{last.day === today() ? last.time : when(last.at)}</time>
        </span>
        <span className="flex items-center gap-8">
          {last.transfer && <Icon name="transfer" size={14} className="shrink-0 text-maroon" />}
          <span className={`type-small min-w-0 flex-1 truncate ${unread ? 'font-bold text-ink' : 'text-muted'}`}>{last.own ? `You: ${last.text}` : last.text}</span>
          {answer && <StatusTag tone="warn">Needs your answer</StatusTag>}
          <Count n={unread} label="new" />
        </span>
      </span>
    </Link>
  )
}

/** All conversations of a farmer */
export function Chats() {
  const web = useWebsite()
  const threads = useThreads()
  const [search, setSearch] = useState('')
  const found = threads.filter((t) => t.name.toLowerCase().includes(search.trim().toLowerCase()))
  return (
    <Screen nav="market">
      <TopBar />
      <Heading eyebrow="Buyers and sellers" title="Messages">{web ? 'Marketplace chats and ownership transfers, one conversation for each person.' : 'Marketplace chats and ownership transfers. You can also read them offline.'}</Heading>
      {threads.length > 4 && <SearchField label="Search a person" value={search} onChange={setSearch} />}
      {found.map((t) => <ThreadRow key={t.id} thread={t} />)}
      {!threads.length && <Empty icon="message" title="No messages yet">Open a listing in the Marketplace and choose Message seller. Ownership transfers also appear here.</Empty>}
      {threads.length > 0 && !found.length && <Empty icon="search" title="Nobody found">Check the name.</Empty>}
    </Screen>
  )
}

function TransferCard({ item: { transfer: t, text, time }, chat }) {
  const { me } = useStore()
  const answer = t.status === 'Waiting for buyer' && t.toId === me.id
  return (
    <Link to={`/transfers/${t.id}`} state={{ chat }} className="flex w-full max-w-400 shrink-0 flex-col gap-6 self-center justify-self-center rounded-15 bg-white px-14 py-12 outline-card">
      <span className="flex items-center gap-8 text-[12px] leading-15 font-semibold text-maroon"><Icon name="transfer" size={16} />Ownership transfer<time className="ml-auto font-medium text-muted">{time}</time></span>
      <span className="type-body text-ink">{text.split(/(COW-[\d-]+\d)/).map((part, i) => (i % 2 ? <span key={part} className="whitespace-nowrap">{part}</span> : part))}</span>
      <span className="flex items-center gap-4 text-[13px] leading-16 font-semibold text-maroon">{answer ? 'Accept or decline' : 'View transfer'}<Icon name="chevronRight" size={16} /></span>
    </Link>
  )
}

function Bubble({ item: { own, text, time }, seen }) {
  return (
    <div className={`w-fit max-w-[79.2%] min-w-100 rounded-16 px-12 pt-12 pb-13 ${own ? 'justify-self-end self-end bg-maroon text-white' : 'bg-blush'}`}>
      <p className="type-body break-words whitespace-pre-wrap">{text}</p>
      <p className={`mt-4 text-[10px] leading-12 font-medium ${own ? 'text-blush' : 'text-muted'}`}><time>{time}</time>{seen && ` · ${seen}`}</p>
    </div>
  )
}

/** Conversation with one person. Opened from Messages, or from a listing for the first message to its seller. */
export function Conversation() {
  const { id, chatId } = useParams()
  const web = useWebsite() // there the frame shows the name and the back link
  const { listings, online, act, refresh } = useStore()
  const threads = useThreads()
  const toast = useToast()
  const end = useRef(null)
  const [text, setText] = useState('')
  const [sending, setSending] = useState(false)
  const asked = id && listings.find((l) => l.id === id)
  const thread = threads.find((t) => (id ? t.withId === asked?.sellerId : t.id === chatId))
  const listing = asked || listings.find((l) => l.id === thread?.listing)
  const items = thread?.items ?? []
  const key = thread?.id
  const newest = thread?.unread ? thread.messages.filter((m) => !m.own).at(-1)?.id : 0

  useEffect(() => { end.current?.scrollIntoView({ block: 'end' }) }, [items.length])
  useEffect(() => { if (newest && online) act('chat_read', { chat: key, until: newest }) }, [newest, key, online, act])
  // Answers appear quickly while the conversation is open.
  useEffect(() => {
    if (!online) return
    const timer = setInterval(() => { if (document.visibilityState === 'visible') refresh() }, 5000)
    return () => clearInterval(timer)
  }, [online, refresh])

  if (!thread && !asked) return <Navigate to="/chats" replace />
  const name = thread?.name ?? asked.seller
  const lastOwn = items.filter((m) => m.own).at(-1)
  const manyCows = new Set(items.map((m) => m.about).filter(Boolean)).size > 1
  let about = ''
  const bar = <TopBar label={name} from={id ? 'Listing' : 'Messages'} to={id ? `/market/${id}` : '/chats'} />
  const send = async (e) => {
    e.preventDefault()
    if (!text.trim() || sending) return
    if (!online) return toast('Sending messages needs internet')
    setSending(true)
    if (await act('chat_send', { ...(asked ? { listing: id } : { chat: key }), text: text.trim() })) setText('')
    setSending(false)
  }
  return (
    <Screen header={<div className={`${gutter} pt-12 pb-10`}>{bar}</div>} top={2} actions={online
      ? (
        <form onSubmit={send} className="flex h-50 flex-1 items-center gap-8">
          <input aria-label="Write a message" placeholder="Write a message…" autoComplete="off" maxLength={2000} value={text} onChange={(e) => setText(e.target.value)} className="h-48 min-w-0 flex-1 rounded-14 bg-white px-13 text-[14px] text-ink outline-card outline-none placeholder:text-muted focus:outline-active" />
          <IconButton icon="arrow" label="Send" type="submit" disabled={sending} />
        </form>
      )
      : <p className="type-small flex-1 py-10 text-center text-muted">Saved chat. You can read it, but sending needs internet.</p>
    }>
      {web && bar}
      {listing && (
        <Link to={`/market/${listing.id}`} className="flex h-71 shrink-0 items-center gap-10 rounded-15 bg-white px-9 text-left outline-card">
          <CowPhoto cow={listing} className="h-53 w-61 shrink-0 rounded-9" />
          <span className="flex flex-col gap-4">
            <span className="text-[15px] leading-18 font-bold">{listing.title}</span>
            <span className="type-small whitespace-pre text-muted">{peso(listing.price)}  ·  {listing.city}</span>
          </span>
        </Link>
      )}
      {items.map((m, i) => {
        const newCow = manyCows && m.about && m.about !== about
        if (m.about) about = m.about
        return [
          m.day !== items[i - 1]?.day && <Eyebrow key={m.day} className="text-center text-maroon-soft">{m.day === today() ? 'Today' : m.day}</Eyebrow>,
          newCow && <p key={`${m.key}-about`} className="type-small text-center text-muted">About: {m.about}</p>,
          m.transfer ? <TransferCard key={m.key} item={m} chat={key} /> : <Bubble key={m.key} item={m} seen={m === lastOwn && (m.read ? 'Seen' : 'Sent')} />,
        ]
      })}
      {!items.length && <p className="type-small text-center text-muted">Write the first message to {name}.</p>}
      <span ref={end} className="scroll-mb-80" />
    </Screen>
  )
}
