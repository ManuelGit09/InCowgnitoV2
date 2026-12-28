// Keeps the app's own files on the phone. Records and photos are handled by store.jsx, not here.
const CACHE = 'incowgnito-__VERSION__'
const FILES = ['__FILES__']

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(FILES.map((f) => new Request(f, { cache: 'reload' })))).then(() => self.skipWaiting()))
})
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys()
    .then((keys) => Promise.all(keys.filter((k) => k.startsWith('incowgnito-') && k !== CACHE).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()))
})
self.addEventListener('fetch', (e) => {
  const { request } = e
  if (request.method !== 'GET' || !request.url.startsWith(self.registration.scope)) return // the API and website go to the server
  // The page itself: the newest copy when online, the kept copy when not. Other files never change under the same name.
  if (request.mode === 'navigate') e.respondWith(fetch(request).catch(() => caches.match('./')))
  else e.respondWith(caches.match(request, { ignoreSearch: true }).then((kept) => kept ?? fetch(request)))
})
