// The same photo check for the website. Built as app/photo-check.js and used by js/photo-choice.js.
import { checkCowPhoto } from './photoCheck.js'
export { otherCow, otherCowText } from './coat.js'

export const check = (photo) => checkCowPhoto(photo, new URL('./', import.meta.url))
