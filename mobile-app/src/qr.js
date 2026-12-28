import { useEffect, useRef, useState } from 'react'
import jsQR from 'jsqr'

// The QR code holds a website address that ends with the reference number.
export const refIn = (text) => /COW-\d{4}-\d{3,}/i.exec(text ?? '')?.[0].toUpperCase()

const canvas = document.createElement('canvas')
function readFrame(source, width, height) {
  const scale = Math.min(1, 900 / Math.max(width, height))
  canvas.width = Math.round(width * scale)
  canvas.height = Math.round(height * scale)
  const context = canvas.getContext('2d', { willReadFrequently: true })
  context.drawImage(source, 0, 0, canvas.width, canvas.height)
  const { data } = context.getImageData(0, 0, canvas.width, canvas.height)
  return refIn(jsQR(data, canvas.width, canvas.height)?.data)
}

/** Finds a reference number in a photo given as a data URL. */
export async function cowInQr(dataUrl) {
  const image = new Image()
  image.src = dataUrl
  await image.decode()
  return readFrame(image, image.naturalWidth, image.naturalHeight)
}

/** Reads QR codes from the live camera. `live` is false when the phone does not allow it. */
export function useQrCamera(video, found, toast) {
  const [live, setLive] = useState(false)
  const track = useRef(null)
  const lit = useRef(false)
  useEffect(() => {
    let stream, timer, over = false
    navigator.mediaDevices?.getUserMedia({ video: { facingMode: 'environment' } }).then((s) => {
      stream = s
      if (over) return s.getTracks().forEach((t) => t.stop())
      track.current = s.getVideoTracks()[0]
      video.current.srcObject = s
      setLive(true)
      timer = setInterval(() => {
        const v = video.current
        if (!v?.videoWidth) return
        const id = readFrame(v, v.videoWidth, v.videoHeight)
        if (id) { clearInterval(timer); found(id) }
      }, 300)
    }).catch(() => {})
    return () => { over = true; clearInterval(timer); stream?.getTracks().forEach((t) => t.stop()) }
  }, [video, found])
  const flash = async () => {
    try {
      await track.current.applyConstraints({ advanced: [{ torch: !lit.current }] })
      lit.current = !lit.current
    } catch { toast('This phone does not allow the flash here') }
  }
  return { live, flash }
}
