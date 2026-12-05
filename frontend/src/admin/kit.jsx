import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { Navigate, useLocation, useSearchParams } from 'react-router-dom'
import { api, readError } from '../lib/api.js'
import { useApi } from '../lib/useApi.js'
import { Button } from '../components/ds/Button.jsx'
import { Modal } from '../components/ds/Modal.jsx'
import { Skeleton, StateBlock } from '../components/ds/Display.jsx'
import { SearchIcon } from '../components/Icons.jsx'

/*
 * Shared building blocks of the React admin (rebuilt 2026-12-05).
 * Every page is: PageHeader → Toolbar (filters kept in the URL) → DataTable → Pagination,
 * with details in a side Drawer and risky actions behind ConfirmDialog.
 * All data comes from /api/admin (admin session required); nothing here is mocked.
 */

// ---------------------------------------------------------------- formatting
const money = new Intl.NumberFormat('en-JO', { minimumFractionDigits: 2, maximumFractionDigits: 3 })
export const fmt = {
  money: (v) => (v === null || v === undefined || v === '' ? '—' : `JOD ${money.format(Number(v))}`),
  date: (v) => (v ? new Date(v.length === 10 ? `${v}T00:00:00` : v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—'),
  dateTime: (v) => (v ? new Date(v).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—'),
  int: (v) => Number(v ?? 0).toLocaleString('en-GB'),
  label: (v) => (v ? String(v).replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase()) : '—'),
}

// ---------------------------------------------------------------- session
const AdminSession = createContext(null)
export const useAdmin = () => useContext(AdminSession)

export function AdminSessionProvider({ children }) {
  const [state, setState] = useState({ ready: false, admin: null, meta: null, denied: false })

  const refresh = useCallback(async () => {
    try {
      const { data } = await api.get('/admin/me')
      setState({ ready: true, admin: data.data, meta: data.meta, denied: false })
    } catch (e) {
      setState({ ready: true, admin: null, meta: null, denied: e.response?.status === 403 })
    }
  }, [])
  useEffect(() => { refresh() }, [refresh])

  const logout = useCallback(async () => {
    try { await api.post('/admin/logout') } finally { setState({ ready: true, admin: null, meta: null, denied: false }) }
  }, [])

  const value = useMemo(() => ({ ...state, refresh, logout }), [state, refresh, logout])
  return <AdminSession.Provider value={value}>{children}</AdminSession.Provider>
}

/** Admin pages need an active admin session; the API checks it again on every request. */
export function RequireAdmin({ children }) {
  const { ready, admin, denied } = useAdmin()
  const location = useLocation()
  if (!ready) return <div className="ad-boot"><Skeleton width={160} height={20} /></div>
  if (!admin) return <Navigate to={`/admin/login${denied ? '?denied=1' : ''}`} replace state={{ from: location.pathname + location.search }} />
  return children
}

// ---------------------------------------------------------------- data
/** A list page's filters live in the URL (shareable, survive reloads). Changing a filter returns to page 1. */
export function useListParams(defaults = {}) {
  const [params, setParams] = useSearchParams()
  const values = { ...defaults, ...Object.fromEntries(params) }
  const set = (patch) => {
    const next = { ...values, ...patch }
    if (!('page' in patch)) delete next.page
    Object.keys(next).forEach((k) => { if (next[k] === '' || next[k] === null || next[k] === undefined || next[k] === defaults[k]) delete next[k] })
    setParams(next, { replace: true })
  }
  return [values, set]
}

/** GET a paginated admin list with the current filters. */
export function useAdminList(path, values) {
  const query = Object.fromEntries(Object.entries(values).filter(([, v]) => v !== '' && v !== undefined))
  return useApi(path, query)
}

/** Runs an admin action and reports the result. */
export function useAction(toast) {
  const [busy, setBusy] = useState(false)
  const run = async (request, success) => {
    setBusy(true)
    try {
      const res = await request()
      if (success) toast.show(success)
      return res
    } catch (e) {
      toast.error(readError(e).message)
      throw e
    } finally {
      setBusy(false)
    }
  }
  return [run, busy]
}

/** The session ended (401): go back to the admin login page, which explains why. */
function Expired() {
  useEffect(() => { window.location.assign('/admin/login?expired=1') }, [])
  return null
}
const expired = (e) => e?.response?.status === 401

// ---------------------------------------------------------------- layout pieces
export function PageHeader({ title, lead, actions }) {
  return (
    <header className="ad-head">
      <div>
        <h1 className="ad-head__title">{title}</h1>
        {lead && <p className="ad-head__lead">{lead}</p>}
      </div>
      {actions && <div className="ad-head__actions">{actions}</div>}
    </header>
  )
}

export function Toolbar({ children }) {
  return <div className="ad-toolbar" role="search">{children}</div>
}

export function SearchBox({ value, onChange, placeholder = 'Search' }) {
  const [text, setText] = useState(value ?? '')
  useEffect(() => { setText(value ?? '') }, [value])
  // Searches after a short pause, so typing doesn't send a request per key.
  useEffect(() => {
    if ((value ?? '') === text) return undefined
    const id = setTimeout(() => onChange(text.trim()), 350)
    return () => clearTimeout(id)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text])
  return (
    <label className="ad-search">
      <SearchIcon size={16} />
      <span className="sr-only">{placeholder}</span>
      <input type="search" className="fx-input" value={text} placeholder={placeholder} onChange={(e) => setText(e.target.value)} />
    </label>
  )
}

export function Select({ label, value, onChange, options }) {
  return (
    <label className="ad-select">
      <span className="sr-only">{label}</span>
      <select className="fx-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)} aria-label={label}>
        {options.map(([v, text]) => <option key={v} value={v}>{text}</option>)}
      </select>
    </label>
  )
}

export function DateRange({ from, to, onChange }) {
  return (
    <div className="ad-dates">
      <label><span>From</span><input type="date" className="fx-input" value={from ?? ''} max={to || undefined} onChange={(e) => onChange({ date_from: e.target.value })} /></label>
      <label><span>To</span><input type="date" className="fx-input" value={to ?? ''} min={from || undefined} onChange={(e) => onChange({ date_to: e.target.value })} /></label>
    </div>
  )
}

export function Tabs({ value, onChange, items, label }) {
  return (
    <div className="ad-tabs" role="tablist" aria-label={label}>
      {items.map(([v, text, count]) => (
        <button key={v} type="button" role="tab" aria-selected={value === v} className={`ad-tab${value === v ? ' is-on' : ''}`} onClick={() => onChange(v)}>
          {text}{count !== undefined && count !== null && <span>{count}</span>}
        </button>
      ))}
    </div>
  )
}

const TONES = {
  paid: 'ok', active: 'ok', approved: 'ok', completed: 'ok', visible: 'ok', available: 'ok', bookable: 'ok',
  pending: 'warn', pending_payment: 'warn', preparing: 'info', ready: 'info', in_progress: 'info', confirmed: 'info',
  failed: 'bad', rejected: 'bad', disabled: 'bad', cancelled: 'bad', refunded: 'muted', expired: 'muted', hidden: 'muted', inactive: 'muted',
}
export function Chip({ value, children }) {
  return <span className={`ad-chip ad-chip--${TONES[value] ?? 'muted'}`}>{children ?? fmt.label(value)}</span>
}

export function StatCard({ label, value, meta, tone }) {
  return (
    <div className={`ad-stat${tone ? ` ad-stat--${tone}` : ''}`}>
      <span className="ad-stat__label">{label}</span>
      <strong className="ad-stat__value">{value}</strong>
      {meta && <span className="ad-stat__meta">{meta}</span>}
    </div>
  )
}

/**
 * Table that turns into stacked cards on phones. columns: [{ key, label, render, align, hideSm }].
 * Rows are clickable when onRowClick is given (also with Enter / Space).
 */
export function DataTable({ columns, list, rows, onRowClick, empty = 'Nothing to show.', rowKey = (r) => r.id }) {
  const data = rows ?? list?.data?.data
  if (expired(list?.error)) return <Expired />
  if (list?.error) {
    return <StateBlock tone="error" icon="!" title={readError(list.error).message} action={<Button size="sm" variant="ghost" onClick={list.reload}>Try again</Button>} />
  }
  if (!data && list?.loading) {
    return <div className="ad-table-skeleton">{[0, 1, 2, 3, 4].map((i) => <Skeleton key={i} height={44} radius={10} />)}</div>
  }
  if (!data?.length) return <StateBlock title={empty} />
  return (
    <div className={`ad-table-wrap${list?.loading ? ' is-busy' : ''}`}>
      <table className="ad-table">
        <thead>
          <tr>{columns.map((c) => <th key={c.key} className={[c.align === 'end' && 'is-end', c.hideSm && 'hide-sm'].filter(Boolean).join(' ')} scope="col">{c.label}</th>)}</tr>
        </thead>
        <tbody>
          {data.map((row) => (
            <tr
              key={rowKey(row)}
              className={onRowClick ? 'is-link' : undefined}
              tabIndex={onRowClick ? 0 : undefined}
              onClick={onRowClick ? () => onRowClick(row) : undefined}
              onKeyDown={onRowClick ? (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onRowClick(row) } } : undefined}
            >
              {columns.map((c) => (
                <td key={c.key} data-label={c.label} className={[c.align === 'end' && 'is-end', c.hideSm && 'hide-sm'].filter(Boolean).join(' ')}>
                  <div className="ad-td">{c.render ? c.render(row) : row[c.key] ?? '—'}</div>
                </td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}

/** Laravel paginator meta → Previous / Next. */
export function Pagination({ list, onPage }) {
  const meta = list?.data?.meta
  if (!meta || meta.last_page <= 1) return meta?.total ? <p className="ad-pages__info">{fmt.int(meta.total)} total</p> : null
  return (
    <nav className="ad-pages" aria-label="Pagination">
      <p className="ad-pages__info">{meta.from}–{meta.to} of {fmt.int(meta.total)}</p>
      <div>
        <Button size="sm" variant="ghost" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>Previous</Button>
        <span className="ad-pages__now">Page {meta.current_page} of {meta.last_page}</span>
        <Button size="sm" variant="ghost" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>Next</Button>
      </div>
    </nav>
  )
}

export function Drawer({ open, onClose, title, children }) {
  return <Modal open={open} onClose={onClose} title={title} placement="drawer">{children}</Modal>
}

/** Details as label / value rows. items: [[label, value]] — empty values are skipped. */
export function Details({ items }) {
  return (
    <dl className="ad-details">
      {items.filter(([, v]) => v !== null && v !== undefined && v !== '').map(([k, v]) => <div key={k}><dt>{k}</dt><dd>{v}</dd></div>)}
    </dl>
  )
}

export function ConfirmDialog({ open, title, text, confirm = 'Confirm', danger = false, busy = false, onConfirm, onClose, children }) {
  return (
    <Modal open={open} onClose={busy ? () => {} : onClose} title={title}>
      <div className="ad-confirm">
        {text && <p>{text}</p>}
        {children}
        <div className="ad-confirm__actions">
          <Button variant="ghost" onClick={onClose} disabled={busy}>Cancel</Button>
          <Button variant={danger ? 'danger' : 'primary'} loading={busy} disabled={busy} onClick={onConfirm}>{confirm}</Button>
        </div>
      </div>
    </Modal>
  )
}

/** Loads one record for a drawer. */
export function useRecord(path) {
  return useApi(path)
}

export function DrawerState({ record, children }) {
  if (expired(record.error)) return <Expired />
  if (record.error) return <StateBlock tone="error" icon="!" title={readError(record.error).message} action={<Button size="sm" variant="ghost" onClick={record.reload}>Try again</Button>} />
  if (!record.data) return <div className="ad-table-skeleton">{[0, 1, 2].map((i) => <Skeleton key={i} height={60} radius={12} />)}</div>
  return children(record.data)
}
