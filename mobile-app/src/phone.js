// The Android app opens these same screens inside a small program (mobile-app/android).
// That program gives the screens what a browser page cannot do. In a normal browser, `phone` is null.
const native = window.InCOWgnitoPhone
const waiting = new Map()
let count = 0

/** The Android program answers here. text is null when the server could not be reached. */
window.phoneAnswer = (id, text) => { waiting.get(id)?.(text); waiting.delete(id) }

/** Photos of the server come through the app itself, because a secure page cannot open http addresses. */
const throughApp = (text) => text.replaceAll(`${native.server()}uploads/`, `${location.origin}/site/uploads/`)

export const phone = native ? {
  server: () => native.server(),
  version: native.version(),
  setServer: (address) => { native.setServer(address); location.replace(`${location.pathname}#/login`); location.reload() },
  ask: (url, token, body, seconds) => new Promise((resolve, reject) => {
    const id = ++count
    waiting.set(id, (text) => { try { resolve(JSON.parse(native.server() ? throughApp(text) : text)) } catch (e) { reject(e) } })
    native.ask(id, url, token ?? '', JSON.stringify(body), seconds)
  }),
  print: (title) => native.print(title),
  save: (name, text) => native.save(name, text),
  open: (address) => native.open(address),
  /** { auto, quiet: this phone can install without asking, tap: the version that still needs the person, ready: the version that is downloaded }. Changes come as the event "app-update". */
  updateState: () => JSON.parse(native.updateState()),
  setAutoUpdate: (on) => native.setAutoUpdate(on),
  update: (version) => native.update(version),
  prepare: (version) => native.prepare(version),
  /** An empty token stops the notifications. lastNotice, lastChat: the newest news and chat message the app already has. */
  watch: (token, ids, checking, lastNotice, lastChat) => native.watch(token, ids, checking, lastNotice, lastChat),
} : null

/** Prints the page, or saves it as a PDF. The title becomes the name of the file. */
export function printPage(title) {
  if (phone) return phone.print(title)
  const old = document.title
  document.title = title
  window.addEventListener('afterprint', () => { document.title = old }, { once: true })
  window.print()
}
