import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import { Heading, TopBar } from '../components/Heading.jsx'
import { Field } from '../components/Field.jsx'
import { Notice } from '../components/Cards.jsx'
import { useToast } from '../components/Toast.jsx'
import { phone } from '../phone.js'

/** "192.168.1.30" becomes "http://192.168.1.30/incowgnito/" */
function addressOf(text) {
  try {
    const url = new URL(/^https?:\/\//i.test(text.trim()) ? text.trim() : `http://${text.trim()}`)
    const folder = url.pathname.replace(/[^/]*\.php$/, '').replace(/\/?$/, '/')
    return `${url.origin}${folder === '/' ? '/incowgnito/' : folder}`
  } catch { return null }
}

/** Android app only: which office server this phone uses */
export default function Connect() {
  const toast = useToast()
  const [params] = useSearchParams()
  const [text, setText] = useState(params.get('server') ?? phone.server())
  const [busy, setBusy] = useState(false)
  const connect = async () => {
    const address = addressOf(text)
    if (!text.trim() || !address) return toast('Type the address of the office server')
    setBusy(true)
    try {
      // Without a log-in, our server answers "Please log in again".
      const answer = await phone.ask(`${address}api/`, '', { action: 'state' }, 12)
      if (!answer?.login) throw new Error()
      phone.setServer(address)
    } catch {
      setBusy(false)
      toast('No InCOWgnito server answered. Check the address and the Wi-Fi')
    }
  }
  return (
    <Screen actions={<Button icon="check" className="w-full disabled:opacity-50" disabled={busy} onClick={connect}>{busy ? 'Connecting…' : 'Connect'}</Button>}>
      {phone.server() ? <TopBar label="Log in" to="/login" /> : <div className="h-20" />}
      <Heading eyebrow="Office server" title="Connect the app">Do this once. The app keeps the address.</Heading>
      <Field label="Address" icon="pin" inputMode="url" autoCapitalize="none" autoComplete="off" placeholder="192.168.1.30" value={text} onChange={(e) => setText(e.target.value)} />
      <Notice icon="shield" title="Where do I find it?">On the download page of the app, or at the bottom of the InCOWgnito window on the server PC. Use only the address the office gave you.</Notice>
    </Screen>
  )
}
