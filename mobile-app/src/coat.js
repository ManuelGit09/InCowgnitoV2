// The four photos must show one cow. A phone can only tell coats apart that are clearly different, so every rule here is strict:
// a photo that is not clear gets no group and is never refused. Measured on about 225 photos.
const SIZE = 320
const GRID = 80 // the outline of the cow has 80 x 80 squares

/** colours: the 320 x 320 picture. outline, box: from the animal finder. Gives the coat group, or null when it is not clear. */
export function coatOf(colours, outline, [cx, cy, w, h, sure]) {
  if (!outline || sure < 0.3) return null
  const on = (x, y) => outline[y * GRID + x] > 0.5 && Math.abs((x + 0.5) / GRID - cx) < w / 2 && Math.abs((y + 0.5) / GRID - cy) < h / 2
  const light = [], red = [], blue = [], strength = []
  const count = new Float64Array(256)
  const step = SIZE / GRID
  // The edge of the cow is left out, because it often has some grass or sky.
  for (let y = 1; y < GRID - 1; y++) for (let x = 1; x < GRID - 1; x++) {
    if (!(on(x, y) && on(x - 1, y) && on(x + 1, y) && on(x, y - 1) && on(x, y + 1))) continue
    for (let py = y * step; py < (y + 1) * step; py++) for (let px = x * step; px < (x + 1) * step; px++) {
      const i = (py * SIZE + px) * 4
      const [r, g, b] = [colours[i], colours[i + 1], colours[i + 2]]
      const most = Math.max(r, g, b, 1)
      const l = 0.299 * r + 0.587 * g + 0.114 * b
      light.push(l); red.push(r); blue.push(b)
      strength.push(r >= g && g >= b ? (most - Math.min(r, g, b)) / most : 0)
      count[Math.floor(l)]++
    }
  }
  const n = light.length
  if (n < 70 * step * step) return null
  // The best line between the dark and the light part of the coat (Otsu)
  let total = 0, below = 0, sum = 0, line = 0, best = -1
  for (let i = 0; i < 256; i++) total += i * count[i]
  for (let i = 0; i < 255; i++) {
    below += count[i]; sum += i * count[i]
    if (!below || below === n) continue
    const gap = (total * below / n - sum) ** 2 / (below * (n - below))
    if (gap > best) { best = gap; line = i }
  }
  let dark = 0, darkSum = 0, lightSum = 0, tint = 0, shine = 0, brown = 0, deep = 0, square = 0
  for (let i = 0; i < n; i++) {
    const l = light[i]
    square += l * l
    if (l < 65) deep++
    if (l >= 50 && strength[i] > 0.35) brown++
    if (Math.floor(l) <= line) { dark++; darkSum += l; tint += red[i] - blue[i] } else { lightSum += l; shine += strength[i] }
  }
  if (!dark || dark === n) return null
  const middle = (list) => Float32Array.from(list).sort()[n >> 1]
  const part = dark / n
  const low = Math.max(darkSum / dark, 1), high = lightSum / (n - dark)
  const spread = square / n - ((darkSum + lightSum) / n) ** 2
  const split = (part * (1 - part) * (high - low) ** 2) / Math.max(spread, 1) // near 1: two real colours, not shade
  const usual = middle(light)
  const warm = tint / dark / low
  brown /= n; deep /= n
  if (part > 0.2 && part < 0.8 && high / low >= 3 && split >= 0.78 && high >= 110 && shine / (n - dark) < 0.25 && brown < 0.15 && warm < 0.35) return 'black and white'
  if (usual >= 120 && deep < 0.08 && brown < 0.15 && high / low < 2.2) return 'white or grey'
  if (brown >= 0.6 && usual >= 60 && usual <= 155 && middle(strength) >= 0.46) return 'brown'
  // From behind and in front, a brown cow also shows its pale thighs and chest.
  if (brown >= 0.33 && usual >= 100 && usual <= 170 && middle(strength) >= 0.28) return 'light brown'
  if (usual < 40 && deep > 0.9 && high < 90 && warm < 0.45) return 'black'
  return null
}

/** A black and white cow can look black from the front, and a dark brown cow can look black in the shade. */
const FITS = { black: ['black and white', 'brown'], brown: ['black', 'light brown'], 'light brown': ['brown'], 'black and white': ['black'] }
const canBeOne = (a, b) => !a || !b || a === b || Boolean(FITS[a]?.includes(b))

/** coats: { front: 'brown', left: null }. Gives the side whose photo cannot be of the same cow, or undefined. */
export const otherCow = (coats, view, coat) => Object.keys(coats).find((v) => v !== view && !canBeOne(coats[v], coat))

/** The same words in the app and on the website */
export const otherCowText = (coats, side, coat) => `The ${side} photo shows a ${coats[side]} cow, but this one looks ${coat}. All four photos must be of the same cow.`
