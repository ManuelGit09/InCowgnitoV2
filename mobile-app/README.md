# InCOWgnito app

The app uses the same accounts, cows, photos and AI as the website. It has no data of its own.

## Open it
1. Open InCOWgnito on the desktop (or `start_apis.bat`). It starts the website, the database and the AI.
2. Once, and again after each update of the project: `C:\xampp\php\php.exe database\migrate.php` (adds what the app needs; keeps existing records).
3. Without the AI, breed and gender stay "to be checked".
4. Open http://localhost/incowgnito/app/. A phone on the same Wi-Fi uses the PC's address instead of `localhost`.

## Change it
Run `npm.cmd install` once, edit `src`, then `npm.cmd run build`. The result goes to `../app`.
`npm.cmd run dev` shows changes at once.

## Where things are
- `src/api.js`: talks to `../api/index.php`; storage on the phone
- `src/store.jsx`: log-in, waiting registrations, automatic sync every 20 seconds, or 5 seconds while the server PC is checking a cow
- `src/components/ReadyNotice.jsx`: tells officials that a cow is ready to approve. `android/.../ReadyCheck.java` does this while the app is closed
- `src/screens`: the pages. `Notices.jsx` has the notifications, the action history, the messages to owners and the contact of an owner
- `src/screens/Chats.jsx`: Messages of farmers. `src/chats.js` puts the chat and the transfers of two people in one conversation. The server part is `../api/chat.php`
- `../api/password.php`: forgotten passwords. It sends the link at once. `../reset-password.php` is the page the link opens
- `../api/notify.php`: tells owners and officials, and writes the action history. A new action on the server must call `logAction`
- `../api/mail.php`: sends waiting emails through Gmail. `worker.php` calls it
- `src/screens/CowMap.jsx` and `src/components/CattleMap.jsx`: the Cattle map. `src/components/AddressFields.jsx`: the permanent address. The website uses `../js/address.js` and `../api/places.php`
- `public/places`: provinces, municipalities, barangays and their borders, made by `../database/places.py`. Borders: NAMRIA and PSA, through OCHA (CC BY-IGO). Keep this credit on the map
- `../api/lib.php`: the rules. The server checks every request again.

Set `SITE_URL` on the server when the website has a real address, because it is printed in the QR codes.

## Photo check on the phone
- `src/distance.worker.js` runs the models, also without internet. Breed, sex and description are found only by the server PC.
- `src/distance.js`: too far or too near, for the live camera.
- `src/components/Website.jsx`: the same screens as website pages, with the menu and banner of the Overview. Used when a screen is opened from the website (`?web=1`) on a computer. Its menu must stay the same as `$menu` and `$app_pages` in `dashboard.php`.
- `src/photoCheck.js`: is it a cow, and which side, before a photo is sent. The website uses the same check: `src/website.js` is built as `app/photo-check.js`.
- `src/coat.js`: do the four photos show one cow? It compares coat groups and refuses only clear differences. The server compares the descriptions too (`mixedPhotos` in `../api/lib.php`).
- `../cow_marks.py` finds brands and the white forehead mark, `../coat.py` places them on the drawing, and `seenOnCow` in `../api/lib.php` writes the description.
- `public/animal-outline.onnx` is made from `yolov8n-seg.pt`. `public/cow-photo.onnx` is made from `detector.pt` and `sides.pt`, plus a small extra step that tells front from back (trained on 72 public photos from Wikimedia Commons). If those two change, make the ONNX file again.

## Android app
`python mobile-app/android/build.py` puts the newest build in `download/InCOWgnito.apk`. Run it after every `npm.cmd run build`, so phones get the same screens.
Phones then get the new version (`Update.java`, `src/screens/AppUpdate.jsx`): by itself when automatic update is on, otherwise with a reminder. So test a build before you put it there.
The signing key is in `C:\xampp\incowgnito_app_key`. Keep a private copy: without it, phones cannot update the app they have.
