// Measures how large the animal is in the camera picture. Runs on the phone, also without internet.
// It does not identify the cow: breed, sex and side are checked only by the server PC.
import { env, InferenceSession, Tensor } from 'onnxruntime-web/wasm'
import program from 'onnxruntime-web/ort-wasm-simd-threaded.wasm?url'

const SIZE = 320
env.wasm.numThreads = 1
env.wasm.wasmPaths = { wasm: program }
const pen = new OffscreenCanvas(SIZE, SIZE).getContext('2d', { willReadFrequently: true })
let session

self.onmessage = async ({ data }) => {
  try {
    if (data.model) {
      session = await InferenceSession.create(data.model)
      return self.postMessage({ ready: true })
    }
    // The whole picture fits in a square; the rest stays grey.
    const { picture } = data
    const k = SIZE / Math.max(picture.width, picture.height)
    const [w, h] = [picture.width * k, picture.height * k]
    const [x, y] = [(SIZE - w) / 2, (SIZE - h) / 2]
    pen.fillStyle = '#727272'
    pen.fillRect(0, 0, SIZE, SIZE)
    pen.drawImage(picture, x, y, w, h)
    picture.close()
    const { data: rgba } = pen.getImageData(0, 0, SIZE, SIZE)
    const input = new Float32Array(3 * SIZE * SIZE)
    for (let i = 0, n = SIZE * SIZE; i < n; i++) for (let c = 0; c < 3; c++) input[c * n + i] = rgba[i * 4 + c] / 255
    const { box } = await session.run({ photo: new Tensor('float32', input, [1, 3, SIZE, SIZE]) })
    const [cx, cy, bw, bh, sure] = box.data
    self.postMessage({ sure, left: ((cx - bw / 2) * SIZE - x) / w, right: ((cx + bw / 2) * SIZE - x) / w, top: ((cy - bh / 2) * SIZE - y) / h, bottom: ((cy + bh / 2) * SIZE - y) / h })
  } catch { self.postMessage({ failed: true }) }
}
