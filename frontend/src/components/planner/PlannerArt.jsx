/*
 * Decorative art for the AI Planner landing (redesign 2026-12-05): no photographs.
 * - OccasionIcon: a small line icon for each occasion chip.
 * - PlannerGifts: three soft 3D gift boxes (Basic, Medium, Premium) over pastel circles.
 * Everything here is decoration (aria-hidden); the labels are plain text in the page.
 */

const stroke = { fill: 'none', stroke: 'currentColor', strokeWidth: 1.6, strokeLinecap: 'round', strokeLinejoin: 'round' }

const ICONS = {
  birthday: <><path d="M5 20h14v-7H5v7Z" /><path d="M5 16c1.5 1.2 3 1.2 4.5 0s3-1.2 4.5 0 3 1.2 5 0" /><path d="M12 13V9" /><path d="M12 6.5c.8-.6.8-1.6 0-2.5-.8.9-.8 1.9 0 2.5Z" /><path d="M8 13v-2.5M16 13v-2.5" /></>,
  engagement: <><circle cx="9" cy="14.5" r="5" /><circle cx="15" cy="14.5" r="5" /><path d="M10.5 4.5h3l1 2-2.5 2.5-2.5-2.5 1-2Z" /></>,
  graduation: <><path d="m2.5 9.5 9.5-4.5 9.5 4.5-9.5 4.5-9.5-4.5Z" /><path d="M6.5 11.5v4c1.5 1.5 3.5 2.2 5.5 2.2s4-.7 5.5-2.2v-4" /><path d="M21.5 9.5v5" /></>,
  'katb-kitab': <><path d="M6 4h9l3 3v13H6V4Z" /><path d="M15 4v3h3" /><path d="M12 16.5s-3-1.8-3-3.8a1.6 1.6 0 0 1 3-.8 1.6 1.6 0 0 1 3 .8c0 2-3 3.8-3 3.8Z" /></>,
  'private-celebration': <path d="m12 3.5 2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9L12 3.5Z" />,
  'baby-shower': <><path d="M4 11h12a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5Z" /><path d="M16 11V8a3 3 0 0 1 3-3h1" /><circle cx="7.5" cy="19" r="1.5" /><circle cx="13.5" cy="19" r="1.5" /><path d="M4 11V7a4 4 0 0 1 4 4" /></>,
}

export function OccasionIcon({ slug }) {
  return (
    <svg viewBox="0 0 24 24" width="24" height="24" aria-hidden="true" focusable="false" {...stroke}>
      {ICONS[slug] ?? ICONS['private-celebration']}
    </svg>
  )
}

/* One box: front face, shaded side, lid with an overhang, satin ribbon and bow. Drawn in a 200×200 box. */
function GiftBox({ ribbon, ribbonDeep, x, y, scale, id }) {
  const box = '#FBF4EA'
  const boxSide = '#EFE3D2'
  const lid = '#FFF9F1'
  const lidSide = '#F1E6D6'
  return (
    <g transform={`translate(${x} ${y}) scale(${scale})`}>
      <defs>
        <linearGradient id={`${id}-front`} x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor={box} /><stop offset="1" stopColor="#F4EADC" /></linearGradient>
        <linearGradient id={`${id}-rib`} x1="0" y1="0" x2="1" y2="0"><stop offset="0" stopColor={ribbonDeep} /><stop offset=".45" stopColor={ribbon} /><stop offset="1" stopColor={ribbonDeep} /></linearGradient>
      </defs>
      {/* soft shadow */}
      <ellipse cx="92" cy="196" rx="96" ry="10" fill="#3B2A22" opacity=".10" />
      {/* body: front + side */}
      <path d="M10 82 H146 V190 H10 Z" fill={`url(#${id}-front)`} />
      <path d="M146 82 L178 66 V172 L146 190 Z" fill={boxSide} />
      {/* ribbon on the body */}
      <rect x="66" y="82" width="24" height="108" fill={`url(#${id}-rib)`} />
      <path d="M156 77 L168 71 V177 L156 183 Z" fill={ribbonDeep} opacity=".85" />
      {/* lid: front, side, top */}
      <path d="M2 62 H154 V88 H2 Z" fill={lid} />
      <path d="M154 62 L186 46 V72 L154 88 Z" fill={lidSide} />
      <path d="M2 62 L34 46 H186 L154 62 Z" fill="#FFFDF9" />
      <rect x="66" y="62" width="24" height="26" fill={`url(#${id}-rib)`} />
      <path d="M66 62 L98 46 H122 L90 62 Z" fill={ribbon} />
      <path d="M154 62 L186 46 V72 L154 88 Z" fill="#3B2A22" opacity=".04" />
      {/* bow */}
      <g transform="translate(94 54) scale(1.45) translate(-94 -54)">
        <path d="M94 52 C70 18 38 22 46 44 C52 58 80 56 94 52 Z" fill={ribbon} />
        <path d="M94 52 C118 16 152 22 144 44 C138 58 110 56 94 52 Z" fill={ribbon} />
        <path d="M94 52 C78 34 58 32 58 42 C60 50 80 52 94 52 Z" fill={ribbonDeep} opacity=".35" />
        <path d="M94 52 C110 32 132 32 132 42 C130 50 110 52 94 52 Z" fill={ribbonDeep} opacity=".35" />
        <path d="M90 54 C80 70 74 80 66 88 L76 90 C84 80 90 70 94 58 Z" fill={ribbonDeep} />
        <path d="M98 54 C110 70 116 80 124 88 L114 90 C106 80 100 70 94 58 Z" fill={ribbonDeep} />
        <ellipse cx="94" cy="52" rx="11" ry="8" fill={ribbonDeep} />
        <ellipse cx="91" cy="50" rx="4" ry="2.5" fill="#FFFDF9" opacity=".45" />
      </g>
      {/* light on the front edge */}
      <rect x="10" y="88" width="136" height="3" fill="#FFFFFF" opacity=".5" />
    </g>
  )
}

export function PlannerGifts() {
  return (
    <svg className="pl-gifts-art" viewBox="0 0 600 560" aria-hidden="true" focusable="false">
      {/* pastel circles */}
      <circle cx="330" cy="250" r="210" fill="#F7D3DC" />
      <circle cx="140" cy="430" r="125" fill="#E6D7F1" />
      <circle cx="520" cy="80" r="68" fill="#F8E2AE" />
      <circle cx="560" cy="185" r="16" fill="#F4C9D3" />
      <circle cx="74" cy="196" r="9" fill="#F8E2AE" />
      {/* Premium (large, lavender), Medium (rose), Basic (small, gold) — back to front */}
      <GiftBox id="g-premium" ribbon="#CFB6E3" ribbonDeep="#A98BC7" x={258} y={118} scale={1.6} />
      <GiftBox id="g-medium" ribbon="#EBB1BD" ribbonDeep="#CF8798" x={92} y={212} scale={1.32} />
      <GiftBox id="g-basic" ribbon="#F2D08E" ribbonDeep="#D7AC58" x={256} y={318} scale={1.02} />
    </svg>
  )
}
