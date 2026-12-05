import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'

/*
 * The Fiesta market street (hero redesign 2026-12-04): five illustrated storefronts side by side
 * on one pavement — Decoration Wonderland, Photographer Studio, Sweet Market, Printing & Gifts,
 * Catering Corner.
 * Clickable (approved 2026-12-04, street only — the hero walk stays display-only): each shop opens
 * the Services page filtered to its category; Printing & Gifts asks "Printing or Gifts?" on hover,
 * tap or keyboard focus, then filters by the answer. The drawing itself stays aria-hidden; the
 * links laid over it carry the names.
 *
 * Drawn in a 1600×600 frame. Every shop shares the same body, cornice line, sign, awning,
 * window and door so the street reads as one place; each one has its own roof and window display.
 * Signs are SVG text in the site's display font, so they follow the chosen language.
 */

const C = {
  ink: '#3B2A22', ivory: '#FFFDF9', beige: '#F5EBDD', beigeDeep: '#E6D3B8',
  blush: '#EFC6CE', blushDeep: '#DFA1AF', blushLight: '#F9E4E8',
  lav: '#D9C5E8', lavDeep: '#BFA3D6', lavLight: '#F1E9F7',
  butter: '#F6DFA6', butterDeep: '#E8C877', butterLight: '#FCF2D8',
  sage: '#C9D9C5', sageDeep: '#A9C0A3', sageLight: '#E8EFE5',
}

const SHOP_W = 288
const GAP = 15
const START_X = 50
const GROUND = 540

/* Striped awning with a scalloped edge. */
function Awning({ y, a, b, edge }) {
  const n = 9
  const x0 = 18
  const sw = 252 / n
  const h = 30
  return (
    <g>
      <rect x={x0 - 4} y={y - 8} width={260} height={9} rx={3} fill={edge} />
      {Array.from({ length: n }, (_, i) => (
        <g key={i}>
          <rect x={x0 + i * sw} y={y} width={sw + 0.5} height={h} fill={i % 2 ? b : a} />
          <path d={`M${x0 + i * sw} ${y + h} A${sw / 2} ${sw / 2} 0 0 0 ${x0 + (i + 1) * sw} ${y + h} Z`} fill={i % 2 ? b : a} />
        </g>
      ))}
    </g>
  )
}

/* Body, cornice, sign, awning, door, sill and planter — the same for every shop. */
function Facade({ tone, light, deep, awningA, awningB, name, children, roundWindow = false }) {
  return (
    <g>
      <ellipse cx={144} cy={GROUND + 3} rx={152} ry={9} fill={C.ink} opacity={0.06} />
      <rect x={10} y={232} width={268} height={GROUND - 232} fill={light} />
      <rect x={10} y={232} width={12} height={GROUND - 232} fill={tone} />
      <rect x={266} y={232} width={12} height={GROUND - 232} fill={tone} />
      <rect x={4} y={224} width={280} height={12} rx={3} fill={deep} />

      <rect x={24} y={248} width={240} height={42} rx={21} fill={C.ivory} stroke={deep} strokeWidth={2} />
      <text x={144} y={276} textAnchor="middle" fontSize={22} fontWeight={600} fill={C.ink} style={{ fontFamily: 'var(--fx-font-display)' }}>{name}</text>

      <Awning y={312} a={awningA} b={awningB} edge={deep} />

      {/* Window (the display inside is drawn by each shop). */}
      {!roundWindow && <rect x={28} y={368} width={148} height={140} rx={10} fill={C.ivory} stroke={deep} strokeWidth={4} />}
      {children}
      {!roundWindow && <rect x={22} y={506} width={160} height={8} rx={3} fill={deep} />}
      <rect x={34} y={514} width={136} height={22} rx={5} fill={tone} />
      {[48, 70, 92, 114, 136, 156].map((cx, i) => <circle key={cx} cx={cx} cy={514} r={i % 2 ? 7 : 9} fill={i % 2 ? C.sageDeep : C.sage} />)}

      {/* Door with an arched top. */}
      <path d={`M192 ${GROUND} V408 A34 34 0 0 1 260 408 V${GROUND} Z`} fill={deep} />
      <path d="M201 474 V412 A25 25 0 0 1 251 412 V474 Z" fill={C.ivory} opacity={0.75} />
      <circle cx={250} cy={506} r={3.5} fill={C.ivory} />
      <rect x={184} y={GROUND - 8} width={84} height={8} rx={2} fill={C.beigeDeep} />
    </g>
  )
}

