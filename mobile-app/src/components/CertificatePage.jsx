import { useEffect, useState } from 'react'
import qrcode from 'qrcode-generator'
import logo from '../assets/certificate-logo.png'
import CowDrawing, { markLines, SIDES } from './CowDrawing.jsx'

// The approved certificate (certificate_style/certificate_template.php), A4.
// Every number is in millimetres from the template; text sizes are in points.
const MAROON = '#6b1d31', LABEL = '#786e73', TEXT = '#282326', TABLE = '#28232a', LIST = '#463e42', NOTE = '#5a5055', BORDER = '#e1d7da', ROW = '#f3eaec', QR = '#211f2e'
const LEFT = 15, WIDTH = 180, INSET = 16, GAP = 3, PAGE_END = 279
const FONT = 'Certificate'
const U = 10 // drawing units in one millimetre

const pen = document.createElement('canvas').getContext('2d')
/** One line of text on a baseline. Text too long for w is squeezed to fit. */
function T({ children, x, y, w, size, color, bold, center }) {
  const px = size * 0.352778 * U
  pen.font = `${bold ? 700 : 400} ${px}px ${FONT}`
  const tight = pen.measureText(children).width > w * U
  return (
    <text x={(center ? x + w / 2 : x) * U} y={y * U} fontSize={px} fontWeight={bold ? 700 : 400} fill={color} textAnchor={center ? 'middle' : undefined}
      textLength={tight ? w * U : undefined} lengthAdjust={tight ? 'spacingAndGlyphs' : undefined}>{children}</text>
  )
}
/** Long text in lines of w millimetres */
function wrap(text, w, size) {
  pen.font = `400 ${size * 0.352778 * U}px ${FONT}`
  const lines = ['']
  for (const word of text.split(' ')) {
    const next = `${lines.at(-1)} ${word}`.trim()
    if (pen.measureText(next).width <= w * U || !lines.at(-1)) lines[lines.length - 1] = next
    else lines.push(word)
  }
  return lines
}
const Title = ({ y, children }) => <T x={INSET} y={y} w={170} size={11} color={MAROON} bold>{children}</T>
const Box = ({ x, y, w, h }) => <rect x={x * U} y={y * U} width={w * U} height={h * U} fill="none" stroke={BORDER} strokeWidth={0.2 * U} />

function Qr({ value }) {
  const qr = qrcode(0, 'L')
  qr.addData(value)
  qr.make()
  const n = qr.getModuleCount()
  let d = ''
  for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (qr.isDark(y, x)) d += `M${x} ${y}h1v1h-1z`
  return <path d={d} fill={QR} shapeRendering="crispEdges" transform={`translate(${164.5 * U} ${41.5 * U}) scale(${(29 * U) / n})`} />
}

function HistoryRow({ cells, y, bold }) {
  let x = LEFT + 1.41
  return [68.4, 39.6, 36, 36].map((w, i) => {
    const at = x
    x += w
    return <T key={i} x={at} y={y + 4.31} w={w - 3} size={8.5} color={TABLE} bold={bold}>{cells[i]}</T>
  })
}
const HistoryHead = ({ y }) => <><rect x={LEFT * U} y={y * U} width={WIDTH * U} height={6.57 * U} fill={ROW} /><HistoryRow cells={['Owner', 'How', 'From', 'To']} y={y} bold /></>

/** Shortens a long list the way the certificate does: six lines, then a count */
const shorten = (list) => (list.length > 7 ? [...list.slice(0, 6), `and ${list.length - 6} smaller patches (see the drawing)`] : list)

