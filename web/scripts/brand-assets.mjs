// Builds the web logo and favicon files from the master logo artwork.
//
//   node scripts/brand-assets.mjs [path/to/master.png]
//
// The master (default: "TRACKR BD Logo with Server Chart.png" at the repo root, next to web/) is a transparent PNG:
// the lime "T + server" mark, the navy "TRACKR" wordmark and the lime "BD" badge. This script
//   - drops faint stray pixels (alpha < 24 outside the artwork) and trims the margins,
//   - writes the full logo with the navy wordmark (light backgrounds) and a recoloured near-white
//     wordmark (dark backgrounds), as PNG at 80 px high (2x of the ~36-40 px it is shown at),
//   - crops the mark on its own into a square icon,
//   - writes favicon.ico (16/32/48, PNG-in-ICO), favicon-16/32.png and a 180 px apple-touch-icon.
import { mkdir, writeFile } from 'node:fs/promises'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import sharp from 'sharp'

const web = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const master = resolve(process.argv[2] ?? join(web, '..', 'TRACKR BD Logo with Server Chart.png'))
const out = join(web, 'public', 'brand')
await mkdir(out, { recursive: true })

const ALPHA_MIN = 24
const LIGHT_WORDMARK = [238, 242, 247] // #eef2f7

const { data, info } = await sharp(master).ensureAlpha().raw().toBuffer({ resolveWithObject: true })
const W = info.width
const H = info.height

// Connected components of the visible artwork (4-neighbour, alpha >= ALPHA_MIN).
const label = new Int32Array(W * H).fill(-1)
const comps = []
for (let start = 0; start < W * H; start++) {
  if (label[start] >= 0 || data[start * 4 + 3] < ALPHA_MIN) continue
  const c = { id: comps.length, n: 0, dark: 0, x0: W, x1: 0, y0: H, y1: 0 }
  const stack = [start]
  label[start] = c.id
  while (stack.length) {
    const j = stack.pop()
    const x = j % W
    const y = (j / W) | 0
    c.n++
    if (data[j * 4] + data[j * 4 + 1] + data[j * 4 + 2] < 180) c.dark++
    c.x0 = Math.min(c.x0, x); c.x1 = Math.max(c.x1, x); c.y0 = Math.min(c.y0, y); c.y1 = Math.max(c.y1, y)
    for (const k of [x + 1 < W ? j + 1 : -1, x > 0 ? j - 1 : -1, y + 1 < H ? j + W : -1, y > 0 ? j - W : -1]) {
      if (k >= 0 && label[k] < 0 && data[k * 4 + 3] >= ALPHA_MIN) { label[k] = c.id; stack.push(k) }
    }
  }
  comps.push(c)
}
const parts = comps.filter(c => c.n >= 2000) // the mark, six letters and the badge; anything smaller is noise
const keep = new Set(parts.map(c => c.id))
const mark = parts.reduce((a, b) => (a.x0 < b.x0 ? a : b)) // leftmost part: the T + server mark
const letters = new Set(parts.filter(c => c.dark / c.n > 0.95).map(c => c.id)) // all-navy parts: the wordmark

const clean = Buffer.from(data)
const light = Buffer.from(data)
for (let i = 0; i < W * H; i++) {
  if (!keep.has(label[i])) { clean[i * 4 + 3] = 0; light[i * 4 + 3] = 0; continue }
  if (letters.has(label[i])) light.set(LIGHT_WORDMARK, i * 4)
}
// Letter edges below ALPHA_MIN belong to no component; recolour them too so the light variant has no navy fringe.
for (const c of parts.filter(p => letters.has(p.id))) {
  for (let y = c.y0 - 2; y <= c.y1 + 2; y++) for (let x = c.x0 - 2; x <= c.x1 + 2; x++) {
    const i = y * W + x
    if (label[i] < 0 && data[i * 4 + 3] > 0) { clean[i * 4 + 3] = data[i * 4 + 3]; light.set(LIGHT_WORDMARK, i * 4); light[i * 4 + 3] = data[i * 4 + 3] }
  }
}

const PAD = 4
const box = parts.reduce((b, c) => ({ x0: Math.min(b.x0, c.x0), x1: Math.max(b.x1, c.x1), y0: Math.min(b.y0, c.y0), y1: Math.max(b.y1, c.y1) }), { x0: W, x1: 0, y0: H, y1: 0 })
const region = (b, pad) => ({ left: Math.max(0, b.x0 - pad), top: Math.max(0, b.y0 - pad), width: Math.min(W, b.x1 + pad + 1) - Math.max(0, b.x0 - pad), height: Math.min(H, b.y1 + pad + 1) - Math.max(0, b.y0 - pad) })
const raw = buf => sharp(buf, { raw: { width: W, height: H, channels: 4 } })