function DecorationShop({ name }) {
  const balloons = [[112, 96, C.blush], [176, 96, C.butter], [144, 72, C.lav], [128, 46, C.sage], [162, 42, C.blushDeep]]
  return (
    <g>
      {balloons.map(([x, y]) => <path key={`s${x}${y}`} d={`M${x} ${y + 22} Q${(x + 144) / 2 + 6} ${y + 60} 144 168`} stroke={C.ink} strokeOpacity={0.35} strokeWidth={1.5} fill="none" />)}
      {balloons.map(([x, y, fill]) => (
        <g key={`b${x}${y}`}>
          <ellipse cx={x} cy={y} rx={18} ry={22} fill={fill} />
          <ellipse cx={x - 6} cy={y - 8} rx={4} ry={6} fill={C.ivory} opacity={0.6} />
          <path d={`M${x - 4} ${y + 22} L${x} ${y + 27} L${x + 4} ${y + 22} Z`} fill={fill} />
        </g>
      ))}
      <path d="M10 228 V204 Q144 128 278 204 V228 Z" fill={C.blushLight} />
      <path d="M30 222 Q144 152 258 222" stroke={C.blushDeep} strokeWidth={3} fill="none" strokeDasharray="2 9" strokeLinecap="round" />
      <circle cx={144} cy={186} r={11} fill={C.blushDeep} />
      <path d="M144 180 l2.6 5.2 5.8 .8 -4.2 4 1 5.8 -5.2 -2.8 -5.2 2.8 1 -5.8 -4.2 -4 5.8 -.8 Z" fill={C.ivory} />
      <Facade tone={C.blush} light={C.blushLight} deep={C.blushDeep} awningA={C.blush} awningB={C.ivory} name={name}>
        {/* Balloon garland and a vase of flowers. */}
        {[[44, 390, C.blush], [62, 400, C.lav], [80, 406, C.butter], [98, 408, C.sage], [116, 406, C.blush], [134, 400, C.lav], [152, 390, C.butter], [162, 378, C.sage], [36, 378, C.butter]].map(([cx, cy, fill], i) => (
          <circle key={i} cx={cx} cy={cy} r={i % 2 ? 9 : 11} fill={fill} />
        ))}
        <rect x={90} y={460} width={26} height={40} rx={8} fill={C.lavDeep} />
        <path d="M103 462 V440 M103 452 L92 436 M103 452 L114 436" stroke={C.sageDeep} strokeWidth={3} strokeLinecap="round" />
        {[[103, 432, C.blushDeep], [90, 432, C.butter], [116, 432, C.blush]].map(([cx, cy, fill]) => <circle key={cx} cx={cx} cy={cy} r={7} fill={fill} />)}
      </Facade>
    </g>
  )
}

