import { createContext, useCallback, useContext, useEffect, useId, useMemo, useRef, useState } from 'react'
import { Link, NavLink, Navigate, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { api, readError } from '../lib/api.js'
import { Logo } from '../components/ds/Logo.jsx'

/*
 * Fiesta Admin in React (2026-12-05): the previous admin (backend/public/admin-assets/js/ui.js)
 * rebuilt as React components with the same markup and class names, so its layout, fields and
 * interactions stay the same. Styling comes from legacy.css (the same stylesheet, scoped under .fa,
 * recoloured with the Fiesta identity). All data comes from /api/admin.
 */

// ---------------------------------------------------------------- icons (same SVGs as before)
const P = {
  dashboard: '<path d="M3 13h8V3H3zM13 21h8v-8h-8zM13 3v6h8V3zM3 21h8v-4H3z"/>',
  customers: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18.5 20a6.5 6.5 0 0 0-2.5-5.1"/>',
  vendors: '<path d="M4 10v10h16V10"/><path d="M2.5 10 4.5 4h15l2 6z"/><path d="M2.5 10a3 3 0 0 0 6 0 3 3 0 0 0 7 0 3 3 0 0 0 6 0"/><path d="M10 20v-5h4v5"/>',
  catalog: '<path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4z"/><circle cx="16.5" cy="16.5" r="3.5"/>',
  services: '<path d="M20.6 13.4 12 22l-8.6-8.6a2 2 0 0 1 0-2.8L12 2l8.6 8.6a2 2 0 0 1 0 2.8z"/><circle cx="12" cy="9" r="1.6"/>',
  orders: '<path d="M6 2.5h12l1.5 4H4.5z"/><path d="M4.5 6.5V20a1.5 1.5 0 0 0 1.5 1.5h12a1.5 1.5 0 0 0 1.5-1.5V6.5"/><path d="M9 11a3 3 0 0 0 6 0"/>',
  payments: '<rect x="2.5" y="5" width="19" height="14" rx="1.5"/><path d="M2.5 9.5h19M6 15h4"/>',
  finance: '<rect x="2.5" y="5.5" width="19" height="13" rx="1.5"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9v.01M18 15v.01"/>',
  reviews: '<path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>',
  settings: '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  more: '<circle cx="5" cy="12" r="1.4" fill="currentColor"/><circle cx="12" cy="12" r="1.4" fill="currentColor"/><circle cx="19" cy="12" r="1.4" fill="currentColor"/>',
  collapse: '<path d="M11 17 6 12l5-5M18 17l-5-5 5-5"/>',
  expand: '<path d="m13 17 5-5-5-5M6 17l5-5-5-5"/>',
  coins: '<ellipse cx="9" cy="7" rx="6" ry="3"/><path d="M3 7v5c0 1.7 2.7 3 6 3s6-1.3 6-3V7"/><path d="M9 15v3c0 1.7 2.7 3 6 3s6-1.3 6-3v-5c0-1.6-2.4-2.9-5.5-3"/>',
  clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
  percent: '<path d="M19 5 5 19"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
  send: '<path d="M21 3 10 14"/><path d="m21 3-7 18-4-7-7-4z"/>',
  refund: '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/>',
  close: '<path d="M6 6l12 12M18 6 6 18"/>',
  search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
  edit: '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
  logout: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
  arrowRight: '<path d="M5 12h14M13 6l6 6-6 6"/>',
  check: '<path d="M20 6 9 17l-5-5"/>',
  alert: '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
  info: '<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>',
  ban: '<circle cx="12" cy="12" r="9"/><path d="m5.7 5.7 12.6 12.6"/>',
  eyeOff: '<path d="M9.9 4.2A10 10 0 0 1 12 4c6.5 0 10 8 10 8a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 5.4-1.6"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2M2 2l20 20"/>',
  eye: '<path d="M2 12s3.5-8 10-8 10 8 10 8-3.5 8-10 8S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  lock: '<rect x="4.5" y="10.5" width="15" height="10" rx="1.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>',
  refresh: '<path d="M20 11a8 8 0 0 0-14.9-3.5M4 4v4h4M4 13a8 8 0 0 0 14.9 3.5M20 20v-4h-4"/>',
  pin: '<path d="M12 21s-7-6.1-7-11.5a7 7 0 0 1 14 0C19 14.9 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
  emptyBox: '<path d="M3 8.5 12 4l9 4.5v7L12 20l-9-4.5z" stroke-width="1.3"/><path d="m3 8.5 9 4.5 9-4.5M12 13v7" stroke-width="1.3"/>',
  emptySearch: '<circle cx="10.5" cy="10.5" r="6.5" stroke-width="1.3"/><path d="m20 20-4.8-4.8M8 10.5h5" stroke-width="1.3"/>',
  plug: '<path d="M9 2v5M15 2v5M6 7h12v4a6 6 0 0 1-12 0zM12 17v5" stroke-width="1.3"/>',
}
export function Icon({ name }) {
  return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" dangerouslySetInnerHTML={{ __html: P[name] }} />
}
const STAR = <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 2.8 2.8 6 6.5.7-4.9 4.4 1.4 6.4L12 17l-5.8 3.3 1.4-6.4L2.7 9.5l6.5-.7z" /></svg>

// ---------------------------------------------------------------- formatting (same rules as before)
const numberFmt = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const compactFmt = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 })
const dateFmt = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })
const timeFmt = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' })
const toDate = (iso) => new Date(iso.length === 10 ? `${iso}T00:00:00` : iso)
export const fmt = {
  number: (n) => numberFmt.format(Number(n || 0)),
  compact: (n) => compactFmt.format(Number(n || 0)),
  integer: (n) => new Intl.NumberFormat('en-US').format(Number(n || 0)),
  moneyText: (n, cur = 'JOD') => `${cur} ${numberFmt.format(Number(n || 0))}`,
  date: (iso) => (iso ? dateFmt.format(toDate(iso)) : '—'),
  time: (iso) => (iso ? timeFmt.format(new Date(iso)) : ''),
  dateTime: (iso) => (iso ? `${dateFmt.format(new Date(iso))}, ${timeFmt.format(new Date(iso))}` : '—'),
  initials: (name) => String(name || '?').trim().split(/\s+/).slice(0, 2).map((p) => p[0]).join('').toUpperCase(),
  label: (v) => String(v || '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()),
}
export function isoDate(date) {
  const d = new Date(date)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
export function Money({ value }) {
  const { currency } = useAdmin()
  return <span className="money"><span className="cur">{currency}</span>{fmt.number(value)}</span>
}

// ---------------------------------------------------------------- chips, stage, stars
const Chip = ({ tone, children }) => <span className={`chip chip-${tone}`}>{children}</span>
export const chips = {
  payment: (s) => <Chip tone={{ paid: 'success', pending: 'warning', failed: 'danger', refunded: 'info' }[s] || 'neutral'}>{fmt.label(s)}</Chip>,
  account: (active) => (active ? <Chip tone="success">Active</Chip> : <Chip tone="neutral">Disabled</Chip>),
  activeFlag: (active) => (active ? <Chip tone="success">Active</Chip> : <Chip tone="neutral">Inactive</Chip>),
  approval: (s) => <Chip tone={{ pending: 'warning', approved: 'success', rejected: 'danger' }[s] || 'neutral'}>{fmt.label(s)}</Chip>,
  transaction: (s) => <Chip tone={{ paid: 'success', available: 'info', pending: 'warning', failed: 'danger' }[s] || 'neutral'}>{fmt.label(s)}</Chip>,
  visibility: (hidden) => (hidden ? <Chip tone="neutral">Hidden</Chip> : <Chip tone="success">Visible</Chip>),
  bookable: (s) => (s.is_bookable ? <Chip tone="success">Bookable</Chip> : s.is_active ? <Chip tone="warning">Not bookable</Chip> : <Chip tone="neutral">Inactive</Chip>),
}
export const STAGES = ['active', 'prepare', 'ready', 'delivered']
export const STAGE_LABELS = { active: 'Pending to prepare', prepare: 'Preparing', ready: 'Ready', delivered: 'Delivered' }
export const TX_TYPES = { customer_payment: 'Customer payment', platform_commission: 'Platform commission', vendor_earning: 'Vendor earning', vendor_payout: 'Vendor payout', refund: 'Refund' }

/** Fulfillment stage with a five-step meter, e.g. "Ready ■■■□□". */
export function Stage({ status }) {
  const index = STAGES.indexOf(status)
  if (index === -1) return <span className="stage-none">{status ? fmt.label(status) : 'Not started'}</span>
  return (
    <span className="stage" title={`Step ${index + 1} of 5`}>
      <span className="stage-meter" aria-hidden="true">{STAGES.map((s, i) => <i key={s} className={i <= index ? 'on' : ''} />)}</span>
      {STAGE_LABELS[status]}
    </span>
  )
}
export function Stars({ rating }) {
  const r = Number(rating) || 0
  return <span className="stars" role="img" aria-label={`${r} out of 5 stars`}>{[1, 2, 3, 4, 5].map((i) => <span key={i} className={i <= r ? '' : 'off'}>{STAR}</span>)}</span>
}
export const Skeleton = ({ w = '', style }) => <span className={`skeleton ${w}`} style={style} />

/**
 * Account / item status toggle, shared by every page (2026-12-05).
 * `active` is the record's CURRENT state: an active record shows the red "Disable" action,
 * an inactive one the green "Activate" action. Behaviour stays with the caller's onClick.
 */
export const STATUS_BUTTON = { off: 'btn-status btn-status--off', on: 'btn-status btn-status--on' }
export function StatusButton({ active, onClick, small = true, offLabel = 'Disable', onLabel = 'Activate', name }) {
  return (
    <button className={`btn ${small ? 'btn-sm' : ''} ${active ? STATUS_BUTTON.off : STATUS_BUTTON.on}`} type="button" onClick={onClick}>
      <Icon name={active ? 'ban' : 'check'} />
      {active ? offLabel : onLabel}
      {name && <span className="sr-only"> {name}</span>}
    </button>
  )
}

/**
 * Independent KPI card: icon, label, value, supporting text, optional link or click-to-filter.
 * tone picks the pastel icon background: rose | gold | lavender | sage | blue.
 */
export function StatCard({ icon, tone = 'rose', label, value, meta, tip, link, onClick, pressed, loading }) {
  const body = (
    <>
      <div className="stat-card__top">
        <span className={`stat-card__icon tone-${tone}`} aria-hidden="true"><Icon name={icon} /></span>
        <span className="stat-card__label">{label}{tip && <span className="info-tip" title={tip}><Icon name="info" /><span className="sr-only">{tip}</span></span>}</span>
      </div>
      {loading ? <Skeleton w="w-60" style={{ height: 34, margin: '4px 0' }} /> : <strong className="stat-card__value">{value}</strong>}
      {meta && <span className="stat-card__meta">{meta}</span>}
      {link}
    </>
  )
  return onClick
    ? <button type="button" className={`stat-card is-button${pressed ? ' is-pressed' : ''}`} aria-pressed={!!pressed} onClick={onClick}>{body}</button>
    : <div className="stat-card">{body}</div>
}

/**
 * Compact "⋯" actions menu for table rows (keeps risky actions out of every row's face).
 * items: [{ label, icon, onClick, danger }]. Rendered with fixed positioning so table scroll areas can't clip it.
 */
export function ActionMenu({ label, items }) {
  const [open, setOpen] = useState(null) // null | { top, left }
  const btnRef = useRef(null)
  const menuRef = useRef(null)
  const visible = items.filter(Boolean)
  useEffect(() => {
    if (!open) return undefined
    menuRef.current?.querySelector('button')?.focus()
    const close = (e) => { if (!menuRef.current?.contains(e.target) && !btnRef.current?.contains(e.target)) setOpen(null) }
    const onKey = (e) => {
      if (e.key === 'Escape') { setOpen(null); btnRef.current?.focus() }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault()
        const list = [...menuRef.current.querySelectorAll('button')]
        const i = list.indexOf(document.activeElement)
        list[(i + (e.key === 'ArrowDown' ? 1 : list.length - 1)) % list.length]?.focus()
      }
    }
    const onScroll = () => setOpen(null)
    document.addEventListener('mousedown', close)
    document.addEventListener('keydown', onKey)
    window.addEventListener('scroll', onScroll, true)
    return () => { document.removeEventListener('mousedown', close); document.removeEventListener('keydown', onKey); window.removeEventListener('scroll', onScroll, true) }
  }, [open])
  if (!visible.length) return null
  const toggle = (e) => {
    e.stopPropagation()
    if (open) return setOpen(null)
    const r = btnRef.current.getBoundingClientRect()
    const height = visible.length * 42 + 12
    const top = r.bottom + height + 8 > window.innerHeight ? r.top - height - 6 : r.bottom + 6
    setOpen({ top, right: Math.max(8, window.innerWidth - r.right) })
  }
  return (
    <>
      <button ref={btnRef} type="button" className="action-trigger" aria-haspopup="menu" aria-expanded={!!open} aria-label={label} title={label} onClick={toggle}>
        <Icon name="more" />
      </button>
      {open && (
        <div ref={menuRef} className="action-menu" role="menu" style={{ top: open.top, right: open.right }} onClick={(e) => e.stopPropagation()}>
          {visible.map((item) => (
            <button key={item.label} type="button" role="menuitem" className={item.danger ? 'is-danger' : ''} onClick={() => { setOpen(null); item.onClick() }}>
              {item.icon && <Icon name={item.icon} />}{item.label}
            </button>
          ))}
        </div>
      )}
    </>
  )
}

/** Toolbar end: the result count and a Clear filters action when filters are active. */
export function ToolbarEnd({ list, filtered, onClear, children }) {
  const total = list?.meta?.total
  return (
    <div className="toolbar-end">
      {typeof total === 'number' && !list.loading && <span className="toolbar-count" aria-live="polite">{fmt.integer(total)} result{total === 1 ? '' : 's'}</span>}
      {filtered && <button type="button" className="btn btn-sm btn-ghost" onClick={onClear}>Clear filters</button>}
      {children}
    </div>
  )
}

// ---------------------------------------------------------------- session
const Session = createContext(null)
export const useAdmin = () => useContext(Session)

export function AdminSessionProvider({ children }) {
  const [s, setS] = useState({ ready: false, admin: null, meta: {}, denied: false })
  const refresh = useCallback(async () => {
    try {
      const { data } = await api.get('/admin/me')
      setS({ ready: true, admin: data.data, meta: data.meta || {}, denied: false })
    } catch (e) {
      setS({ ready: true, admin: null, meta: {}, denied: e.response?.status === 403 })
    }
  }, [])
  useEffect(() => { refresh() }, [refresh])
  const value = useMemo(() => ({
    ...s,
    currency: s.meta?.currency || 'JOD',
    refresh,
    setAdmin: (admin) => setS((x) => ({ ...x, admin })),
    setMeta: (meta) => setS((x) => ({ ...x, meta: { ...x.meta, ...meta } })),
  }), [s, refresh])
  return <Session.Provider value={value}>{children}</Session.Provider>
}

/** Admin pages need an active admin session; /api/admin checks it again on every request. */
export function RequireAdmin({ children }) {
  const { ready, admin, denied } = useAdmin()
  const location = useLocation()
  if (!ready) return <div className="boot"><div className="spinner" role="status" aria-label="Loading" /></div>
  if (!admin) return <Navigate to={`/admin/login${denied ? '?denied=1' : ''}`} replace state={{ from: location.pathname + location.search }} />
  return children
}

// ---------------------------------------------------------------- toasts
const Toasts = createContext(() => {})
export const useToast = () => useContext(Toasts)
export function ToastHost({ children }) {
  const [items, setItems] = useState([])
  const remove = useCallback((id) => {
    setItems((list) => list.map((t) => (t.id === id ? { ...t, leaving: true } : t)))
    setTimeout(() => setItems((list) => list.filter((t) => t.id !== id)), 200)
  }, [])
  const toast = useCallback((message, type = 'success') => {
    const id = Date.now() + Math.random()
    setItems((list) => [...list, { id, message, type }])
    setTimeout(() => remove(id), type === 'error' ? 7000 : 4200)
  }, [remove])
  return (
    <Toasts.Provider value={toast}>
      {children}
      <div className="toasts" role="status" aria-live="polite">
        {items.map((t) => (
          <div key={t.id} className={`toast ${t.type}${t.leaving ? ' is-leaving' : ''}`}>
            <Icon name={t.type === 'error' ? 'alert' : t.type === 'info' ? 'info' : 'check'} />
            <span>{t.message}</span>
            <button type="button" aria-label="Dismiss" onClick={() => remove(t.id)}>×</button>
          </div>
        ))}
      </div>
    </Toasts.Provider>
  )
}
export const errorMessage = (e) => readError(e).message

// ---------------------------------------------------------------- overlays (drawer + modal)
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
function Overlay({ onClose, labelledBy, children }) {
  const ref = useRef(null)
  const [open, setOpen] = useState(false)
  const closeRef = useRef(onClose)
  closeRef.current = onClose
  useEffect(() => {
    const previous = document.activeElement
    // Locking the page scroll removes the scrollbar; pad the body by its width so nothing shifts.
    if (!document.querySelector('.fa .overlay ~ .overlay, .fa .overlay + .overlay')) {
      const gap = window.innerWidth - document.documentElement.clientWidth
      if (gap > 0) document.body.style.paddingRight = `${gap}px`
    }
    document.body.style.overflow = 'hidden'
    requestAnimationFrame(() => setOpen(true))
    const dialog = ref.current.firstElementChild
    setTimeout(() => (dialog.querySelector('[autofocus]') || dialog.querySelector('.drawer-close') || dialog.querySelector(FOCUSABLE))?.focus(), 30)
    const onKey = (e) => {
      if (ref.current !== [...document.querySelectorAll('.fa .overlay')].pop()) return
      if (e.key === 'Escape') { e.preventDefault(); closeRef.current() }
      if (e.key === 'Tab') {
        const items = [...dialog.querySelectorAll(FOCUSABLE)].filter((el) => el.offsetParent !== null)
        if (!items.length) return
        const first = items[0]
        const last = items[items.length - 1]
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus() } else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus() }
      }
    }
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('keydown', onKey)
      if (document.querySelectorAll('.fa .overlay').length <= 1) { document.body.style.overflow = ''; document.body.style.paddingRight = '' }
      previous?.focus?.()
    }
  }, [])
  return (
    <div ref={ref} className={`overlay${open ? ' is-open' : ''}`} onMouseDown={(e) => { if (e.target === e.currentTarget) onClose() }}>
      {children({ role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': labelledBy })}
    </div>
  )
}

/* Records open on full pages (DetailPage, below) since 2026-12-11; dialogs are for confirmations only. */
/** Loading placeholder for a record's details. */
export function DrawerSkeleton() {
  return (
    <div style={{ display: 'flex', flexDirection: 'column', gap: 14 }}>
      <Skeleton w="w-40" /><Skeleton w="w-80" /><Skeleton w="w-60" />
      <Skeleton style={{ height: 80, marginTop: 10 }} /><Skeleton w="w-60" /><Skeleton w="w-80" />
    </div>
  )
}

/** Centered dialog. */
export function Modal({ title, text, tone, foot, onClose, children }) {
  const id = useId()
  return (
    <Overlay onClose={onClose} labelledBy={id}>
      {(a11y) => (
        <div className="modal" {...a11y}>
          <div className="modal-head">
            {tone && <div className={`modal-tone ${tone}`}><Icon name={{ danger: 'alert', success: 'check', neutral: 'info' }[tone]} /></div>}
            <h2 id={id}>{title}</h2>
            {text && <p>{text}</p>}
          </div>
          {children && <div className="modal-body">{children}</div>}
          <div className="modal-foot">{foot}</div>
        </div>
      )}
    </Overlay>
  )
}

/**
 * Confirmation dialog (same flow as before): the dialog stays open with a loading button while the
 * action runs, and shows errors as a toast without closing. confirm({ title, text, confirmLabel, tone, buttonClass, action })
 */
export function useConfirm() {
  const toast = useToast()
  const [cfg, setCfg] = useState(null)
  const [busy, setBusy] = useState(false)
  const confirm = useCallback((c) => setCfg(c), [])
  const element = cfg && (
    <Modal
      title={cfg.title}
      text={cfg.text}
      tone={cfg.tone ?? 'neutral'}
      onClose={() => !busy && setCfg(null)}
      foot={(
        <>
          <button className="btn btn-secondary" type="button" onClick={() => setCfg(null)} disabled={busy}>Cancel</button>
          <button
            className={`btn ${cfg.buttonClass ?? 'btn-dark'}${busy ? ' is-loading' : ''}`} type="button" autoFocus disabled={busy} aria-busy={busy}
            onClick={async () => {
              setBusy(true)
              try {
                await cfg.action()
                setCfg(null)
              } catch (e) {
                toast(errorMessage(e), 'error')
              } finally {
                setBusy(false)
              }
            }}
          >{cfg.confirmLabel ?? 'Confirm'}</button>
        </>
      )}
    />
  )
  return [confirm, element]
}

// ---------------------------------------------------------------- states
export function EmptyState({ title, text, icon = 'emptyBox', children }) {
  return <div className="state"><Icon name={icon} /><h3>{title}</h3>{text && <p>{text}</p>}{children}</div>
}
export function ErrorState({ message, onRetry }) {
  return (
    <div className="state is-error">
      <Icon name="plug" /><h3>Could not load this data</h3><p>{message}</p>
      {onRetry && <button className="btn btn-secondary btn-sm" type="button" onClick={onRetry}><Icon name="refresh" />Try again</button>}
    </div>
  )
}

// ---------------------------------------------------------------- filters in the URL + paginated list
/**
 * Filters live in the URL (so a refresh keeps them), like before. `prefix` keeps two lists on one page apart.
 * Returns [values, set]; changing a filter goes back to page 1.
 */
export function useFilters(defaults = {}, prefix = '') {
  const [params, setParams] = useSearchParams()
  const values = { ...defaults }
  params.forEach((v, k) => { if (k.startsWith(prefix)) values[k.slice(prefix.length)] = v })
  const set = useCallback((patch) => {
    setParams((current) => {
      const next = new URLSearchParams(current)
      if (!('page' in patch)) next.delete(`${prefix}page`)
      Object.entries(patch).forEach(([k, v]) => {
        if (v === '' || v === null || v === undefined || (k === 'page' && Number(v) === 1)) next.delete(prefix + k)
        else next.set(prefix + k, v)
      })
      return next
    }, { replace: true })
  }, [setParams, prefix])
  return [values, set]
}

/** Fetches a paginated admin list for the current filters (newer requests replace older ones). */
export function useList(endpoint, query, { perPage = 15, enabled = true } = {}) {
  const [s, setS] = useState({ loading: true, error: null, response: null })
  const [tick, setTick] = useState(0)
  const key = JSON.stringify(query)
  useEffect(() => {
    if (!enabled) return undefined
    let cancelled = false
    setS((x) => ({ ...x, loading: true, error: null }))
    const params = Object.fromEntries(Object.entries({ ...query, per_page: perPage }).filter(([, v]) => v !== '' && v !== undefined && v !== null))
    api.get(`/admin${endpoint}`, { params })
      .then(({ data }) => !cancelled && setS({ loading: false, error: null, response: data }))
      .catch((error) => !cancelled && setS({ loading: false, error, response: null }))
    return () => { cancelled = true }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [endpoint, key, tick, enabled, perPage])
  const reload = useCallback(() => setTick((n) => n + 1), [])
  return { ...s, rows: s.response?.data ?? [], meta: s.response?.meta ?? {}, reload }
}

function pageList(current, last) {
  if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1)
  const sorted = [...new Set([1, last, current, current - 1, current + 1])].filter((p) => p >= 1 && p <= last).sort((a, b) => a - b)
  const out = []
  sorted.forEach((p, i) => { if (i && p - sorted[i - 1] > 1) out.push('…'); out.push(p) })
  return out
}

/** Session expired → back to the admin login page, which explains why. */
function Expired() {
  useEffect(() => { window.location.assign('/admin/login?expired=1') }, [])
  return null
}

/**
 * Table body + empty / no-results / error states + "Showing x–y of z" pager — the previous createList().
 * head: <tr> of <th>. renderRow(row) returns the cells; onRowClick opens a drawer (Enter works too).
 */
export function ListTable({ list, head, columns, renderRow, rowClass, onRowClick, rowLabel, empty, noResults, filtered, onClear, onPage, caption }) {
  const wrapRef = useRef(null)
  if (list.error?.response?.status === 401) return <Expired />
  const { current_page: current = 1, last_page: last = 1, from = 0, to = 0, total = 0 } = list.meta
  const showTable = list.loading || (!list.error && list.rows.length > 0)
  return (
    <>
      <div className="table-wrap" ref={wrapRef} hidden={!showTable}>
        <table className="table">
          {caption && <caption className="sr-only">{caption}</caption>}
          <thead>{head}</thead>
          <tbody>
            {list.loading
              ? Array.from({ length: 6 }, (_, r) => <tr key={r}>{Array.from({ length: columns }, (__, i) => <td key={i}><Skeleton w={['w-80', 'w-60', 'w-40', 'w-60', 'w-25'][i % 5]} /></td>)}</tr>)
              : list.rows.map((row) => (
                <tr
                  key={row.id}
                  className={[rowClass?.(row), onRowClick && 'is-clickable'].filter(Boolean).join(' ') || undefined}
                  tabIndex={onRowClick ? 0 : undefined}
                  aria-label={rowLabel?.(row)}
                  onClick={onRowClick ? (e) => { if (!e.target.closest('button, a')) onRowClick(row) } : undefined}
                  onKeyDown={onRowClick ? (e) => { if (e.key === 'Enter' && e.target === e.currentTarget) onRowClick(row) } : undefined}
                >{renderRow(row)}</tr>
              ))}
          </tbody>
        </table>
      </div>
      <div className="list-state">
        {list.error && <ErrorState message={errorMessage(list.error)} onRetry={list.reload} />}
        {!list.loading && !list.error && list.rows.length === 0 && (
          filtered
            ? <EmptyState icon="emptySearch" {...noResults}><button className="btn btn-secondary btn-sm" type="button" onClick={onClear}>Clear filters</button></EmptyState>
            : <EmptyState icon="emptyBox" {...empty} />
        )}
      </div>
      {!list.loading && !list.error && list.rows.length > 0 && onPage && (
        <div className="table-foot">
          <span>Showing <strong className="tabular">{from}–{to}</strong> of <strong className="tabular">{fmt.integer(total)}</strong></span>
          <nav className="pager" aria-label="Pagination">
            <button type="button" disabled={current <= 1} aria-label="Previous page" onClick={() => onPage(current - 1)}>‹</button>
            {pageList(current, last).map((p, i) => (p === '…'
              ? <span key={`g${i}`} className="gap">…</span>
              : <button key={p} type="button" aria-current={p === current ? 'page' : undefined} aria-label={`Page ${p}`} onClick={() => { onPage(p); wrapRef.current?.closest('.panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' }) }}>{p}</button>))}
            <button type="button" disabled={current >= last} aria-label="Next page" onClick={() => onPage(current + 1)}>›</button>
          </nav>
        </div>
      )}
    </>
  )
}

// ---------------------------------------------------------------- filter controls
/** Search box: debounced like before (320 ms). */
export function SearchField({ id, label, placeholder, value, onChange }) {
  const [text, setText] = useState(value ?? '')
  useEffect(() => { setText(value ?? '') }, [value])
  useEffect(() => {
    if ((value ?? '') === text) return undefined
    const t = setTimeout(() => onChange(text.trim()), 320)
    return () => clearTimeout(t)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text])
  return (
    <div className="search grow">
      <label className="sr-only" htmlFor={id}>{label}</label>
      <Icon name="search" />
      <input className="input" id={id} type="search" placeholder={placeholder} autoComplete="off" value={text} onChange={(e) => setText(e.target.value)} />
    </div>
  )
}
export function SelectField({ id, label, value, onChange, options, title }) {
  return (
    <>
      <label className="sr-only" htmlFor={id}>{label}</label>
      <select className="select" id={id} value={value ?? ''} title={title} onChange={(e) => onChange(e.target.value)}>
        {options.map(([v, text]) => <option key={v} value={v}>{text}</option>)}
      </select>
    </>
  )
}
export function DateRangeField({ id, label, fromTitle = 'From', toTitle = 'To', from, to, onChange }) {
  return (
    <div className="date-range" aria-label={label}>
      <label className="sr-only" htmlFor={`${id}-from`}>{fromTitle}</label>
      <input className="input" id={`${id}-from`} type="date" title={fromTitle} value={from ?? ''} max={to || undefined} onChange={(e) => onChange({ date_from: e.target.value })} />
      <span>to</span>
      <label className="sr-only" htmlFor={`${id}-to`}>{toTitle}</label>
      <input className="input" id={`${id}-to`} type="date" title={toTitle} value={to ?? ''} min={from || undefined} onChange={(e) => onChange({ date_to: e.target.value })} />
    </div>
  )
}

/** Laravel validation messages under their fields (the previous showErrors / submitForm). */
export function useFormErrors() {
  const [errors, setErrors] = useState({})
  const toast = useToast()
  const submit = async (request) => {
    setErrors({})
    try {
      return await request()
    } catch (e) {
      if (e.response?.status === 422 && e.response.data?.errors) setErrors(Object.fromEntries(Object.entries(e.response.data.errors).map(([k, v]) => [k, v[0]])))
      else toast(errorMessage(e), 'error')
      return null
    }
  }
  const fieldError = (name) => (errors[name] ? <div className="field-error" id={`err-${name}`}>{errors[name]}</div> : null)
  const invalid = (name) => (errors[name] ? { 'aria-invalid': 'true', 'aria-describedby': `err-${name}` } : {})
  return { submit, fieldError, invalid, setErrors }
}

// ---------------------------------------------------------------- app shell (sidebar + top bar)
const NAV = [
  { label: 'Overview', items: [{ key: 'dashboard', text: 'Dashboard' }] },
  { label: 'People', items: [{ key: 'customers', text: 'Customers' }, { key: 'vendors', text: 'Vendors', badge: 'pending_vendor_applications' }] },
  { label: 'Marketplace', items: [{ key: 'catalog', text: 'Categories & Events' }, { key: 'services', text: 'Services' }, { key: 'orders', text: 'Orders' }] },
  { label: 'Money', items: [{ key: 'payments', text: 'Payments' }, { key: 'finance', text: 'Finance' }] },
  { label: 'Community', items: [{ key: 'reviews', text: 'Reviews' }] },
]
export const PAGES = {
  dashboard: ['Dashboard', 'Marketplace activity at a glance'],
  customers: ['Customer accounts', 'Search customers, review their orders and manage account access'],
  vendors: ['Vendor management', 'Review applications and manage approved vendor accounts'],
  catalog: ['Categories & event types', 'The vocabulary vendors use to describe their services'],
  services: ['Services', 'Every service vendors offer, and whether customers can book it'],
  orders: ['Orders', 'Monitor bookings and their payments (read-only)'],
  payments: ['Payments', 'Card payments collected through Stripe and refunds returned to customers'],
  finance: ['Finance', 'Customer payments, platform commission, vendor earnings and payouts'],
  reviews: ['Reviews', 'Moderate ratings left on completed purchases'],
  settings: ['Profile', 'Your account details and password'],
}

export function Shell({ children }) {
  const { admin, meta } = useAdmin()
  const location = useLocation()
  const navigate = useNavigate()
  const page = location.pathname.split('/')[2] || 'dashboard'
  const [title, subtitle] = PAGES[page] ?? PAGES.dashboard
  const [navOpen, setNavOpen] = useState(false)
  const [menuOpen, setMenuOpen] = useState(false)
  const menuRef = useRef(null)
  // Collapsible sidebar (icons only, with tooltips). The choice is remembered; tablets start collapsed.
  const [collapsed, setCollapsed] = useState(() => {
    try {
      const saved = localStorage.getItem('fiesta.admin.sidebar')
      if (saved) return saved === 'collapsed'
    } catch { /* storage unavailable */ }
    return window.innerWidth < 1200
  })
  const toggleCollapsed = () => setCollapsed((c) => {
    try { localStorage.setItem('fiesta.admin.sidebar', c ? 'expanded' : 'collapsed') } catch { /* storage unavailable */ }
    return !c
  })

  useEffect(() => { setNavOpen(false); setMenuOpen(false) }, [location.pathname])
  useEffect(() => { document.title = `${title} · Fiesta Admin` }, [title])
  useEffect(() => {
    const onKey = (e) => { if (e.key === 'Escape') { setNavOpen(false); setMenuOpen(false) } }
    const onClick = (e) => { if (menuRef.current && !menuRef.current.contains(e.target)) setMenuOpen(false) }
    document.addEventListener('keydown', onKey)
    document.addEventListener('click', onClick)
    return () => { document.removeEventListener('keydown', onKey); document.removeEventListener('click', onClick) }
  }, [])

  const signOut = async () => {
    try { await api.post('/admin/logout') } finally { navigate('/admin/login?signed_out=1', { replace: true }); window.location.reload() }
  }
  const link = (item) => {
    const n = item.badge ? Number(meta?.[item.badge] || 0) : 0
    return (
      <li key={item.key}>
        <NavLink className="nav-link" to={`/admin/${item.key}`} data-tip={item.text} aria-label={collapsed ? item.text : undefined}>
          <Icon name={item.key} /><span className="nav-text">{item.text}</span>
          {n > 0 && <span className="nav-badge" aria-label={`${n} pending`}>{n > 99 ? '99+' : n}</span>}
        </NavLink>
      </li>
    )
  }

  return (
    <div className={`app${collapsed ? ' is-collapsed' : ''}`}>
      <aside className={`sidebar${navOpen ? ' is-open' : ''}`} id="sidebar">
        <Link className="brand" to="/admin/dashboard" aria-label="Fiesta admin home">
          <Logo variant="header" to={null} />
          <span className="brand-mono" aria-hidden="true">F</span>
          <span className="brand-portal">Admin portal</span>
        </Link>
        <nav className="nav" aria-label="Main navigation">
          {NAV.map((g) => <div key={g.label}><div className="nav-group-label">{g.label}</div><ul>{g.items.map(link)}</ul></div>)}
        </nav>
        <div className="nav-foot">
          <ul style={{ listStyle: 'none', margin: 0, padding: 0 }}>{link({ key: 'settings', text: 'Profile' })}</ul>
          <button type="button" className="nav-collapse" onClick={toggleCollapsed} aria-pressed={collapsed} aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'} data-tip={collapsed ? 'Expand sidebar' : undefined}>
            <Icon name={collapsed ? 'expand' : 'collapse'} /><span className="nav-text">Collapse sidebar</span>
          </button>
        </div>
      </aside>
      {navOpen && <div className="scrim is-visible" onClick={() => setNavOpen(false)} />}
      <div className="main">
        <header className="topbar" id="topbar">
          <button className="menu-toggle" type="button" aria-label="Open navigation" aria-expanded={navOpen} aria-controls="sidebar" onClick={() => setNavOpen((o) => !o)}><Icon name="menu" /></button>
          <div className="topbar-title"><h1>{title}</h1>{subtitle && <p>{subtitle}</p>}</div>
          <div className="topbar-spacer" />
          <span className="topbar-date">{new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date())}</span>
          <div className="account" ref={menuRef}>
            <button className="account-button" type="button" aria-haspopup="menu" aria-expanded={menuOpen} onClick={(e) => { e.stopPropagation(); setMenuOpen((o) => !o) }}>
              <span className="avatar">{fmt.initials(admin.name)}</span><span className="account-name">{admin.name}</span>
            </button>
            <div className="account-menu" role="menu" hidden={!menuOpen}>
              <div className="account-menu-head"><strong>{admin.name}</strong><span>{admin.email}</span></div>
              <Link role="menuitem" to="/admin/settings"><Icon name="user" /> Profile &amp; password</Link>
              <button role="menuitem" type="button" onClick={signOut}><Icon name="logout" /> Sign out</button>
            </div>
          </div>
        </header>
        <main className="content" id="content" tabIndex={-1}>{children}</main>
      </div>
    </div>
  )
}

