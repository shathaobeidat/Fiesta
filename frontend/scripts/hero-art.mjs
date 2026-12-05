// Generates the Immersive Hero illustrations as separate SVG layers.
//
//   node scripts/hero-art.mjs        (run from frontend/)
//
// Every scene layer is drawn in a 1600×900 frame whose vanishing point is (800, 430):
// that is how the layer looks when it is exactly at the "focal distance" from the
// camera. The hero component scales each layer around the vanishing point according
// to its depth, which gives a true first-person perspective. Any file in
// src/assets/hero/ can later be replaced by a final illustration (SVG/PNG/WebP)
// drawn in the same frame, without changing the code.

import { mkdirSync, writeFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const OUT = join(dirname(fileURLToPath(import.meta.url)), '..', 'src', 'assets', 'hero')
mkdirSync(OUT, { recursive: true })

const W = 1600
const H = 900
const VP = { x: 800, y: 430 }

// ---- Palette (approved Fiesta colours + deeper tones for shading) ----
const C = {
  ivory: '#FFFDF9', beige: '#F5EBDD', beigeDeep: '#E9D9C4', floor: '#EFE1CE',
  blush: '#EFC6CE', blushDeep: '#DFA1AF', blushDark: '#C98293',
  butter: '#F6DFA6', butterDeep: '#EBC877', butterDark: '#D4AA52',
  lavender: '#D9C5E8', lavenderDeep: '#BFA3D6', lavenderDark: '#9F82BC',
  sage: '#C9D9C5', sageDeep: '#A3BF9D', sageDark: '#7F9F79',
  wood: '#CFAE92', woodDeep: '#B08D72', ink: '#3B2A22', choco: '#8A5A44', chocoDark: '#6B4332',
  champagne: '#E8D5BC', champagneDeep: '#D6BC98', gold: '#D9B26A',
  white: '#FFFFFF',
}

const svg = (body, { w = W, h = H } = {}) =>
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="${w}" height="${h}" aria-hidden="true">${body}</svg>\n`
const write = (name, content) => writeFileSync(join(OUT, name), content)

// ---------------------------------------------------------------------------
// Primitives
// ---------------------------------------------------------------------------

const shadow = (cx, cy, rx, ry = rx * 0.18, o = 0.12) =>
  `<ellipse cx="${cx}" cy="${cy}" rx="${rx}" ry="${ry}" fill="${C.ink}" opacity="${o}"/>`

function balloon(cx, cy, r, fill, { string = true, stringLen = r * 2.2, shine = true } = {}) {
  const h = r * 1.18
  return `<g>
    ${string ? `<path d="M${cx} ${cy + h + 6} q ${r * 0.25} ${stringLen * 0.5} 0 ${stringLen}" fill="none" stroke="${C.ink}" stroke-opacity=".28" stroke-width="2"/>` : ''}
    <ellipse cx="${cx}" cy="${cy}" rx="${r}" ry="${h}" fill="${fill}"/>
    <path d="M${cx - 7} ${cy + h + 8} L${cx} ${cy + h - 2} L${cx + 7} ${cy + h + 8} Z" fill="${fill}"/>
    ${shine ? `<ellipse cx="${cx - r * 0.38}" cy="${cy - h * 0.42}" rx="${r * 0.17}" ry="${h * 0.26}" fill="${C.white}" opacity=".7" transform="rotate(-22 ${cx - r * 0.38} ${cy - h * 0.42})"/>` : ''}
  </g>`
}

function flower(cx, cy, r, petal, center = C.butterDeep) {
  let p = ''
  for (let i = 0; i < 6; i++) {
    const a = (i / 6) * Math.PI * 2
    p += `<circle cx="${(cx + Math.cos(a) * r * 0.62).toFixed(1)}" cy="${(cy + Math.sin(a) * r * 0.62).toFixed(1)}" r="${(r * 0.5).toFixed(1)}" fill="${petal}"/>`
  }
  return `<g>${p}<circle cx="${cx}" cy="${cy}" r="${r * 0.38}" fill="${center}"/></g>`
}

function leaf(x, y, len, angle, fill = C.sageDeep) {
  return `<ellipse cx="${x}" cy="${y}" rx="${len}" ry="${len * 0.38}" fill="${fill}" transform="rotate(${angle} ${x} ${y})"/>`
}

/* Striped awning with a scalloped edge. */
function awning(x, y, w, h, color, alt = C.ivory) {
  const stripes = 8
  const sw = w / stripes
  let s = ''
  for (let i = 0; i < stripes; i++) {
    s += `<rect x="${(x + i * sw).toFixed(1)}" y="${y}" width="${(sw + 0.5).toFixed(1)}" height="${h}" fill="${i % 2 ? alt : color}"/>`
  }
  let scallop = ''
  for (let i = 0; i < stripes; i++) {
    const cx = x + i * sw + sw / 2
    scallop += `<path d="M${(cx - sw / 2).toFixed(1)} ${y + h} a ${(sw / 2).toFixed(1)} ${(sw / 2.6).toFixed(1)} 0 0 0 ${sw.toFixed(1)} 0 Z" fill="${i % 2 ? alt : color}"/>`
  }
  return `<g>
    <rect x="${x - 10}" y="${y - 18}" width="${w + 20}" height="22" rx="8" fill="${color}"/>
    ${s}${scallop}
    <rect x="${x}" y="${y}" width="${w}" height="10" fill="${C.ink}" opacity=".06"/>
  </g>`
}

/* A market stall seen from the front: posts, awning, back panel, counter. */
function stall(x, w, theme, inside = '', counterTop = '') {
  const top = 250
  const counterY = 650
  return `<g>
    ${shadow(x + w / 2, 900, w * 0.55, 26, 0.10)}
    <rect x="${x + 14}" y="${top + 40}" width="${w - 28}" height="${counterY - top - 40}" fill="${C.ivory}"/>
    <rect x="${x + 14}" y="${top + 40}" width="${w - 28}" height="${counterY - top - 40}" fill="${theme.base}" opacity=".18"/>
    ${inside}
    <rect x="${x}" y="${top}" width="18" height="${900 - top}" rx="6" fill="${C.wood}"/>
    <rect x="${x + w - 18}" y="${top}" width="18" height="${900 - top}" rx="6" fill="${C.wood}"/>
    <rect x="${x - 6}" y="${counterY}" width="${w + 12}" height="26" rx="8" fill="${C.woodDeep}"/>
    <rect x="${x + 6}" y="${counterY + 26}" width="${w - 12}" height="${900 - counterY - 26}" fill="${theme.base}"/>
    <rect x="${x + 6}" y="${counterY + 26}" width="${w - 12}" height="18" fill="${theme.deep}" opacity=".5"/>
    ${counterTop}
    ${awning(x - 4, top - 30, w + 8, 74, theme.base)}
  </g>`
}

/* Garland of pennants hanging across the corridor (top of the frame). */
function bunting(colors, { y = 120, sag = 90, count = 22 } = {}) {
  let flags = ''
  for (let i = 0; i <= count; i++) {
    const t = i / count
    const x = t * W
    const yy = y + sag * 4 * t * (1 - t)
    flags += `<path d="M${(x - 22).toFixed(1)} ${yy.toFixed(1)} L${(x + 22).toFixed(1)} ${yy.toFixed(1)} L${x.toFixed(1)} ${(yy + 46).toFixed(1)} Z" fill="${colors[i % colors.length]}"/>`
  }
  return `<path d="M0 ${y} Q ${W / 2} ${y + sag * 2} ${W} ${y}" fill="none" stroke="${C.ink}" stroke-opacity=".25" stroke-width="3"/>${flags}`
}

/* Entrance arch of an area: two pillars and a beam, with a sign board (text is added in HTML). */
function gate(theme) {
  return `<g>
    ${shadow(150, 900, 90, 18)}${shadow(1450, 900, 90, 18)}
    <rect x="100" y="110" width="100" height="790" rx="14" fill="${theme.base}"/>
    <rect x="100" y="110" width="30" height="790" rx="12" fill="${C.white}" opacity=".35"/>
    <rect x="1400" y="110" width="100" height="790" rx="14" fill="${theme.base}"/>
    <rect x="1470" y="110" width="30" height="790" rx="12" fill="${theme.deep}" opacity=".5"/>
    <path d="M70 140 Q 800 -10 1530 140 L1530 190 Q 800 40 70 190 Z" fill="${theme.deep}"/>
    <path d="M70 140 Q 800 -10 1530 140" fill="none" stroke="${C.white}" stroke-opacity=".45" stroke-width="8"/>
    <line x1="700" y1="88" x2="700" y2="150" stroke="${C.woodDeep}" stroke-width="5"/>
    <line x1="900" y1="88" x2="900" y2="150" stroke="${C.woodDeep}" stroke-width="5"/>
    <rect x="560" y="140" width="480" height="96" rx="22" fill="${C.ivory}" stroke="${theme.deep}" stroke-width="6"/>
    ${balloon(118, 120, 34, theme.base === C.blush ? C.lavender : C.blush, { string: false })}
    ${balloon(165, 96, 30, C.butter, { string: false })}
    ${balloon(1482, 120, 34, theme.base === C.sage ? C.lavender : C.sage, { string: false })}
    ${balloon(1435, 96, 30, theme.base === C.blush ? C.butter : C.blush, { string: false })}
  </g>`
}

// ---------------------------------------------------------------------------
// Props for each area
// ---------------------------------------------------------------------------

function cake(cx, base, s = 1, colors = [C.blush, C.ivory, C.butter]) {
  const tiers = [[120, 70], [92, 62], [64, 54]].map(([w, h]) => [w * s, h * s])
  let y = base
  let out = `<rect x="${cx - 80 * s}" y="${base}" width="${160 * s}" height="${10 * s}" rx="${5 * s}" fill="${C.white}"/>
    <rect x="${cx - 10 * s}" y="${base + 10 * s}" width="${20 * s}" height="${40 * s}" fill="${C.white}"/>
    <rect x="${cx - 50 * s}" y="${base + 48 * s}" width="${100 * s}" height="${10 * s}" rx="${5 * s}" fill="${C.white}"/>`
  tiers.forEach(([w, h], i) => {
    y -= h
    const color = colors[i % colors.length]
    let drip = ''
    for (let k = 0; k < 6; k++) drip += `<circle cx="${(cx - w / 2 + (k + 0.5) * (w / 6)).toFixed(1)}" cy="${(y + 8 * s).toFixed(1)}" r="${(w / 12).toFixed(1)}" fill="${C.ivory}"/>`
    out += `<rect x="${cx - w / 2}" y="${y}" width="${w}" height="${h}" rx="${8 * s}" fill="${color}"/>${drip}
      <rect x="${cx - w / 2}" y="${y}" width="${w}" height="${10 * s}" rx="${5 * s}" fill="${C.ivory}"/>`
  })
  for (let k = -1; k <= 1; k++) {
    out += `<rect x="${cx + k * 16 * s - 3 * s}" y="${y - 26 * s}" width="${6 * s}" height="${26 * s}" rx="${3 * s}" fill="${k ? C.lavender : C.sage}"/>
      <ellipse cx="${cx + k * 16 * s}" cy="${y - 32 * s}" rx="${5 * s}" ry="${8 * s}" fill="${C.butterDeep}"/>`
  }
  return out
}

function cupcake(cx, base, color, s = 1) {
  return `<path d="M${cx - 26 * s} ${base - 40 * s} L${cx + 26 * s} ${base - 40 * s} L${cx + 19 * s} ${base} L${cx - 19 * s} ${base} Z" fill="${C.wood}"/>
    <circle cx="${cx}" cy="${base - 52 * s}" r="${26 * s}" fill="${color}"/>
    <circle cx="${cx}" cy="${base - 72 * s}" r="${16 * s}" fill="${color}"/>
    <circle cx="${cx}" cy="${base - 90 * s}" r="${7 * s}" fill="${C.blushDark}"/>`
}

function macarons(x, base, s = 1) {
  const colors = [C.blush, C.lavender, C.butter, C.sage]
  let out = ''
  colors.forEach((c, i) => {
    const y = base - i * 22 * s
    out += `<ellipse cx="${x}" cy="${y}" rx="${30 * s}" ry="${10 * s}" fill="${c}"/><rect x="${x - 28 * s}" y="${y - 6 * s}" width="${56 * s}" height="${5 * s}" fill="${C.ivory}"/>`
  })
  return out
}

function chocolate(x, y, s = 1) {
  let squares = ''
  for (let r = 0; r < 3; r++) for (let c = 0; c < 4; c++) {
    squares += `<rect x="${x + 6 * s + c * 24 * s}" y="${y + 6 * s + r * 24 * s}" width="${20 * s}" height="${20 * s}" rx="${3 * s}" fill="${C.chocoDark}"/>`
  }
  return `<rect x="${x}" y="${y}" width="${102 * s}" height="${80 * s}" rx="${6 * s}" fill="${C.choco}"/>${squares}
    <rect x="${x - 6 * s}" y="${y + 44 * s}" width="${114 * s}" height="${40 * s}" rx="${4 * s}" fill="${C.butter}"/>`
}

function giftBox(x, base, w, h, color, ribbon) {
  return `<rect x="${x}" y="${base - h}" width="${w}" height="${h}" rx="6" fill="${color}"/>
    <rect x="${x - 6}" y="${base - h - 4}" width="${w + 12}" height="${h * 0.22}" rx="6" fill="${color}"/>
    <rect x="${x - 6}" y="${base - h - 4}" width="${w + 12}" height="${h * 0.22}" rx="6" fill="${C.white}" opacity=".18"/>
    <rect x="${x + w / 2 - 8}" y="${base - h - 4}" width="16" height="${h + 4}" fill="${ribbon}"/>
    <ellipse cx="${x + w / 2 - 18}" cy="${base - h - 14}" rx="20" ry="12" fill="${ribbon}" transform="rotate(-20 ${x + w / 2 - 18} ${base - h - 14})"/>
    <ellipse cx="${x + w / 2 + 18}" cy="${base - h - 14}" rx="20" ry="12" fill="${ribbon}" transform="rotate(20 ${x + w / 2 + 18} ${base - h - 14})"/>`
}

function cards(x, y, colors) {
  return colors.map((c, i) => `<g transform="rotate(${-8 + i * 7} ${x + i * 30 + 50} ${y + 70})">
    <rect x="${x + i * 30}" y="${y}" width="100" height="140" rx="6" fill="${C.ivory}" stroke="${c}" stroke-width="5"/>
    <rect x="${x + i * 30 + 20}" y="${y + 30}" width="60" height="8" rx="4" fill="${c}"/>
    <rect x="${x + i * 30 + 28}" y="${y + 50}" width="44" height="6" rx="3" fill="${c}" opacity=".6"/>
    ${flowerSmall(x + i * 30 + 50, y + 100, c)}
  </g>`).join('')
}
const flowerSmall = (cx, cy, c) => flower(cx, cy, 14, c, C.butterDeep)

function printer(x, base) {
  return `<rect x="${x}" y="${base - 110}" width="200" height="110" rx="16" fill="${C.ivory}"/>
    <rect x="${x + 20}" y="${base - 150}" width="160" height="50" rx="6" fill="${C.white}"/>
    <rect x="${x + 36}" y="${base - 140}" width="90" height="8" rx="4" fill="${C.lavenderDeep}"/>
    <rect x="${x + 36}" y="${base - 124}" width="60" height="6" rx="3" fill="${C.blushDeep}"/>
    <rect x="${x + 16}" y="${base - 70}" width="168" height="12" rx="6" fill="${C.lavenderDeep}"/>
    <circle cx="${x + 170}" cy="${base - 90}" r="7" fill="${C.sageDeep}"/>`
}

function ribbonRoll(cx, base, color) {
  return `<ellipse cx="${cx}" cy="${base - 30}" rx="34" ry="30" fill="${color}"/><ellipse cx="${cx}" cy="${base - 30}" rx="12" ry="11" fill="${C.ivory}"/>
    <path d="M${cx + 20} ${base - 6} q 30 10 50 0" fill="none" stroke="${color}" stroke-width="10" stroke-linecap="round"/>`
}

function favorBag(x, base, color) {
  return `<path d="M${x} ${base} L${x + 8} ${base - 90} L${x + 82} ${base - 90} L${x + 90} ${base} Z" fill="${color}"/>
    <path d="M${x + 26} ${base - 90} q 19 -34 38 0" fill="none" stroke="${C.woodDeep}" stroke-width="5"/>
    ${flower(x + 45, base - 45, 16, C.ivory, C.butterDeep)}`
}

function camera(cx, cy, s = 1) {
  return `<rect x="${cx - 70 * s}" y="${cy - 40 * s}" width="${140 * s}" height="${86 * s}" rx="${14 * s}" fill="${C.ink}" opacity=".85"/>
    <rect x="${cx - 40 * s}" y="${cy - 58 * s}" width="${50 * s}" height="${22 * s}" rx="${6 * s}" fill="${C.ink}" opacity=".85"/>
    <circle cx="${cx}" cy="${cy + 3 * s}" r="${32 * s}" fill="${C.sageDeep}"/>
    <circle cx="${cx}" cy="${cy + 3 * s}" r="${20 * s}" fill="${C.ink}" opacity=".85"/>
    <circle cx="${cx - 7 * s}" cy="${cy - 4 * s}" r="${6 * s}" fill="${C.white}" opacity=".7"/>
    <circle cx="${cx + 50 * s}" cy="${cy - 24 * s}" r="${6 * s}" fill="${C.blush}"/>`
}

function tripod(cx, top, base) {
  return `<line x1="${cx}" y1="${top}" x2="${cx - 70}" y2="${base}" stroke="${C.ink}" stroke-opacity=".6" stroke-width="8" stroke-linecap="round"/>
    <line x1="${cx}" y1="${top}" x2="${cx + 70}" y2="${base}" stroke="${C.ink}" stroke-opacity=".6" stroke-width="8" stroke-linecap="round"/>
    <line x1="${cx}" y1="${top}" x2="${cx}" y2="${base}" stroke="${C.ink}" stroke-opacity=".6" stroke-width="8" stroke-linecap="round"/>`
}

function softbox(cx, top, base, flip = 1) {
  return `<line x1="${cx}" y1="${top + 60}" x2="${cx}" y2="${base}" stroke="${C.ink}" stroke-opacity=".55" stroke-width="7"/>
    <line x1="${cx}" y1="${base - 4}" x2="${cx - 50}" y2="${base}" stroke="${C.ink}" stroke-opacity=".55" stroke-width="7"/>
    <line x1="${cx}" y1="${base - 4}" x2="${cx + 50}" y2="${base}" stroke="${C.ink}" stroke-opacity=".55" stroke-width="7"/>
    <path d="M${cx - 80 * flip} ${top} L${cx + 60 * flip} ${top - 30} L${cx + 60 * flip} ${top + 150} L${cx - 80 * flip} ${top + 120} Z" fill="${C.ink}" opacity=".75"/>
    <path d="M${cx + 60 * flip} ${top - 30} L${cx + 90 * flip} ${top - 12} L${cx + 90 * flip} ${top + 132} L${cx + 60 * flip} ${top + 150} Z" fill="${C.ivory}"/>
    <ellipse cx="${cx + 140 * flip}" cy="${top + 60}" rx="90" ry="110" fill="${C.butter}" opacity=".25"/>`
}

function frame(x, y, w, h, color, inner) {
  return `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="6" fill="${C.ivory}" stroke="${color}" stroke-width="10"/>
    <rect x="${x + 14}" y="${y + 14}" width="${w - 28}" height="${h - 28}" fill="${inner}"/>
    <circle cx="${x + w * 0.35}" cy="${y + h * 0.42}" r="${Math.min(w, h) * 0.12}" fill="${C.ivory}" opacity=".8"/>
    <path d="M${x + 14} ${y + h - 14} L${x + w * 0.45} ${y + h * 0.55} L${x + w - 14} ${y + h - 14} Z" fill="${C.ivory}" opacity=".6"/>`
}

// ---------------------------------------------------------------------------
// Areas (order of the walk)
// ---------------------------------------------------------------------------

const THEMES = {
  decoration: { base: C.blush, deep: C.blushDeep },
  sweets: { base: C.butter, deep: C.butterDeep },
  gifts: { base: C.lavender, deep: C.lavenderDeep },
  photo: { base: C.sage, deep: C.sageDeep },
  catering: { base: C.champagne, deep: C.champagneDeep },
}

const areas = {
  decoration: {
    stalls: () => {
      const t = THEMES.decoration
      // Left: flower wall stall. Right: balloon stall.
      let wall = ''
      for (let r = 0; r < 4; r++) for (let c = 0; c < 4; c++) {
        wall += flower(110 + c * 100 + (r % 2) * 40, 330 + r * 80, 34, [C.blush, C.ivory, C.lavender, C.blushDeep][(r + c) % 4])
      }
      const left = stall(40, 480, t, wall, `${vase(150, 650, C.lavender)}${vase(400, 650, C.sage)}`)
      const right = stall(1080, 480, t,
        `${balloon(1190, 380, 50, C.blush)}${balloon(1300, 340, 56, C.butter)}${balloon(1420, 390, 50, C.lavender)}${balloon(1250, 470, 44, C.sage)}${balloon(1370, 480, 46, C.blushDeep)}`,
        `${giftBoxSmallRow(1130)}`)
      return left + right
    },
    near: () => {
      // Balloon arch at the edges of the corridor and big flower pots in the foreground.
      let arch = ''
      const colors = [C.blush, C.ivory, C.lavender, C.butter, C.blushDeep, C.sage]
      for (let i = 0; i < 13; i++) {
        const a = Math.PI * (i / 12)
        arch += balloon(800 - Math.cos(a) * 760, 900 - Math.sin(a) * 760, 46, colors[i % colors.length], { string: false })
      }
      return arch + pot(60, 900) + pot(1440, 900)
    },
    hanging: () => bunting([C.blush, C.ivory, C.lavender, C.butter], { y: 60, sag: 70 }),
  },
  sweets: {
    stalls: () => {
      const t = THEMES.sweets
      const left = stall(40, 480, t,
        `<rect x="70" y="372" width="420" height="16" rx="8" fill="${C.wood}"/><rect x="70" y="470" width="420" height="16" rx="8" fill="${C.wood}"/>
         ${macarons(110, 362)}${macarons(190, 362, 0.9)}${chocolate(260, 296, 0.9)}${macarons(420, 362)}
         ${jar(120, 465, C.blush)}${jar(220, 465, C.lavender)}${jar(320, 465, C.sage)}${jar(420, 465, C.butter)}`,
        `${cake(280, 650 - 58 * 0.6, 0.6)}${cupcake(420, 650, C.lavender, 0.8)}${cupcake(140, 650, C.blush, 0.8)}`)
      const right = stall(1080, 480, t,
        `<rect x="1110" y="440" width="420" height="16" rx="8" fill="${C.wood}"/>
         ${cupcake(1160, 440, C.blush)}${cupcake(1240, 440, C.lavender)}${cupcake(1320, 440, C.butter)}${cupcake(1400, 440, C.sage)}${cupcake(1480, 440, C.blush)}`,
        `${cake(1200, 650 - 46, 0.8, [C.lavender, C.ivory, C.blush])}${chocolate(1340, 570, 0.8)}`)
      return left + right
    },
    near: () => `${dessertCart(30)}${dessertCart(1330, true)}`,
    hanging: () => bunting([C.butter, C.ivory, C.blush, C.butterDeep], { y: 60, sag: 70 }),
  },
  gifts: {
    stalls: () => {
      const t = THEMES.gifts
      const left = stall(40, 480, t,
        `<rect x="70" y="440" width="420" height="16" rx="8" fill="${C.wood}"/>${cards(90, 290, [C.blushDeep, C.lavenderDeep, C.sageDeep])}
         ${ribbonRoll(370, 440, C.blush)}${ribbonRoll(450, 440, C.sage)}`,
        `${printer(110, 650)}${favorBag(350, 650, C.blush)}`)
      const right = stall(1080, 480, t,
        `${giftBox(1120, 470, 110, 100, C.blush, C.lavenderDeep)}${giftBox(1260, 470, 120, 130, C.butter, C.blushDeep)}${giftBox(1410, 470, 100, 90, C.sage, C.butterDeep)}
         <rect x="1110" y="470" width="420" height="16" rx="8" fill="${C.wood}"/>`,
        `${giftBox(1140, 650, 90, 80, C.lavender, C.blushDeep)}${giftBox(1260, 650, 130, 110, C.ivory, C.lavenderDeep)}${favorBag(1420, 650, C.butter)}`)
      return left + right
    },
    near: () => `${giftBox(60, 900, 170, 150, C.blush, C.lavenderDeep)}${giftBox(250, 900, 120, 100, C.butter, C.blushDeep)}
      ${giftBox(1390, 900, 170, 160, C.lavender, C.butterDeep)}${giftBox(1240, 900, 120, 96, C.sage, C.blushDeep)}`,
    hanging: () => bunting([C.lavender, C.ivory, C.blush, C.lavenderDeep], { y: 60, sag: 70 }),
  },
  photo: {
    stalls: () => {
      const t = THEMES.photo
      const left = stall(40, 480, t,
        `${frame(80, 300, 150, 120, C.blushDeep, C.lavender)}${frame(260, 290, 200, 140, C.sageDeep, C.butter)}${frame(110, 450, 170, 120, C.lavenderDeep, C.blush)}${frame(310, 460, 140, 110, C.butterDeep, C.sage)}`,
        `${camera(280, 610, 0.8)}`)
      const right = stall(1080, 480, t,
        // Studio backdrop with a ring light.
        `<path d="M1110 300 L1530 300 L1530 640 Q 1320 600 1110 640 Z" fill="${C.blush}"/>
         <circle cx="1320" cy="440" r="90" fill="none" stroke="${C.ivory}" stroke-width="18"/>
         <circle cx="1320" cy="440" r="90" fill="none" stroke="${C.butter}" stroke-width="6" opacity=".8"/>`,
        `${frame(1150, 560, 120, 90, C.lavenderDeep, C.sage)}${frame(1390, 560, 120, 90, C.blushDeep, C.butter)}`)
      return left + right
    },
    near: () => `${softbox(170, 330, 900)}${tripod(1400, 560, 900)}${camera(1400, 520, 1.1)}`,
    hanging: () => bunting([C.sage, C.ivory, C.lavender, C.sageDeep], { y: 60, sag: 70 }),
  },
  catering: {
    stalls: () => {
      const t = THEMES.catering
      // Left: buffet with chafing dishes and canapé trays. Right: Arabic coffee & tea corner.
      const left = stall(40, 480, t,
        `<rect x="70" y="440" width="420" height="16" rx="8" fill="${C.wood}"/>
         ${canapeTray(150, 350, 120, [C.blush, C.sage, C.butter])}${canapeTray(370, 350, 120, [C.lavender, C.butter, C.blushDeep])}
         ${cloche(160, 440, 0.9, C.ivory)}${cloche(270, 440, 0.75, C.champagne)}${cloche(380, 440, 0.9, C.ivory)}`,
        `${chafing(80, 650, 180)}${chafing(290, 650, 180)}`)
      const right = stall(1080, 480, t,
        `<rect x="1110" y="430" width="420" height="16" rx="8" fill="${C.wood}"/>
         ${[1150, 1210, 1270, 1330, 1390, 1450].map((x, i) => cup(x, 430, [C.ivory, C.sage, C.ivory, C.blush, C.ivory, C.lavender][i])).join('')}
         ${canapeTray(1320, 330, 150, [C.choco, C.butterDeep, C.choco])}`,
        `${dallah(1180, 650, 1)}${tieredStand(1320, 650)}${dallah(1460, 650, 0.8)}`)
      return left + right
    },
    near: () => `${cateringCart(30)}${cateringCart(1330, true)}`,
    hanging: () => bunting([C.champagne, C.ivory, C.sage, C.butter], { y: 60, sag: 70 }),
  },
}

/* Serving cloche on a plate. */
function cloche(cx, base, s, color) {
  return `<ellipse cx="${cx}" cy="${base - 4 * s}" rx="${62 * s}" ry="${9 * s}" fill="${C.white}"/>
    <path d="M${cx - 52 * s} ${base - 8 * s} Q${cx - 52 * s} ${base - 82 * s} ${cx} ${base - 82 * s} Q${cx + 52 * s} ${base - 82 * s} ${cx + 52 * s} ${base - 8 * s} Z" fill="${color}" stroke="${C.champagneDeep}" stroke-width="${3 * s}"/>
    <path d="M${cx - 32 * s} ${base - 26 * s} Q${cx - 30 * s} ${base - 62 * s} ${cx - 4 * s} ${base - 70 * s}" fill="none" stroke="${C.white}" stroke-width="${6 * s}" stroke-linecap="round" opacity=".8"/>
    <circle cx="${cx}" cy="${base - 88 * s}" r="${9 * s}" fill="${C.gold}"/>`
}

/* Chafing dish: a long tray on legs with a rolled lid. */
function chafing(x, base, w) {
  return `<rect x="${x + 14}" y="${base - 40}" width="8" height="40" fill="${C.woodDeep}"/><rect x="${x + w - 22}" y="${base - 40}" width="8" height="40" fill="${C.woodDeep}"/>
    <rect x="${x}" y="${base - 66}" width="${w}" height="30" rx="8" fill="${C.gold}"/>
    <path d="M${x + 6} ${base - 66} Q${x + w / 2} ${base - 128} ${x + w - 6} ${base - 66} Z" fill="${C.ivory}" stroke="${C.champagneDeep}" stroke-width="3"/>
    <rect x="${x + w / 2 - 18}" y="${base - 108}" width="36" height="8" rx="4" fill="${C.gold}"/>
    <ellipse cx="${x + w / 2}" cy="${base - 18}" rx="14" ry="6" fill="${C.butter}" opacity=".7"/>`
}

/* Oval tray of small canapés. */
function canapeTray(cx, y, w, colors) {
  let bites = ''
  for (let i = 0; i < 7; i++) {
    const bx = cx - w / 2 + 16 + i * ((w - 32) / 6)
    bites += `<rect x="${(bx - 9).toFixed(1)}" y="${y - 14}" width="18" height="10" rx="3" fill="${C.wood}"/><circle cx="${bx.toFixed(1)}" cy="${y - 17}" r="7" fill="${colors[i % colors.length]}"/>`
  }
  return `<ellipse cx="${cx}" cy="${y}" rx="${w / 2 + 10}" ry="10" fill="${C.white}" stroke="${C.champagneDeep}" stroke-width="3"/>${bites}`
}

/* Small coffee cup (finjan) on a saucer. */
function cup(cx, base, color) {
  return `<ellipse cx="${cx}" cy="${base - 3}" rx="24" ry="5" fill="${C.white}"/>
    <path d="M${cx - 16} ${base - 38} H${cx + 16} L${cx + 12} ${base - 6} H${cx - 12} Z" fill="${color}" stroke="${C.champagneDeep}" stroke-width="2"/>
    <rect x="${cx - 16}" y="${base - 38}" width="32" height="6" rx="3" fill="${C.gold}"/>`
}

/* Dallah — the Arabic coffee pot — in gold. */
function dallah(cx, base, s) {
  return `<ellipse cx="${cx}" cy="${base - 4 * s}" rx="${46 * s}" ry="${7 * s}" fill="${C.ink}" opacity=".08"/>
    <path d="M${cx - 34 * s} ${base} Q${cx - 50 * s} ${base - 50 * s} ${cx - 24 * s} ${base - 78 * s} L${cx - 16 * s} ${base - 120 * s} H${cx + 16 * s} L${cx + 24 * s} ${base - 78 * s} Q${cx + 50 * s} ${base - 50 * s} ${cx + 34 * s} ${base} Z" fill="${C.gold}"/>
    <path d="M${cx - 30 * s} ${base - 70 * s} Q${cx - 74 * s} ${base - 96 * s} ${cx - 86 * s} ${base - 140 * s}" fill="none" stroke="${C.gold}" stroke-width="${10 * s}" stroke-linecap="round"/>
    <path d="M${cx + 26 * s} ${base - 108 * s} Q${cx + 66 * s} ${base - 96 * s} ${cx + 40 * s} ${base - 40 * s}" fill="none" stroke="${C.champagneDeep}" stroke-width="${7 * s}"/>
    <path d="M${cx - 22 * s} ${base - 120 * s} Q${cx} ${base - 160 * s} ${cx + 22 * s} ${base - 120 * s} Z" fill="${C.butterDeep}"/>
    <circle cx="${cx}" cy="${base - 156 * s}" r="${7 * s}" fill="${C.butterDeep}"/>
    <path d="M${cx - 18 * s} ${base - 40 * s} Q${cx - 22 * s} ${base - 66 * s} ${cx - 10 * s} ${base - 76 * s}" fill="none" stroke="${C.white}" stroke-width="${5 * s}" stroke-linecap="round" opacity=".6"/>`
}

/* Three-tier serving stand with sweets and canapés. */
function tieredStand(cx, base) {
  const tiers = [[150, 0, [C.blush, C.sage, C.butter]], [116, 70, [C.lavender, C.blushDeep, C.butterDeep]], [82, 136, [C.sage, C.blush]]]
  let out = `<rect x="${cx - 4}" y="${base - 190}" width="8" height="190" fill="${C.gold}"/><circle cx="${cx}" cy="${base - 196}" r="9" fill="${C.gold}"/>`
  tiers.forEach(([w, up, colors]) => {
    const y = base - 10 - up
    let bites = ''
    for (let i = 0; i < 5; i++) bites += `<circle cx="${(cx - w / 2 + 16 + i * ((w - 32) / 4)).toFixed(1)}" cy="${y - 9}" r="8" fill="${colors[i % colors.length]}"/>`
    out += `<ellipse cx="${cx}" cy="${y}" rx="${w / 2}" ry="8" fill="${C.white}" stroke="${C.champagneDeep}" stroke-width="3"/>${bites}`
  })
  return out
}

/* Serving cart with a cloche and a teapot, at the sides of the corridor. */
function cateringCart(x, flip = false) {
  const w = 240
  return `<g ${flip ? `transform="translate(${2 * x + w} 0) scale(-1 1)"` : ''}>
    ${shadow(x + w / 2, 900, 130, 20)}
    <rect x="${x}" y="700" width="${w}" height="16" rx="8" fill="${C.gold}"/>
    <rect x="${x}" y="800" width="${w}" height="16" rx="8" fill="${C.gold}"/>
    <rect x="${x + 10}" y="700" width="10" height="140" fill="${C.gold}"/><rect x="${x + w - 20}" y="700" width="10" height="140" fill="${C.gold}"/>
    <circle cx="${x + 30}" cy="862" r="24" fill="${C.woodDeep}"/><circle cx="${x + 30}" cy="862" r="9" fill="${C.ivory}"/>
    <circle cx="${x + w - 30}" cy="862" r="24" fill="${C.woodDeep}"/><circle cx="${x + w - 30}" cy="862" r="9" fill="${C.ivory}"/>
    ${cloche(x + 80, 700, 1, C.ivory)}
    ${cup(x + 180, 700, C.sage)}${cup(x + 120, 800, C.blush)}${cup(x + 180, 800, C.lavender)}
    <path d="M${x - 6} 700 Q${x - 40} 660 ${x - 30} 610" fill="none" stroke="${C.gold}" stroke-width="10" stroke-linecap="round"/>
  </g>`
}

function vase(cx, base, color) {
  return `<path d="M${cx - 34} ${base} L${cx - 44} ${base - 80} Q ${cx} ${base - 110} ${cx + 44} ${base - 80} L${cx + 34} ${base} Z" fill="${color}"/>
    ${leaf(cx - 30, base - 120, 34, -50)}${leaf(cx + 30, base - 120, 34, 50)}
    ${flower(cx - 26, base - 150, 26, C.blush)}${flower(cx + 24, base - 160, 24, C.ivory)}${flower(cx, base - 190, 28, C.blushDeep)}`
}

function pot(x, base) {
  return `<path d="M${x} ${base} L${x - 14} ${base - 120} L${x + 114} ${base - 120} L${x + 100} ${base} Z" fill="${C.wood}"/>
    <rect x="${x - 22}" y="${base - 136}" width="144" height="24" rx="10" fill="${C.woodDeep}"/>
    ${leaf(x + 20, base - 190, 60, -60)}${leaf(x + 80, base - 200, 60, 60)}${leaf(x + 50, base - 230, 54, -95, C.sageDark)}
    ${flower(x + 10, base - 250, 40, C.blush)}${flower(x + 95, base - 260, 36, C.lavender)}${flower(x + 52, base - 300, 42, C.ivory)}`
}

function jar(cx, base, color) {
  return `<rect x="${cx - 32}" y="${base - 80}" width="64" height="80" rx="16" fill="${C.white}" opacity=".85"/>
    <rect x="${cx - 26}" y="${base - 50}" width="52" height="44" rx="12" fill="${color}"/>
    <circle cx="${cx - 10}" cy="${base - 40}" r="7" fill="${C.ivory}" opacity=".7"/><circle cx="${cx + 10}" cy="${base - 22}" r="7" fill="${C.ivory}" opacity=".6"/>
    <rect x="${cx - 36}" y="${base - 92}" width="72" height="16" rx="6" fill="${C.woodDeep}"/>`
}

function giftBoxSmallRow(x) {
  return `${giftBox(x, 650, 80, 70, C.lavender, C.blushDeep)}${giftBox(x + 110, 650, 90, 90, C.butter, C.blushDeep)}${giftBox(x + 230, 650, 80, 64, C.sage, C.lavenderDeep)}`
}

function dessertCart(x, flip = false) {
  const w = 240
  return `<g ${flip ? `transform="translate(${2 * x + w} 0) scale(-1 1)"` : ''}>
    ${shadow(x + w / 2, 900, 130, 20)}
    <rect x="${x}" y="690" width="${w}" height="150" rx="16" fill="${C.butter}"/>
    <rect x="${x}" y="690" width="${w}" height="30" rx="12" fill="${C.butterDeep}"/>
    <circle cx="${x + 50}" cy="860" r="34" fill="${C.woodDeep}"/><circle cx="${x + 50}" cy="860" r="14" fill="${C.ivory}"/>
    <circle cx="${x + 190}" cy="860" r="34" fill="${C.woodDeep}"/><circle cx="${x + 190}" cy="860" r="14" fill="${C.ivory}"/>
    ${cake(x + 120, 690 - 58, 0.9, [C.blush, C.ivory, C.lavender])}
    <line x1="${x + 10}" y1="690" x2="${x + 10}" y2="470" stroke="${C.woodDeep}" stroke-width="8"/>
    ${awning(x - 20, 430, w + 40, 50, C.blush)}
  </g>`
}

// ---------------------------------------------------------------------------
// Static corridor background: wall, floor and perspective lines to the vanishing point.
// Lines parallel to the walk stay put while the camera moves forward, so they can be static.
// ---------------------------------------------------------------------------

function corridorBackground() {
  let rays = ''
  for (let x = -1600; x <= 3200; x += 200) {
    rays += `<line x1="${VP.x}" y1="${VP.y}" x2="${x}" y2="${H}" stroke="${C.ink}" stroke-opacity=".06" stroke-width="2"/>`
  }
  return svg(`
    <defs>
      <linearGradient id="sky" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="${C.ivory}"/><stop offset=".55" stop-color="#FBF3E8"/><stop offset="1" stop-color="${C.beige}"/>
      </linearGradient>
      <linearGradient id="floor" x1="0" y1="0" x2="0" y2="1">
        <stop offset="0" stop-color="${C.beigeDeep}"/><stop offset="1" stop-color="${C.floor}"/>
      </linearGradient>
      <radialGradient id="glow" cx="${VP.x}" cy="${VP.y}" r="520" gradientUnits="userSpaceOnUse">
        <stop offset="0" stop-color="${C.white}" stop-opacity=".95"/><stop offset="1" stop-color="${C.white}" stop-opacity="0"/>
      </radialGradient>
    </defs>
    <rect width="${W}" height="${H}" fill="url(#sky)"/>
    <rect y="${VP.y}" width="${W}" height="${H - VP.y}" fill="url(#floor)"/>
    ${rays}
    <rect width="${W}" height="${H}" fill="url(#glow)"/>
  `)
}

/* One floor line (a seam between floor tiles). Copies of it move toward the horizon. */
const floorLine = () => svg(`<rect x="-800" y="${H - 3}" width="${W + 1600}" height="5" fill="${C.ink}" opacity=".07"/>`)

/* Garland between two areas, coloured like the next area. */
const connector = (colors) => svg(bunting(colors, { y: 40, sag: 60, count: 26 }))

// ---------------------------------------------------------------------------
// Write files
// ---------------------------------------------------------------------------

write('corridor-bg.svg', corridorBackground())
write('floor-line.svg', floorLine())
for (const [key, area] of Object.entries(areas)) {
  write(`${key}-gate.svg`, svg(gate(THEMES[key])))
  write(`${key}-stalls.svg`, svg(area.stalls()))
  write(`${key}-near.svg`, svg(area.near()))
  write(`${key}-hanging.svg`, svg(area.hanging()))
}
write('connector-sweets.svg', connector([C.butter, C.ivory, C.blush]))
write('connector-gifts.svg', connector([C.lavender, C.ivory, C.butter]))
write('connector-photo.svg', connector([C.sage, C.ivory, C.lavender]))
write('connector-catering.svg', connector([C.champagne, C.ivory, C.sage]))
// The final scene is now the horizontal market street (src/components/home/MarketStreet.jsx),
// drawn in React so its shop signs follow the site language; the old circular overhead map is gone.
console.log('Hero art written to', OUT)