function PhotoShop({ name }) {
  return (
    <g>
      {/* Camera on the roof. */}
      <rect x={116} y={114} width={36} height={18} rx={5} fill={C.lavDeep} />
      <rect x={96} y={126} width={96} height={66} rx={14} fill={C.lavDeep} />
      <rect x={168} y={134} width={16} height={9} rx={2} fill={C.butter} />
      <circle cx={144} cy={160} r={25} fill={C.ivory} />
      <circle cx={144} cy={160} r={16} fill={C.ink} opacity={0.85} />
      <circle cx={138} cy={154} r={5} fill={C.ivory} opacity={0.8} />
      {/* Film-strip parapet. */}
      <rect x={10} y={196} width={268} height={30} fill={C.ink} opacity={0.82} />
      {Array.from({ length: 16 }, (_, i) => (
        <g key={i}>
          <rect x={16 + i * 16.4} y={199} width={8} height={5} rx={1} fill={C.ivory} />
          <rect x={16 + i * 16.4} y={217} width={8} height={5} rx={1} fill={C.ivory} />
        </g>
      ))}
      <Facade tone={C.lav} light={C.lavLight} deep={C.lavDeep} awningA={C.lav} awningB={C.ivory} name={name} roundWindow>
        {/* A lens-shaped window. */}
        <circle cx={102} cy={438} r={70} fill={C.ivory} stroke={C.lavDeep} strokeWidth={6} />
        <circle cx={102} cy={438} r={54} fill="none" stroke={C.lav} strokeWidth={5} />
        <circle cx={102} cy={438} r={38} fill={C.lavLight} />
        <circle cx={102} cy={438} r={22} fill={C.ink} opacity={0.8} />
        <path d="M84 426 L102 416 L120 426 L120 450 L102 460 L84 450 Z" fill="none" stroke={C.ivory} strokeOpacity={0.5} strokeWidth={2} />
        <circle cx={92} cy={428} r={6} fill={C.ivory} opacity={0.85} />
        <path d="M58 404 A56 56 0 0 1 96 382" stroke={C.ivory} strokeWidth={4} strokeLinecap="round" fill="none" opacity={0.9} />
      </Facade>
    </g>
  )
}

function SweetShop({ name }) {
  return (
    <g>
      <path d="M2 232 L144 128 L286 232 Z" fill={C.blush} />
      {/* Icing along the roof, with drips. */}
      <path d="M14 226 L144 136 L274 226" stroke={C.ivory} strokeWidth={10} strokeLinejoin="round" strokeLinecap="round" fill="none" />
      {[[40, 208], [72, 186], [104, 164], [184, 164], [216, 186], [248, 208]].map(([x, y]) => <ellipse key={x} cx={x} cy={y + 8} rx={5} ry={8} fill={C.ivory} />)}
      <path d="M144 120 Q150 104 160 100" stroke={C.sageDeep} strokeWidth={3} fill="none" strokeLinecap="round" />
      <circle cx={144} cy={124} r={11} fill={C.blushDeep} />
      <circle cx={140} cy={120} r={3} fill={C.ivory} opacity={0.7} />
      <Facade tone={C.butter} light={C.butterLight} deep={C.butterDeep} awningA={C.butter} awningB={C.ivory} name={name}>
        {/* Tiered cake between macaron stacks. */}
        <rect x={98} y={484} width={8} height={16} fill={C.butterDeep} />
        <ellipse cx={102} cy={500} rx={34} ry={5} fill={C.butterDeep} />
        <ellipse cx={102} cy={484} rx={46} ry={5} fill={C.ivory} stroke={C.butterDeep} strokeWidth={2} />
        <rect x={64} y={454} width={76} height={30} rx={4} fill={C.blushLight} />
        <rect x={74} y={428} width={56} height={26} rx={4} fill={C.ivory} />
        <rect x={84} y={406} width={36} height={22} rx={4} fill={C.butterLight} stroke={C.butterDeep} strokeWidth={1.5} />
        <path d="M64 458 q6 8 12 0 q6 8 12 0 q6 8 12 0 q6 8 12 0 q6 8 12 0 q6 8 12 0 q4 6 4 0" fill={C.ivory} />
        <path d="M74 432 q7 8 14 0 q7 8 14 0 q7 8 14 0 q7 8 14 0" fill={C.blush} />
        <rect x={100} y={392} width={4} height={14} fill={C.lav} />
        <ellipse cx={102} cy={388} rx={3} ry={5} fill={C.butterDeep} />
        {[0, 1, 2].map((i) => (
          <g key={i}>
            <ellipse cx={44} cy={494 - i * 14} rx={12} ry={6} fill={[C.blush, C.lav, C.sage][i]} />
            <ellipse cx={160} cy={494 - i * 14} rx={12} ry={6} fill={[C.butter, C.blush, C.lav][i]} />
          </g>
        ))}
      </Facade>
    </g>
  )
}

