import { useRef } from 'react'
import Icon from './Icon.jsx'
import { useStore } from '../store.jsx'

/** Photo of a cow. Without a view it uses the best one. Shows a cow icon when there is no photo. */
export function CowPhoto({ cow, view, alt = '', className = '', style, loading }) {
  const { src } = useStore()
  const p = cow?.photos ?? {}
  const url = view ? p[view] : p.right ?? p.left ?? p.front ?? p.back
  return url
    ? <img src={src(url)} alt={alt} loading={loading} style={style} className={`object-cover ${className}`} />
    : <span role="img" aria-label={alt || 'No photo'} style={style} className={`flex items-center justify-center bg-blush text-maroon-soft ${className}`}><Icon name="cow" size={24} /></span>
}

/** Photo if there is one, otherwise the person's initials */
export function Avatar({ user, size }) {
  const { src } = useStore()
  const box = { width: size, height: size }
  return user.photo
    ? <img src={src(user.photo)} alt="" style={box} className="shrink-0 rounded-full object-cover" />
    : <span style={{ ...box, fontSize: size * 0.35 }} className="flex shrink-0 items-center justify-center rounded-full bg-blush font-bold text-maroon">{user.name.split(' ').filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('')}</span>
}

/** Opens the phone's camera or files. const [input, open] = useFile(onFile); open(true) uses the camera. */
export function useFile(onFile, accept = 'image/*') {
  const camera = useRef(null)
  const files = useRef(null)
  const props = { type: 'file', className: 'hidden', tabIndex: -1, 'aria-hidden': true, onChange: (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) onFile(f) } }
  return [<span key="file" className="hidden"><input ref={camera} accept="image/*" capture="environment" {...props} /><input ref={files} accept={accept} {...props} /></span>, (useCamera) => (useCamera ? camera : files).current.click()]
}
