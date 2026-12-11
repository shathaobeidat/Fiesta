/* Hand-drawn line icons, 1.6px stroke, inherit currentColor. */
const base = { fill: 'none', stroke: 'currentColor', strokeWidth: 1.6, strokeLinecap: 'round', strokeLinejoin: 'round' }

/** The approved Fiesta shopping bag with a bow. */
export function BagIcon({ size = 24 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="M5 8.5h14l-1.2 12H6.2z" />
      <path d="M9 8.5V7a3 3 0 0 1 6 0v1.5" />
      <path d="M12 13.2c-1.4-1.9-4-1.6-3.6 0 .4 1.4 2.5.8 3.6 0Zm0 0c1.4-1.9 4-1.6 3.6 0-.4 1.4-2.5.8-3.6 0Z" />
      <path d="m11.2 13.6-.9 2.4m2.5-2.4.9 2.4" />
    </svg>
  )
}

export function HeartIcon({ size = 22, filled = false }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base} fill={filled ? 'currentColor' : 'none'}>
      <path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z" />
    </svg>
  )
}

export function UserIcon({ size = 22 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <circle cx="12" cy="8.5" r="3.5" />
      <path d="M5 20c.8-3.6 3.6-5.5 7-5.5s6.2 1.9 7 5.5" />
    </svg>
  )
}

export function SearchIcon({ size = 20 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <circle cx="11" cy="11" r="6.5" />
      <path d="m20 20-4.2-4.2" />
    </svg>
  )
}

export function ChevronIcon({ size = 18, dir = 'down' }) {
  const rotate = { down: 0, up: 180, left: 90, right: -90 }[dir] // the path is a "v": +90° turns it into "<"
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base} style={{ transform: `rotate(${rotate}deg)` }}>
      <path d="m6 9 6 6 6-6" />
    </svg>
  )
}

export function ArrowIcon({ size = 18 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base} className="arrow-icon">
      <path d="M5 12h14m-5-5 5 5-5 5" />
    </svg>
  )
}

export function StarIcon({ size = 14 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
      <path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z" />
    </svg>
  )
}

export function MenuIcon({ size = 24 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="M4 8h16M4 16h16" />
    </svg>
  )
}

export function CloseIcon({ size = 22 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="m6 6 12 12M18 6 6 18" />
    </svg>
  )
}

export function CheckIcon({ size = 18 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="m5 12.5 4.2 4L19 7" />
    </svg>
  )
}

export function PinIcon({ size = 16 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="M12 21s-6-5.6-6-11a6 6 0 0 1 12 0c0 5.4-6 11-6 11Z" />
      <circle cx="12" cy="10" r="2.2" />
    </svg>
  )
}

export function CalendarIcon({ size = 16 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <rect x="4" y="5.5" width="16" height="14" rx="2" />
      <path d="M4 10h16M8.5 3.5v4m7-4v4" />
    </svg>
  )
}

export function GlobeIcon({ size = 18 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <circle cx="12" cy="12" r="8.5" />
      <path d="M3.5 12h17M12 3.5c2.4 2.4 3.5 5.2 3.5 8.5s-1.1 6.1-3.5 8.5c-2.4-2.4-3.5-5.2-3.5-8.5s1.1-6.1 3.5-8.5Z" />
    </svg>
  )
}

/** Small bow used as a brand flourish. */
export function BowMark({ size = 22 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 32 24" aria-hidden="true" {...base} strokeWidth={1.4}>
      <path d="M16 12C12 5 3 4 4 10s9 4 12 2Zm0 0c4-7 13-8 12-2s-9 4-12 2Z" />
      <path d="m15 13-3.5 8m5.5-8 3.5 8" />
    </svg>
  )
}

export function TrashIcon({ size = 16 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="M4.5 7h15M9.5 7V5h5v2M6.5 7l1 12.5h9l1-12.5M10 11v5M14 11v5" />
    </svg>
  )
}

/* Gift box (AI Planner link in the header). */
export function GiftIcon({ size = 16 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="M4 10.5h16v3H4zM5.5 13.5V20h13v-6.5M12 10.5V20" />
      <path d="M12 10.5c-1.4-2.6-3.2-4.2-4.7-3.6-1.3.5-1 2.6 1 3.1 1.1.3 2.4.5 3.7.5ZM12 10.5c1.4-2.6 3.2-4.2 4.7-3.6 1.3.5 1 2.6-1 3.1-1.1.3-2.4.5-3.7.5Z" />
    </svg>
  )
}

/* Small four-point sparkle. */
export function SparkleIcon({ size = 16 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true" {...base}>
      <path d="M12 3.5c.6 4.3 2.2 5.9 6.5 6.5-4.3.6-5.9 2.2-6.5 6.5-.6-4.3-2.2-5.9-6.5-6.5 4.3-.6 5.9-2.2 6.5-6.5Z" />
      <path d="M18.5 15.5c.2 1.6.8 2.2 2.4 2.4-1.6.2-2.2.8-2.4 2.4-.2-1.6-.8-2.2-2.4-2.4 1.6-.2 2.2-.8 2.4-2.4Z" />
    </svg>
  )
}