function GiftsShop({ name }) {
  return (
    <g>
      {/* Gift on the roof. */}
      <ellipse cx={132} cy={106} rx={14} ry={8} fill={C.lavDeep} transform="rotate(-22 132 106)" />
      <ellipse cx={156} cy={106} rx={14} ry={8} fill={C.lavDeep} transform="rotate(22 156 106)" />
      <rect x={120} y={112} width={48} height={36} rx={4} fill={C.lav} />
      <rect x={140} y={112} width={8} height={36} fill={C.lavDeep} />
      <circle cx={144} cy={111} r={5} fill={C.lavDeep} />
      {/* Stepped gable. */}
      <path d="M10 232 V206 H40 V186 H70 V166 H100 V148 H188 V166 H218 V186 H248 V206 H278 V232 Z" fill={C.beige} stroke={C.beigeDeep} strokeWidth={2} />
      <circle cx={144} cy={192} r={14} fill={C.ivory} stroke={C.lavDeep} strokeWidth={3} />
      <path d="M136 192 H152 M144 184 V200" stroke={C.lavDeep} strokeWidth={2} />
      <Facade tone={C.beigeDeep} light={C.beige} deep={C.lavDeep} awningA={C.lav} awningB={C.ivory} name={name}>
        {/* Invitations on a string, gift boxes below. */}
        <path d="M34 384 Q102 398 170 384" stroke={C.ink} strokeOpacity={0.4} strokeWidth={1.5} fill="none" />
        {[[44, -6], [76, 4], [108, -3], [140, 5]].map(([x, r]) => (
          <g key={x} transform={`rotate(${r} ${x + 11} 392)`}>
            <rect x={x} y={390} width={22} height={30} rx={2} fill={C.ivory} stroke={C.lavDeep} strokeWidth={1.5} />
            <path d={`M${x + 5} ${399} H${x + 17} M${x + 5} ${405} H${x + 15} M${x + 5} ${411} H${x + 13}`} stroke={C.blushDeep} strokeWidth={1.5} />
          </g>
        ))}
        <rect x={40} y={452} width={52} height={48} rx={3} fill={C.blush} />
        <rect x={62} y={452} width={8} height={48} fill={C.ivory} />
        <rect x={50} y={432} width={32} height={20} rx={3} fill={C.butter} />
        <rect x={63} y={432} width={6} height={20} fill={C.ivory} />
        <rect x={98} y={466} width={36} height={34} rx={3} fill={C.sage} />
        <rect x={112} y={466} width={8} height={34} fill={C.ivory} />
        <rect x={140} y={446} width={30} height={54} rx={3} fill={C.lav} />
        <rect x={140} y={466} width={30} height={7} fill={C.ivory} />
      </Facade>
    </g>
  )
}

