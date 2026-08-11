// Generates the app's PWA icons (brand background + white chat bubble) with no
// external deps — raw PNG encoding via Node's built-in zlib.
const zlib = require('zlib')
const fs   = require('fs')
const path = require('path')

const OUT = path.join(__dirname, '..', 'public', 'icons')
fs.mkdirSync(OUT, { recursive: true })

// Brand colour #0C447C
const BG = [0x0c, 0x44, 0x7c]

function crc32(buf) {
  let c = ~0
  for (let i = 0; i < buf.length; i++) {
    c ^= buf[i]
    for (let k = 0; k < 8; k++) c = (c >>> 1) ^ (0xedb88320 & -(c & 1))
  }
  return ~c >>> 0
}

function chunk(type, data) {
  const len = Buffer.alloc(4); len.writeUInt32BE(data.length, 0)
  const typeBuf = Buffer.from(type, 'ascii')
  const body = Buffer.concat([typeBuf, data])
  const crc = Buffer.alloc(4); crc.writeUInt32BE(crc32(body), 0)
  return Buffer.concat([len, body, crc])
}

// Signed distance to a rounded rect centred in [0,size]
function inRoundedRect(x, y, cx, cy, hw, hh, r) {
  const dx = Math.abs(x - cx) - (hw - r)
  const dy = Math.abs(y - cy) - (hh - r)
  const ax = Math.max(dx, 0), ay = Math.max(dy, 0)
  const outside = Math.hypot(ax, ay) - r
  const inside  = Math.min(Math.max(dx, dy), 0)
  return outside + inside <= 0
}

function makePng(size, maskable, badge) {
  // maskable → keep bubble within the safe zone (~80%); badge → monochrome white on transparent-ish
  const pad = maskable ? size * 0.22 : size * 0.16
  const bx0 = pad, bx1 = size - pad
  const by0 = pad, by1 = size - pad * 1.15
  const cx = (bx0 + bx1) / 2, cy = (by0 + by1) / 2
  const hw = (bx1 - bx0) / 2, hh = (by1 - by0) / 2
  const r  = Math.min(hw, hh) * 0.45

  // Tail of the speech bubble (small triangle bottom-left)
  const tailX = bx0 + hw * 0.5
  const tailTopY = by1
  const tailH = size * 0.12
  const tailW = size * 0.13

  const raw = Buffer.alloc((size * 4 + 1) * size)
  let p = 0
  for (let y = 0; y < size; y++) {
    raw[p++] = 0 // filter: none
    for (let x = 0; x < size; x++) {
      let rC, gC, bC, aC
      const bubble = inRoundedRect(x, y, cx, cy, hw, hh, r)
      // triangle tail
      const ty = y - tailTopY
      const inTail = ty >= 0 && ty <= tailH &&
        x >= tailX - (tailW * (1 - ty / tailH)) && x <= tailX + (tailW * (1 - ty / tailH)) * 0.2
      const isBubble = bubble || inTail

      if (badge) {
        // monochrome white glyph on transparent background
        if (isBubble) { rC = gC = bC = 255; aC = 255 }
        else          { rC = gC = bC = 0;   aC = 0 }
      } else {
        if (isBubble) { rC = gC = bC = 255; aC = 255 }
        else          { [rC, gC, bC] = BG;  aC = 255 }
      }
      raw[p++] = rC; raw[p++] = gC; raw[p++] = bC; raw[p++] = aC
    }
  }

  const ihdr = Buffer.alloc(13)
  ihdr.writeUInt32BE(size, 0)
  ihdr.writeUInt32BE(size, 4)
  ihdr[8] = 8   // bit depth
  ihdr[9] = 6   // colour type RGBA
  ihdr[10] = 0; ihdr[11] = 0; ihdr[12] = 0

  const sig = Buffer.from([137, 80, 78, 71, 13, 10, 26, 10])
  return Buffer.concat([
    sig,
    chunk('IHDR', ihdr),
    chunk('IDAT', zlib.deflateSync(raw, { level: 9 })),
    chunk('IEND', Buffer.alloc(0)),
  ])
}

const targets = [
  { file: 'icon-192.png',          size: 192, maskable: false, badge: false },
  { file: 'icon-512.png',          size: 512, maskable: false, badge: false },
  { file: 'icon-512-maskable.png', size: 512, maskable: true,  badge: false },
  { file: 'apple-touch-icon.png',  size: 180, maskable: false, badge: false },
  { file: 'badge-72.png',          size: 72,  maskable: false, badge: true  },
]

for (const t of targets) {
  fs.writeFileSync(path.join(OUT, t.file), makePng(t.size, t.maskable, t.badge))
  console.log('wrote', t.file)
}
