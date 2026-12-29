// Keeps the app's own files on the phone. Records and photos are handled by store.jsx, not here.
const CACHE = 'incowgnito-fd06a939b811'
const FILES = ["./","assets/index-CRAAQlir.js","photo-check.js","assets/coat-DVrN-e63.js","assets/DejaVuSans-BXlwWDMV.woff","assets/DejaVuSans-Bold-DqbtRq-T.woff","assets/certificate-logo-EjmHRznZ.png","assets/distance.worker-C_3JvJWM.js","assets/index-2pdhx49m.css","assets/inter-cyrillic-ext-wght-italic-Cc7baCm1.woff2","assets/inter-cyrillic-ext-wght-normal-BG0jYTdU.woff2","assets/inter-cyrillic-wght-italic-mDXhCBEt.woff2","assets/inter-cyrillic-wght-normal-D0yUc97B.woff2","assets/inter-extra-wght-italic-DAPMIQy-.woff2","assets/inter-extra-wght-normal-DV7v7bcN.woff2","assets/inter-greek-ext-wght-italic-BQKhN9g2.woff2","assets/inter-greek-ext-wght-normal-C3crNfvN.woff2","assets/inter-greek-wght-italic-BQGJdLSx.woff2","assets/inter-greek-wght-normal-BtSaepdR.woff2","assets/inter-latin-ext-wght-italic-FDrgel8H.woff2","assets/inter-latin-ext-wght-normal-DZcvxkTI.woff2","assets/inter-latin-wght-italic-C5b3CUAL.woff2","assets/inter-latin-wght-normal-CYcOjjCb.woff2","assets/inter-vietnamese-wght-italic--uwJVvsL.woff2","assets/inter-vietnamese-wght-normal-BnELliOh.woff2","assets/login-farm-eu37yaSF.webp","assets/ort-wasm-simd-threaded-qh98TCA_.wasm","animal-outline.onnx","cow-photo.onnx","favicon.svg","icon-192.png","icon-512.png","icon-maskable.png","manifest.json","places/index.json","places/0401000000.json","places/map/0401000000.json","places/map/0401000000-towns.json"]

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