function CateringShop({ name }) {
  return (
    <g>
      {/* The roof is a serving cloche. */}
      <rect x={140} y={116} width={8} height={14} rx={2} fill={C.sageDeep} />
      <circle cx={144} cy={114} r={10} fill={C.sageDeep} />
      <path d="M26 230 Q26 132 144 132 Q262 132 262 230 Z" fill={C.sageLight} stroke={C.sageDeep} strokeWidth={3} />
      <path d="M58 206 Q66 160 118 148" stroke={C.ivory} strokeWidth={7} strokeLinecap="round" fill="none" opacity={0.9} />
      <Facade tone={C.sage} light={C.sageLight} deep={C.sageDeep} awningA={C.sage} awningB={C.ivory} name={name}>
        {/* A small buffet: platter with cloche, teapot, glasses. */}
        <rect x={36} y={462} width={132} height={8} rx={2} fill={C.sageDeep} />
        <path d="M36 470 H168 V492 q-11 10 -22 0 q-11 10 -22 0 q-11 10 -22 0 q-11 10 -22 0 q-11 10 -22 0 q-11 10 -22 0 Z" fill={C.ivory} />
        <ellipse cx={68} cy={460} rx={26} ry={4} fill={C.beigeDeep} />
        <path d="M46 458 Q46 428 68 428 Q90 428 90 458 Z" fill={C.ivory} stroke={C.sageDeep} strokeWidth={2} />
        <circle cx={68} cy={425} r={4} fill={C.sageDeep} />
        <ellipse cx={126} cy={446} rx={18} ry={15} fill={C.butter} />
        <path d="M142 440 Q154 434 156 424" stroke={C.butterDeep} strokeWidth={4} strokeLinecap="round" fill="none" />
        <path d="M110 440 Q100 446 108 454" stroke={C.butterDeep} strokeWidth={3} fill="none" />
        <rect x={120} y={428} width={12} height={5} rx={2} fill={C.butterDeep} />
        {[150, 162].map((x) => <path key={x} d={`M${x - 5} 438 H${x + 5} L${x + 2} 460 H${x - 2} Z`} fill={C.lavLight} stroke={C.lavDeep} strokeWidth={1.2} />)}
        {[[48, 396], [84, 388], [120, 392], [156, 386]].map(([x, y]) => (
          <g key={x}>
            <path d={`M${x - 8} ${y} H${x + 8}`} stroke={C.sageDeep} strokeWidth={2} />
            <path d={`M${x - 6} ${y} q6 8 12 0`} fill={C.blush} />
          </g>
        ))}
      </Facade>
    </g>
  )
}

/* Each shop opens the Services page filtered to its category. Printing & Gifts covers two categories, so it asks which one. */
const SHOPS = [
  { key: 'decoration', Shop: DecorationShop, category: 'decoration' },
  { key: 'photo', Shop: PhotoShop, category: 'photography', roundWindow: true },
  { key: 'sweets', Shop: SweetShop, category: 'sweets' },
  { key: 'gifts', Shop: GiftsShop, choices: ['printing', 'gifts'] },
  { key: 'catering', Shop: CateringShop, category: 'catering' },
]

/* Festival bunting strung across the whole street. */
function Bunting() {
  const colors = [C.blush, C.butter, C.lav, C.sage, C.blushDeep]
  const flags = []
  const curve = (t, x0, x1) => { // quadratic between two posts, sagging 34px
    const x = x0 + (x1 - x0) * t
    return [x, 18 + 4 * 34 * t * (1 - t)]
  }
  ;[[0, 800], [800, 1600]].forEach(([x0, x1], half) => {
    for (let i = 1; i < 20; i += 1) {
      const [x, y] = curve(i / 20, x0, x1)
      flags.push(<path key={`${half}-${i}`} d={`M${x - 11} ${y} L${x + 11} ${y} L${x} ${y + 24} Z`} fill={colors[(i + half * 2) % colors.length]} />)
    }
  })
  return (
    <g opacity={0.95}>
      <path d="M0 18 Q400 86 800 18 Q1200 86 1600 18" stroke={C.ink} strokeOpacity={0.3} strokeWidth={1.5} fill="none" />
      {flags}
    </g>
  )
}

