// Barangays of the Philippines with their position (public/places). Made by database/places.py.
import { useEffect, useState } from 'react'

const kept = {}
/** One file of public/places. It is loaded once. */
export const placeFile = (name) => (kept[name] ??= fetch(new URL(`places/${name}.json`, document.baseURI)).then((r) => { if (!r.ok) throw new Error(name); return r.json() }).catch((e) => { delete kept[name]; throw e }))

/** The file, undefined while loading, or null when it cannot be loaded. No name: nothing to load. */
export function usePlaceFile(name) {
  const [found, setFound] = useState({})
  useEffect(() => {
    if (!name) return
    let here = true
    placeFile(name).then((data) => here && setFound({ name, data }), () => here && setFound({ name, data: null }))
    return () => { here = false }
  }, [name])
  return name && found.name === name ? found.data : undefined
}

/** Municipality and province of a barangay number. In Manila the numbers have one more level (districts). */
export function townOf(index, code) {
  for (const want of [`${code.slice(0, 7)}000`, `${code.slice(0, 5)}00000`]) for (const [province, provinceName, towns] of index) {
    const town = towns.find((t) => t[0] === want)
    if (town) return { town: town[0], townName: town[1], province, provinceName }
  }
  return null
}