// ---------------------------------------------------------------- full-page records (2026-12-11)
/*
 * Records open on their own page (replacing the side drawers): /admin/{section}/{id}.
 * The sidebar and top bar stay; the page shows breadcrumbs, a Back button, a header with the
 * record's status and actions, then its sections across the full width.
 */

/** Opens a record page and remembers the list (with its filters) for the Back button. */
export function useOpenRecord() {
  const navigate = useNavigate()
  const location = useLocation()
  return useCallback((path) => navigate(`/admin/${path}`, { state: { from: location.pathname + location.search } }), [navigate, location.pathname, location.search])
}

export function DetailPage({ section, sectionTo, eyebrow, title, chipsEl, actions, error, onRetry, loading, children }) {
  const navigate = useNavigate()
  const location = useLocation()
  const back = () => navigate(location.state?.from ?? sectionTo)
  useEffect(() => { window.scrollTo({ top: 0, behavior: 'instant' }) }, [location.pathname])
  return (
    <div className="record-page">
      <div className="record-nav">
        <button className="btn btn-secondary btn-sm record-back" type="button" onClick={back}>
          <span className="record-back__icon"><Icon name="arrowRight" /></span>Back
        </button>
        <nav className="crumbs" aria-label="Breadcrumb">
          <ol>
            <li><Link to={location.state?.from ?? sectionTo}>{section}</Link></li>
            <li aria-current="page">{title ?? '…'}</li>
          </ol>
        </nav>
      </div>
      {error ? <section className="panel record-body"><ErrorState message={errorMessage(error)} onRetry={onRetry} /></section> : (
        <>
          <header className="record-head">
            <div className="record-head__text">
              {eyebrow && <div className="eyebrow">{eyebrow}</div>}
              <h2>{title ?? 'Loading…'}</h2>
              {chipsEl && <div className="chips">{chipsEl}</div>}
            </div>
            {actions && <div className="record-head__actions">{actions}</div>}
          </header>
          <section className="panel record-body">{loading ? <DrawerSkeleton /> : children}</section>
        </>
      )}
    </div>
  )
}

