import { useEffect, useState } from 'react'

const SURE = 0.3
const SURE_SMALL = 0.12 // a small animal is harder to see
/** 'near', 'far' or null. The sides of the animal are given as parts of the picture, from 0 to 1. */
export function distanceOf({ sure, left, right, top, bottom }) {
  const edge = 0.02
  const [wide, tall] = [right - left, bottom - top]
  const cut = [left < edge, right > 1 - edge, top < edge, bottom > 1 - edge].filter(Boolean).length
  const size = Math.max(wide, tall)
  if (sure >= SURE && (size > 0.97 || (cut && size > 0.9) || cut > 2)) return 'near'
  if (sure >= SURE_SMALL && !cut && size < 0.5) return 'far'
  return null // good, or no animal seen
}

/** Tells if the live camera is too far or too near. Any animal of any breed is fine. If it cannot run, there is simply no hint. */
export function useDistance(video, live) {
  const [hint, setHint] = useState(null)
  useEffect(() => {
    if (!live || typeof OffscreenCanvas === 'undefined') return
    let timer, last = null
    const worker = new Worker(new URL('./distance.worker.js', import.meta.url), { type: 'module' })
    const look = async () => {
      const v = video.current
      if (document.visibilityState !== 'visible' || !v?.videoWidth) { timer = setTimeout(look, 500); return }
      // Only the part of the picture that the person sees
      const k = Math.min(v.videoWidth / v.clientWidth, v.videoHeight / v.clientHeight)
      const [w, h] = [v.clientWidth * k, v.clientHeight * k]
      try {
        const picture = await createImageBitmap(v, (v.videoWidth - w) / 2, (v.videoHeight - h) / 2, w, h, { resizeWidth: Math.round((320 * w) / Math.max(w, h)), resizeHeight: Math.round((320 * h) / Math.max(w, h)) })
        worker.postMessage({ picture }, [picture])
      } catch { timer = setTimeout(look, 1000) }
    }
    worker.onmessage = ({ data }) => {
      if (data.failed) return setHint(null)
      if (!data.ready) {
        // Two answers in a row must agree, so the hint does not blink.
        const now = distanceOf(data)
        if (now === last) setHint(now)
        last = now
      }
      timer = setTimeout(look, 400)
    }
    worker.onerror = () => setHint(null)
    worker.postMessage({ model: new URL('animal-outline.onnx', document.baseURI).href })
    return () => { clearTimeout(timer); worker.terminate(); setHint(null) }
  }, [video, live])
  return hint
}
