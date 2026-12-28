import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import App from './App.jsx'
import { phone } from './phone.js'
import './index.css'

// Lets the app open without internet. Browsers allow this only on HTTPS or on the server PC itself. The Android app has its own copy of the screens.
if (import.meta.env.PROD && !phone && 'serviceWorker' in navigator) navigator.serviceWorker.register('./sw.js').catch(() => {})

createRoot(document.getElementById('root')).render(<StrictMode><App /></StrictMode>)
