import Screen from '../components/Screen.jsx'
import Button from '../components/Button.jsx'
import { Heading, TopBar } from '../components/Heading.jsx'
import { InfoCard, Notice } from '../components/Cards.jsx'
import { Switch } from '../components/Extra.jsx'
import { useAppUpdate } from '../components/AppUpdate.jsx'
import { phone } from '../phone.js'
import { useStore } from '../store.jsx'

/** Only in the Android app: automatic updates on or off, and updating by hand */
export default function AppUpdate() {
  const { online, me } = useStore()
  const { auto, quiet, newest, here, waits, percent, problem, start } = useAppUpdate()
  const busy = percent !== undefined && percent < 100
  return (
    <Screen>
      <TopBar label={me ? 'Account' : 'Log in'} to={me ? '/account' : '/login'} />
      <Heading eyebrow="This phone" title="App updates">{newest ? 'A new version is ready.' : 'You have the newest version.'}</Heading>
      <InfoCard rows={[['Installed version', phone.version], ...(newest ? [['New version', newest]] : [])]} />
      <Switch label="Automatic update" on={auto} onChange={(on) => phone.setAutoUpdate(on)}>
        {quiet ? 'New versions are downloaded while the app is open, and installed after you close it. If your phone stops closed apps, you press Install.' : 'New versions are downloaded by themselves. Then you press Install.'}
      </Switch>
      {!auto && <Notice icon="lock" title="Your phone asks once">When you turn this on, allow InCOWgnito to install apps, then go back. If it stays off, you get a reminder for each new version.</Notice>}
      {waits && <Notice icon="clock" title="It is downloading by itself">Keep the app open and online for a moment.</Notice>}
      {here && percent === undefined && <Notice icon="check" title="The new version is downloaded">{auto && quiet ? 'It installs after you close the app, or press Install now.' : 'Press Install now.'}</Notice>}
      {problem && <Notice tone="warning" icon="warning" title="Not updated">{problem}</Notice>}
      {percent === 100 && <Notice icon="download" title="Press Update or Install when the phone asks">The app closes during the update. Your saved registrations stay on this phone.</Notice>}
      {newest > 0 && <Button icon="download" className="w-full disabled:opacity-50" disabled={busy || (!online && !here)} onClick={start}>{busy ? `Downloading ${percent}%` : here ? 'Install now' : 'Update now'}</Button>}
      {newest > 0 && !online && !here && <p className="type-small text-muted">Updating needs a connection.</p>}
    </Screen>
  )
}
