/**
 * A photo is accepted when the animal finder clearly sees a cow, far ahead of any other animal.
 * Only a horse may come close: from behind, a cow looks much like one. Real horses score far lower as a cow.
 * If it is less clear, both models must agree: one model alone also says yes to some trucks, beds and dogs.
 * The cow model (cow) is often wrong when there is grass or trees behind the cow, so it cannot refuse a clear cow.
 */
export function isCowPhoto({ cow, cowSeen, horse, nextAnimal, sheepOrElephant, cowLike, other }) {
  if (cowSeen >= 0.5 && cowSeen - nextAnimal >= 0.3 && horse - cowSeen <= 0.1) return true
  return cow >= 0.65 && cowLike >= 0.35 && cowLike >= other && sheepOrElephant - cowSeen < 0.5
}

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