/** c: id, owner, breed, sex, purpose, registered, status, location, description, photos, marks, coat, history, printedAt, printedBy, verifyUrl */
export default function CertificatePages({ c, className = '' }) {
  // Text is measured again once the certificate font has loaded.
  const [, ready] = useState(false)
  useEffect(() => {
    let here = true
    Promise.all([document.fonts.load(`10px ${FONT}`), document.fonts.load(`700 10px ${FONT}`)]).then(() => here && ready(true), () => {})
    return () => { here = false }
  }, [])

  const lists = { Right: shorten(markLines('Right', c.marks, c.coat)), Left: shorten(markLines('Left', c.marks, c.coat)) }
  const keyY = 218.87 + 3.307 * Math.max(lists.Right.length, lists.Left.length) + 1.83
  const historyY = keyY + 9.63
  const fit = (top) => Math.max(1, Math.floor((PAGE_END - top - 8.74) / 6.6))
  const rows = [...c.history]
  const pages = [rows.splice(0, fit(historyY))]
  while (rows.length) pages.push(rows.splice(0, fit(20)))

  const history = (part, y) => (
    <>
      <HistoryHead y={y + 2.14} />
      {part.map((r, i) => <HistoryRow key={i} cells={[r.to ? r.owner : `${r.owner} (current)`, r.how, r.from, r.to || 'now']} y={y + 8.74 + 6.6 * i} bold={!r.to} />)}
    </>
  )
  const about = c.description ? wrap(c.description, 147, 9.5) : []
  const line = about.length > 1 ? 5 : about.length ? 5.5 : 6.2 // the description needs the space of the other rows
  const photoW = (WIDTH - 3 * GAP) / 4, sideW = (WIDTH - GAP) / 2

  return pages.map((part, page) => (
    <svg key={page} viewBox={`0 0 ${210 * U} ${297 * U}`} className={`certificate-page block bg-white ${className}`} fontFamily={`${FONT}, sans-serif`} role="group" aria-label={`Certificate page ${page + 1}`}>
      {page === 0 ? <>
        <rect width={210 * U} height={34 * U} fill={MAROON} />
        <rect x={14 * U} y={6 * U} width={22 * U} height={22 * U} rx={3 * U} fill="#fff" />
        <image href={logo} x={15 * U} y={7 * U} width={20 * U} height={20 * U} />
        <T x={40} y={15.06} w={155} size={17} color="#fff" bold>Cattle Registration Certificate</T>
        <T x={40} y={21.1} w={155} size={9} color="#fff">InCOWgnito Cattle Registry · Accountable Form No. 53 record</T>
        <T x={40} y={26.42} w={155} size={7.5} color="#fff">{`Printed ${c.printedAt} by ${c.printedBy}`}</T>

        <T x={INSET} y={48.44} w={140} size={20} color={MAROON} bold>{c.id}</T>
        {[['Owner', c.owner], ['Breed', c.breed], ['Sex', c.sex], ['Purpose', c.purpose], ['Registered', c.registered], ['Record status', c.status], ['Location', c.location], ...(about.length ? [['Description', about[0]]] : [])].map(([label, value], i) => (
          <g key={label}><T x={INSET} y={55.24 + line * i} w={31} size={9.5} color={LABEL}>{label}</T><T x={48} y={55.24 + line * i} w={i > 6 ? 147 : 110} size={9.5} color={TEXT}>{value}</T></g>
        ))}
        {about.slice(1, 3).map((text, i) => <T key={text} x={48} y={55.24 + line * 7 + 4.2 * (i + 1)} w={147} size={9.5} color={TEXT}>{text}</T>)}
        <Qr value={c.verifyUrl} />
        <T x={163} y={73.24} w={32} size={6.5} color={NOTE} center>Scan to check this cow</T>
        <T x={163} y={76.1} w={32} size={6.5} color={NOTE} center>on InCOWgnito</T>

        <Title y={103.26}>Photos</Title>
        {[['front', 'Front'], ['back', 'Back'], ['left', 'Left side'], ['right', 'Right side']].map(([key, caption], i) => {
          const x = LEFT + i * (photoW + GAP)
          return (
            <g key={key}>
              {c.photos[key]
                ? <image href={c.photos[key]} x={(x + 1) * U} y={106.4 * U} width={(photoW - 2) * U} height={25 * U} />
                : <T x={x} y={119.9} w={photoW} size={7.5} color={NOTE} center>Not available</T>}
              <Box x={x} y={105.4} w={photoW} h={27} />
              <T x={x} y={135.82} w={photoW} size={7.5} color={NOTE} center>{caption}</T>
            </g>
          )
        })}

        <Title y={144.25}>Form 53 markings</Title>
        {['Right', 'Left'].map((side, i) => {
          const x = LEFT + i * (sideW + GAP)
          return (
            <g key={side}>
              <T x={x + 1} y={149.93} w={sideW - 2} size={8.5} color={TEXT} bold>{SIDES[side]}</T>
              <CowDrawing side={side} coat={c.coat} marks={c.marks} x={(x + 0.5) * U} y={152.4 * U} width={(sideW - 1) * U} height={62.37 * U} />
              <Box x={x} y={151.9} w={sideW} h={63.4} />
              {lists[side].map((text, n) => <T key={n} x={x + 1} y={218.87 + 3.307 * n} w={sideW - 2} size={7.5} color={LIST}>{`• ${text}`}</T>)}
            </g>
          )
        })}
        <T x={INSET} y={keyY} w={178} size={7} color={LABEL}>Key: coloured areas are coat patches and white marks found by the AI and checked by the owner; dark red = brand, dashed line = scar, blue spiral = cowlick,</T>
        <T x={INSET} y={keyY + 3.07} w={178} size={7} color={LABEL}>red V = slit ear (drawn by the owner).</T>

        <Title y={historyY}>Ownership history</Title>
        {history(part, historyY)}
      </> : <>
        <Title y={20}>Ownership history (continued)</Title>
        {history(part, 20)}
      </>}
      <T x={159.5} y={284.9} w={35} size={7} color={LABEL}>{`Page ${page + 1} of ${pages.length}`}</T>
      <T x={LEFT} y={288.9} w={WIDTH} size={7} color={LABEL}>{`Valid only if the QR code opens a matching record, which shows the current owner: ${c.verifyUrl}`}</T>
    </svg>
  ))
}