/**
 * One image (admin forms): preview, upload / replace, remove (confirmed). The parent saves:
 * onUpload(file) and onRemove() return promises. JPG, PNG or WebP up to 5 MB (checked again by the server).
 */
const ADMIN_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
export function AdminImageField({ label, hint, url, onUpload, onRemove, disabledText }) {
  const id = useId()
  const input = useRef(null)
  const toast = useToast()
  const [confirm, confirmEl] = useConfirm()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [local, setLocal] = useState(null)
  useEffect(() => () => local && URL.revokeObjectURL(local), [local])

  const choose = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    if (!ADMIN_IMAGE_TYPES.includes(file.type)) return setError('Use a JPG, PNG or WebP image.')
    if (file.size > 5 * 1024 * 1024) return setError('The image must be 5 MB or smaller.')
    setError(null)
    setLocal(URL.createObjectURL(file))
    setBusy(true)
    try {
      await onUpload(file)
    } catch (err) {
      setError(errorMessage(err))
      setLocal(null)
    } finally {
      setBusy(false)
    }
  }
  const shown = local ?? url
  return (
    <div className="field image-field">
      <span className="label" id={`${id}-l`}>{label}</span>
      <div className="image-field__row">
        <div className={`image-field__preview${busy ? ' is-busy' : ''}`}>
          {shown ? <img src={shown} alt="" /> : <span className="muted">No image</span>}
        </div>
        <div className="image-field__actions">
          {disabledText ? <span className="hint">{disabledText}</span> : (
            <>
              <button className={`btn btn-secondary btn-sm${busy ? ' is-loading' : ''}`} type="button" disabled={busy} onClick={() => input.current?.click()}>
                <Icon name="plus" />{url ? 'Replace image' : 'Upload image'}
              </button>
              {url && !busy && (
                <button className="btn btn-ghost btn-sm" type="button" onClick={() => confirm({
                  title: 'Remove this image?', text: 'The home page will show the fallback instead. The file is deleted.', confirmLabel: 'Remove image', tone: 'danger', buttonClass: 'btn-danger',
                  action: async () => { const res = await onRemove(); toast(res?.data?.message ?? 'Image removed.') },
                })}>Remove</button>
              )}
            </>
          )}
        </div>
      </div>
      <span className="hint">{hint ?? 'JPG, PNG or WebP, up to 5 MB.'}</span>
      {error && <div className="field-error" role="alert">{error}</div>}
      <input ref={input} type="file" accept={ADMIN_IMAGE_TYPES.join(',')} hidden aria-labelledby={`${id}-l`} onChange={choose} />
      {confirmEl}
    </div>
  )
}
