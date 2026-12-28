# InCOWgnito app

The app uses the same accounts, cows, photos and AI as the website. It has no data of its own.

## Open it
1. Open InCOWgnito on the desktop (or `start_apis.bat`). It starts the website, the database and the AI.
2. Once only: `C:\xampp\php\php.exe database\migrate.php` (adds what the app needs; keeps existing records).
3. Without the AI, breed and gender stay "to be checked".
4. Open http://localhost/incowgnito/app/. A phone on the same Wi-Fi uses the PC's address instead of `localhost`.

## Change it
Run `npm.cmd install` once, edit `src`, then `npm.cmd run build`. The result goes to `../app`.
`npm.cmd run dev` shows changes at once.

## Where things are
- `src/api.js`: talks to `../api/index.php`; storage on the phone
- `src/store.jsx`: log-in, waiting registrations, automatic sync every 20 seconds, or 5 seconds while the server PC is checking a cow
- `src/components/ReadyNotice.jsx`: tells officials that a cow is ready to approve. `android/.../ReadyCheck.java` does this while the app is closed
- `src/screens`: the pages
- `../api/lib.php`: the rules. The server checks every request again.

Set `SITE_URL` on the server when the website has a real address, because it is printed in the QR codes.

## Camera distance guide
`public/animal-size.onnx` is made from `yolov8n-seg.pt`. It measures only how large an animal is in the picture. It does not identify the cow.

## Android app
`python mobile-app/android/build.py` puts the newest build in `download/InCOWgnito.apk`. Run it after every `npm.cmd run build`, so phones get the same screens.
The signing key is in `C:\xampp\incowgnito_app_key`. Keep a private copy: without it, phones cannot update the app they have.