const full = await raw(clean).extract(region(box, PAD)).png().toBuffer()
const fullLight = await raw(light).extract(region(box, PAD)).png().toBuffer()
await writeFile(join(out, 'trackr-bd-logo.png'), await sharp(full).png({ compressionLevel: 9 }).toBuffer())

const LOGO_H = 80
for (const [name, buf] of [['logo', full], ['logo-light', fullLight]]) {
  const img = sharp(buf).resize({ height: LOGO_H })
  // A palette PNG (~9 KB) is smaller than WebP here (~13 KB): the art is a few flat colours.
  await writeFile(join(out, `${name}.png`), await img.png({ compressionLevel: 9, palette: true, quality: 90 }).toBuffer())
}

// The wordmark alone ("TRACKR" + "BD" badge), for console spots that show the icon separately and fade the
// wordmark out when the sidebar collapses.
const wordBox = parts.filter(c => c.id !== mark.id).reduce((b, c) => ({ x0: Math.min(b.x0, c.x0), x1: Math.max(b.x1, c.x1), y0: Math.min(b.y0, c.y0), y1: Math.max(b.y1, c.y1) }), { x0: W, x1: 0, y0: H, y1: 0 })
const notMark = buf => { const b = Buffer.from(buf); for (let i = 0; i < W * H; i++) if (label[i] === mark.id) b[i * 4 + 3] = 0; return b }
const WORD_H = 48
for (const [name, buf] of [['wordmark', clean], ['wordmark-light', light]]) {
  const png = await raw(notMark(buf)).extract(region(wordBox, PAD)).png().toBuffer()
  await writeFile(join(out, `${name}.png`), await sharp(png).resize({ height: WORD_H }).png({ compressionLevel: 9, palette: true, quality: 90 }).toBuffer())
}

// The mark alone (no edge of the wordmark's "T", which starts inside its box), centred on a transparent square.
const markOnly = Buffer.from(clean)
for (let i = 0; i < W * H; i++) if (label[i] !== mark.id && label[i] >= 0) markOnly[i * 4 + 3] = 0
for (let i = 0; i < W * H; i++) if (label[i] < 0 && (i % W) > mark.x1 - 12) markOnly[i * 4 + 3] = 0
const markPng = await raw(markOnly).extract(region(mark, PAD)).png().toBuffer()
const square = async (size, { pad = 0, background } = {}) => {
  const inner = Math.round(size - pad * 2)
  const resized = await sharp(markPng).resize({ width: inner, height: inner, fit: 'contain', background: { r: 0, g: 0, b: 0, alpha: 0 } }).png().toBuffer()
  return sharp({ create: { width: size, height: size, channels: 4, background: background ?? { r: 0, g: 0, b: 0, alpha: 0 } } })
    .composite([{ input: resized, gravity: 'center' }]).png({ compressionLevel: 9 }).toBuffer()
}
for (const size of [64, 128]) {
  const png = await square(size)
  await writeFile(join(out, `icon-${size}.png`), png)
  await writeFile(join(out, `icon-${size}.webp`), await sharp(png).webp({ quality: 90, alphaQuality: 100 }).toBuffer())
}

// Favicons. ICO with embedded PNGs (supported by every current browser).
const icoSizes = [16, 32, 48]
const pngs = await Promise.all(icoSizes.map(s => square(s, { pad: s >= 32 ? 1 : 0 })))
const header = Buffer.alloc(6 + 16 * pngs.length)
header.writeUInt16LE(0, 0); header.writeUInt16LE(1, 2); header.writeUInt16LE(pngs.length, 4)
let offset = header.length
pngs.forEach((png, i) => {
  const e = 6 + 16 * i
  header.writeUInt8(icoSizes[i] % 256, e); header.writeUInt8(icoSizes[i] % 256, e + 1)
  header.writeUInt8(0, e + 2); header.writeUInt8(0, e + 3)
  header.writeUInt16LE(1, e + 4); header.writeUInt16LE(32, e + 6)
  header.writeUInt32LE(png.length, e + 8); header.writeUInt32LE(offset, e + 12)
  offset += png.length
})
await writeFile(join(web, 'public', 'favicon.ico'), Buffer.concat([header, ...pngs]))
await writeFile(join(out, 'favicon-16.png'), pngs[0])
await writeFile(join(out, 'favicon-32.png'), pngs[1])
await writeFile(join(web, 'public', 'apple-touch-icon.png'), await square(180, { pad: 22, background: { r: 255, g: 255, b: 255, alpha: 1 } }))

const meta = await sharp(join(out, 'logo.png')).metadata()
console.log(`logo ${meta.width}x${meta.height}; mark box ${JSON.stringify(region(mark, PAD))}; parts ${parts.length}`)
