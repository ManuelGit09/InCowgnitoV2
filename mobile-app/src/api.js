// Talks to the website's server and keeps the last copy on the phone.

import { phone } from './phone.js'

/** Address of the website. The built app sits in the website's "app" folder. The Android app keeps the address the user gave. */
export const SITE = phone ? phone.server() : (import.meta.env.DEV ? `http://${location.hostname}/incowgnito/` : new URL('../', location.href.split('#')[0]).href)

export class NoConnection extends Error {
  constructor() { super('Cannot reach the server') }
}

export async function call(token, action, body = {}, seconds = 25) {
  const stop = new AbortController()
  const timer = setTimeout(() => stop.abort(), seconds * 1000)
  let answer
  if (!phone && sessionStorage.getItem('web') === '1') body = { ...body, web: true } // for the action history: done on the website
  try {
    if (phone) answer = await phone.ask(`${SITE}api/`, token, { action, ...body }, seconds)
    else answer = await (await fetch(`${SITE}api/`, {
      method: 'POST', signal: stop.signal, credentials: action === 'website_session' ? 'same-origin' : 'omit',
      headers: { 'Content-Type': 'application/json', ...(token && { 'X-App-Token': token }) }, body: JSON.stringify({ action, ...body }),
    })).json()
  } catch { throw new NoConnection() } finally { clearTimeout(timer) }
  if (!answer.ok) throw Object.assign(new Error(answer.error), { login: answer.login })
  return answer
}

// ---- Storage on the phone. IndexedDB, because photos are too large for localStorage. ----
let opening
const open = () => (opening ??= new Promise((resolve, reject) => {
  const request = indexedDB.open('incowgnito', 1)
  request.onupgradeneeded = () => request.result.createObjectStore('kept')
  request.onsuccess = () => resolve(request.result)
  request.onerror = () => reject(request.error)
}))
const run = async (mode, work) => {
  const db = await open()
  return new Promise((resolve, reject) => {
    const tx = db.transaction('kept', mode)
    const request = work(tx.objectStore('kept'))
    tx.oncomplete = () => resolve(request.result)
    tx.onerror = tx.onabort = () => reject(tx.error)
  })
}
export const kept = {
  get: (key) => run('readonly', (s) => s.get(key)),
  set: (key, value) => run('readwrite', (s) => s.put(value, key)),
}

// ---- Photos ----
/** Makes a photo small enough to send and to keep: longest side 1280px, JPEG */
export function shrink(source, width, height, max = 1280) {
  const scale = Math.min(1, max / Math.max(width, height))
  const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(width * scale), height: Math.round(height * scale) })
  const pen = canvas.getContext('2d')
  pen.fillStyle = '#fff'
  pen.fillRect(0, 0, canvas.width, canvas.height)
  pen.drawImage(source, 0, 0, canvas.width, canvas.height)
  return canvas.toDataURL('image/jpeg', 0.84)
}
export const readFile = (file) => new Promise((resolve, reject) => {
  const reader = new FileReader()
  reader.onload = () => resolve(reader.result)
  reader.onerror = () => reject(new Error('Cannot read this file'))
  reader.readAsDataURL(file)
})
export async function photoFrom(file, max) {
  const url = URL.createObjectURL(file)
  try {
    const image = new Image()
    image.src = url
    await image.decode()
    return shrink(image, image.naturalWidth, image.naturalHeight, max)
  } catch { throw new Error('Choose a JPG or PNG photo') } finally { URL.revokeObjectURL(url) }
}