/* Lamp post standing in the gap between two shops. */
function Lamp({ x }) {
  return (
    <g>
      <circle cx={x} cy={318} r={20} fill={C.butter} opacity={0.35} />
      <rect x={x - 3} y={330} width={6} height={GROUND - 330} fill={C.ink} opacity={0.72} />
      <rect x={x - 9} y={GROUND - 10} width={18} height={10} rx={2} fill={C.ink} opacity={0.72} />
      <path d={`M${x - 11} 304 H${x + 11} L${x + 7} 332 H${x - 7} Z`} fill={C.butterLight} stroke={C.ink} strokeOpacity={0.72} strokeWidth={2.5} />
      <path d={`M${x - 13} 304 L${x} 294 L${x + 13} 304 Z`} fill={C.ink} opacity={0.72} />
    </g>
  )
}

/*
 * Night view (2026-12-05): the street drawing is dimmed by CSS (.fx-hero--night) and this second layer,
 * drawn in the same 1600×600 frame and blended with "screen", switches the lights on: lit windows,
 * doors and signs, light pools on the pavement, glowing street lamps and twinkling bulbs along the bunting.
 * Each shop's lights sit in the same hover group as the shop, so they lift with it.
 */
const WARM = '#FFD98A'
const WARM_SOFT = '#FFB867'
const BULB = '#FFE9B0'

function ShopLights({ roundWindow }) {
  return (
    <g>
      {/* Light falling on the pavement in front of the shop. */}
      <ellipse cx={144} cy={GROUND + 18} rx={150} ry={22} fill="url(#fx-night-pool)" />
      {/* Sign: a soft halo and a lit face. */}
      <rect x={18} y={242} width={252} height={54} rx={27} fill="none" stroke={WARM} strokeWidth={8} opacity={0.35} filter="url(#fx-night-blur)" />
      <rect x={24} y={248} width={240} height={42} rx={21} fill={WARM} opacity={0.3} />
      {/* Window glow (the display inside stays visible through it). */}
      {roundWindow
        ? <circle cx={102} cy={438} r={70} fill="url(#fx-night-window)" />
        : <rect x={28} y={368} width={148} height={140} rx={10} fill="url(#fx-night-window)" />}
      {roundWindow
        ? <circle cx={102} cy={438} r={80} fill={WARM_SOFT} opacity={0.22} filter="url(#fx-night-blur)" />
        : <rect x={20} y={360} width={164} height={156} rx={14} fill={WARM_SOFT} opacity={0.22} filter="url(#fx-night-blur)" />}
      {/* Door glass and the little lamp above the door. */}
      <path d="M201 474 V412 A25 25 0 0 1 251 412 V474 Z" fill={WARM} opacity={0.55} />
      <circle cx={226} cy={360} r={16} fill={WARM} opacity={0.35} filter="url(#fx-night-blur)" />
      <circle cx={226} cy={360} r={4} fill={BULB} />
    </g>
  )
}

