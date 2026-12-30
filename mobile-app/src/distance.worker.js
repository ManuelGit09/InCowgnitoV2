// Looks at a photo on the phone or in the browser, also without internet. It answers only two questions:
// how large the animal is (camera hint), and whether this is a cow photo of the right side, with the same coat as the other photos (before it is sent).
// Breed, sex, description and certificate are checked only by the server PC.
import { env, InferenceSession, Tensor } from 'onnxruntime-web/wasm'
import { coatOf } from './coat.js'
import program from 'onnxruntime-web/ort-wasm-simd-threaded.wasm?url'

env.wasm.numThreads = 1
env.wasm.wasmPaths = { wasm: program }
const SIZE = 320 // animal finder
const SMALL = 224 // cow and side
const pens = {}
let animals, cows

/** Puts the picture on a square and gives its colours in the order the models need */
function read(size, picture, x, y, w, h, mirror) {
  const pen = (pens[size] ??= new OffscreenCanvas(size, size).getContext('2d', { willReadFrequently: true }))
  pen.imageSmoothingQuality = 'high'
  pen.fillStyle = '#727272'
  pen.fillRect(0, 0, size, size)
  if (mirror) pen.setTransform(-1, 0, 0, 1, size, 0)
  pen.drawImage(picture, x, y, w, h)
  pen.resetTransform()
  const { data } = pen.getImageData(0, 0, size, size)
  const n = size * size
  const input = new Float32Array(3 * n)
  for (let i = 0; i < n; i++) for (let c = 0; c < 3; c++) input[c * n + i] = data[i * 4 + c] / 255
  return { photo: new Tensor('float32', input, [1, 3, size, size]), colours: data }
}

/** The whole picture fits in the square; the rest stays grey. */
async function findAnimal(picture, coat) {
  const k = SIZE / Math.max(picture.width, picture.height)
  const [w, h] = [picture.width * k, picture.height * k]
  const [x, y] = [(SIZE - w) / 2, (SIZE - h) / 2]
  const { photo, colours } = read(SIZE, picture, x, y, w, h)
  const { box, mask } = await animals.run({ photo })
  const [cx, cy, bw, bh, sure, bird, cat, dog, horse, sheep, cow, elephant, bear, zebra, giraffe] = box.data
  return {
    sure, left: ((cx - bw / 2) * SIZE - x) / w, right: ((cx + bw / 2) * SIZE - x) / w, top: ((cy - bh / 2) * SIZE - y) / h, bottom: ((cy + bh / 2) * SIZE - y) / h,
    // From behind, a cow often looks like a horse or another large animal. The cow model below decides between them.
    cowLike: Math.max(horse, sheep, cow, elephant), other: Math.max(bird, cat, dog, bear, zebra, giraffe),
    cowSeen: cow, horse, nextAnimal: Math.max(bird, cat, dog, sheep, elephant, bear, zebra, giraffe), sheepOrElephant: Math.max(sheep, elephant),
    ...(coat && { coat: coatOf(colours, mask.data, box.data) }),
  }
}

/** One look by the cow and side models. part is a square of the picture. mirror: left and right change places. */
async function look(picture, { x, y, size }, mirror) {
  const k = SMALL / size
  const input = read(SMALL, picture, -x * k, -y * k, picture.width * k, picture.height * k, mirror)
  const [cow, back, front, left, right, frontOrBack] = (await cows.run({ photo: input.photo })).answer.data
  return { cow, back, front, left: mirror ? right : left, right: mirror ? left : right, frontOrBack }
}

/**
 * Four looks together are more reliable than one: the middle of the picture and only the cow, both also mirrored.
 * sides.pt often mixes up front and back, so a small extra step (frontOrBack) decides between those two.
 */
async function lookAtCow(picture, { left, right, top, bottom }) {
  const { width: w, height: h } = picture
  const middle = { x: (w - Math.min(w, h)) / 2, y: (h - Math.min(w, h)) / 2, size: Math.min(w, h) }
  const size = Math.max((right - left) * w, (bottom - top) * h) * 1.16
  const near = { x: ((left + right) * w - size) / 2, y: ((top + bottom) * h - size) / 2, size }
  const looks = []
  for (const part of [middle, near]) for (const mirror of [false, true]) looks.push(await look(picture, part, mirror))
  const mean = (key) => looks.reduce((sum, l) => sum + l[key], 0) / looks.length
  const front = 1 / (1 + Math.exp(-mean('frontOrBack')))
  const ends = mean('front') + mean('back')
  const sides = { front: ends * front, back: ends * (1 - front), left: mean('left'), right: mean('right') }
  return { cow: looks[0].cow, side: Object.keys(sides).reduce((a, b) => (sides[b] > sides[a] ? b : a)) }
}

self.onmessage = async ({ data: { model, cowModel, picture } }) => {
  try {
    if (model) {
      animals = await InferenceSession.create(model)
      if (cowModel) cows = await InferenceSession.create(cowModel)
      return self.postMessage({ ready: true })
    }
    const animal = await findAnimal(picture, Boolean(cows))
    const answer = { ...animal, ...(cows && await lookAtCow(picture, animal)) }
    picture.close()
    self.postMessage(answer)
  } catch { self.postMessage({ failed: true }) }
}
