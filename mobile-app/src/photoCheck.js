/** A photo is accepted only when both models see a cow. One model alone also says yes to some trucks, beds and dogs. */
export const isCowPhoto = ({ cow, cowLike, other }) => cow >= 0.65 && cowLike >= 0.35 && cowLike >= other

/**
 * Checks a cow photo before it is sent. Works without internet.
 * photo: a file or data address. folder: where the model files are.
 * coat: 'brown', 'black and white' and so on, or null when it is not clear (coat.js).
 * Gives { isCow, side, coat } or null when this phone or browser cannot check.
 */
export async function checkCowPhoto(photo, folder) {
  let worker, timer
  try {
    const picture = await createImageBitmap(typeof photo === 'string' ? await (await fetch(photo)).blob() : photo)
    const answer = await new Promise((resolve, reject) => {
      worker = new Worker(new URL('./distance.worker.js', import.meta.url), { type: 'module' })
      timer = setTimeout(() => reject(new Error('too slow')), 40000)
      worker.onerror = reject
      worker.onmessage = ({ data }) => (data.failed ? reject(new Error('failed')) : data.ready ? worker.postMessage({ picture }, [picture]) : resolve(data))
      worker.postMessage({ model: new URL('animal-outline.onnx', folder).href, cowModel: new URL('cow-photo.onnx', folder).href })
    })
    return { isCow: isCowPhoto(answer), side: answer.side, coat: answer.coat ?? null }
  } catch { return null } finally { clearTimeout(timer); worker?.terminate() }
}