function NightLights({ shops, hovered }) {
  // Bulbs between the bunting flags, on the same two curves as the string.
  const bulbs = []
  ;[[0, 800], [800, 1600]].forEach(([x0, x1], half) => {
    for (let i = 0; i < 20; i += 1) {
      const t = (i + 0.5) / 20
      bulbs.push({ key: `${half}-${i}`, x: x0 + (x1 - x0) * t, y: 18 + 4 * 34 * t * (1 - t) + 2, delay: ((i * 7 + half * 3) % 10) * 0.28 })
    }
  })
  const lamps = [1, 2, 3, 4].map((i) => START_X + i * (SHOP_W + GAP) - GAP / 2)

  return (
    <svg className="fx-street__lights" viewBox="0 0 1600 600" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMax meet">
      <defs>
        <filter id="fx-night-blur" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="9" /></filter>
        <filter id="fx-night-blur-sm" x="-100%" y="-100%" width="300%" height="300%"><feGaussianBlur stdDeviation="3" /></filter>
        <radialGradient id="fx-night-window" cx="50%" cy="60%" r="70%">
          <stop offset="0" stopColor={WARM} stopOpacity="0.75" />
          <stop offset="1" stopColor={WARM_SOFT} stopOpacity="0.35" />
        </radialGradient>
        <radialGradient id="fx-night-pool">
          <stop offset="0" stopColor={WARM_SOFT} stopOpacity="0.28" />
          <stop offset="1" stopColor={WARM_SOFT} stopOpacity="0" />
        </radialGradient>
        <radialGradient id="fx-night-lamp">
          <stop offset="0" stopColor={BULB} stopOpacity="0.9" />
          <stop offset="0.35" stopColor={WARM} stopOpacity="0.35" />
          <stop offset="1" stopColor={WARM} stopOpacity="0" />
        </radialGradient>
        <linearGradient id="fx-night-cone" x1="0" y1="0" x2="0" y2="1">
          <stop offset="0" stopColor={WARM} stopOpacity="0.28" />
          <stop offset="1" stopColor={WARM} stopOpacity="0" />
        </linearGradient>
      </defs>

      {shops.map(({ key, roundWindow }, i) => (
        <g key={key} transform={`translate(${START_X + i * (SHOP_W + GAP)} 0)`}>
          <g className={`fx-street__art${hovered === key ? ' is-hover' : ''}`}><ShopLights roundWindow={roundWindow} /></g>
        </g>
      ))}

      {lamps.map((x) => (
        <g key={x}>
          <path d={`M${x - 9} 330 L${x - 70} ${GROUND + 6} H${x + 70} L${x + 9} 330 Z`} fill="url(#fx-night-cone)" />
          <ellipse cx={x} cy={GROUND + 10} rx={70} ry={12} fill="url(#fx-night-pool)" />
          <circle cx={x} cy={318} r={84} fill="url(#fx-night-lamp)" />
          <path d={`M${x - 9} 306 H${x + 9} L${x + 6} 330 H${x - 6} Z`} fill={BULB} />
        </g>
      ))}

      {bulbs.map((b) => (
        <g key={b.key} className="fx-street__bulb" style={{ animationDelay: `${b.delay}s` }}>
          <circle cx={b.x} cy={b.y} r={9} fill={WARM} opacity={0.55} filter="url(#fx-night-blur-sm)" />
          <circle cx={b.x} cy={b.y} r={3.2} fill={BULB} />
        </g>
      ))}
    </svg>
  )
}

/*
 * Invisible link areas laid over the drawing (same 1600×600 frame, in %), so the shops work with
 * mouse, keyboard and touch and can be opened in a new tab. `active` is false while the street is
 * still hidden during the hero walk: the links are then inert (not clickable, not focusable).
 */
function ShopLinks({ shops, active, hovered, setHovered }) {
  const { t } = useI18n()
  const [askOpen, setAskOpen] = useState(false)
  const closeTimer = useRef(null)
  const askRef = useRef(null)

  const enter = (key) => { clearTimeout(closeTimer.current); setHovered(key); if (key === 'gifts') setAskOpen(true) }
  const leave = (key) => {
    closeTimer.current = setTimeout(() => {
      setHovered((h) => (h === key ? null : h))
      if (key === 'gifts') setAskOpen(false)
    }, 160)
  }

  // Close the Printing & Gifts question with Escape or a tap elsewhere.
  useEffect(() => {
    if (!askOpen) return undefined
    const onKey = (e) => { if (e.key === 'Escape') { setAskOpen(false); setHovered(null) } }
    const onDown = (e) => { if (!askRef.current?.contains(e.target)) { setAskOpen(false); setHovered(null) } }
    document.addEventListener('keydown', onKey)
    document.addEventListener('pointerdown', onDown)
    return () => { document.removeEventListener('keydown', onKey); document.removeEventListener('pointerdown', onDown) }
  }, [askOpen, setHovered])
  useEffect(() => () => clearTimeout(closeTimer.current), [])
  useEffect(() => { if (!active) { setAskOpen(false); setHovered(null) } }, [active, setHovered])

  return (
    <nav className="fx-street__links" aria-label={t('hero.street.label')} inert={!active}>
      {shops.map(({ key, category, choices }, i) => {
        const name = t(`hero.areas.${key}.name`)
        const style = {
          left: `${((START_X + i * (SHOP_W + GAP)) / 1600) * 100}%`,
          width: `${(SHOP_W / 1600) * 100}%`,
        }
        const events = { onMouseEnter: () => enter(key), onMouseLeave: () => leave(key) }

        if (choices) {
          return (
            <div key={key} ref={askRef} className={`fx-street__shop${hovered === key ? ' is-hover' : ''}`} style={style} {...events}>
              <button
                type="button" className="fx-street__hit" aria-expanded={askOpen} aria-haspopup="true"
                aria-label={t('hero.street.choose', { name })}
                // Only opens (a tap also fires a "hover" first); it closes with Escape or a tap elsewhere.
                onClick={() => { clearTimeout(closeTimer.current); setAskOpen(true); setHovered(key) }}
                onFocus={() => setHovered(key)} onBlur={() => leave(key)}
              />
              {askOpen && (
                <div className="fx-street__ask" role="group" aria-label={t('hero.street.question')}>
                  <p>{t('hero.street.question')}</p>
                  <div>
                    {choices.map((slug) => (
                      <Link key={slug} to={`/services?category=${slug}`} className="fx-street__choice" onFocus={() => enter(key)} onBlur={() => leave(key)}>
                        {t(`hero.street.${slug}`)}
                      </Link>
                    ))}
                  </div>
                </div>
              )}
              {!askOpen && <span className="fx-street__cue" aria-hidden="true">{t('hero.street.explore')} <span className="fx-street__arrow">→</span></span>}
            </div>
          )
        }

        return (
          <div key={key} className={`fx-street__shop${hovered === key ? ' is-hover' : ''}`} style={style} {...events}>
            <Link
              to={`/services?category=${category}`} className="fx-street__hit"
              aria-label={t('hero.street.browse', { name })}
              onFocus={() => setHovered(key)} onBlur={() => leave(key)}
            />
            <span className="fx-street__cue" aria-hidden="true">{t('hero.street.explore')} <span className="fx-street__arrow">→</span></span>
          </div>
        )
      })}
    </nav>
  )
}

export default function MarketStreet({ className = '', active = true, night = false }) {
  const { t, lang } = useI18n()
  const [hovered, setHovered] = useState(null)
  // In Arabic the street reads right to left, like the rest of the page.
  const shops = lang === 'ar' ? [...SHOPS].reverse() : SHOPS

  return (
    <div className={`fx-street ${className}`}>
      <svg className="fx-street__day" viewBox="0 0 1600 600" role="presentation" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMax meet">
        <Bunting />
        {/* Pavement shared by all shops. */}
        <rect x={0} y={GROUND} width={1600} height={60} fill={C.beige} />
        <rect x={0} y={GROUND} width={1600} height={5} fill={C.beigeDeep} />
        {Array.from({ length: 33 }, (_, i) => <path key={i} d={`M${i * 50} ${GROUND + 5} l-14 55`} stroke={C.beigeDeep} strokeWidth={1.5} opacity={0.6} />)}
        {shops.map(({ key, Shop }, i) => (
          <g key={key} transform={`translate(${START_X + i * (SHOP_W + GAP)} 0)`}>
            {/* Inner group so the hover lift (CSS transform) doesn't replace the position above. */}
            <g className={`fx-street__art${hovered === key ? ' is-hover' : ''}`}>
              <Shop name={t(`hero.areas.${key}.name`)} />
            </g>
          </g>
        ))}
        {[1, 2, 3, 4].map((i) => <Lamp key={i} x={START_X + i * (SHOP_W + GAP) - GAP / 2} />)}
      </svg>
      {night && <NightLights shops={shops} hovered={hovered} />}
      <ShopLinks shops={shops} active={active} hovered={hovered} setHovered={setHovered} />
    </div>
  )
}
