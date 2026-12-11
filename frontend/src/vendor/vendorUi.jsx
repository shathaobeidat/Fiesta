import { createContext, useCallback, useContext, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api, readError } from '../lib/api.js'
import { useApi } from '../lib/useApi.js'
import { useToast } from '../components/ds/Toast.jsx'
import { formatMoney } from '../lib/format.js'
import { Button } from '../components/ds/Button.jsx'
import { Skeleton, StateBlock } from '../components/ds/Display.jsx'
import { Modal } from '../components/ds/Modal.jsx'

/*
 * Shared pieces of the provider workspace (/vendor/*).
 * Data freshness: every read goes through useVendorApi, whose cache key includes the signed-in
 * provider and a version number. After any change (status, cancellation, service, availability,
 * profile) a page calls refresh(), so the detail, lists, overview and earnings reload.
 */
const VendorDataContext = createContext(null)

export function VendorDataProvider({ children }) {
  const { user } = useSession()
  const [version, setVersion] = useState(0)
  const refresh = useCallback(() => setVersion((v) => v + 1), [])
  const value = useMemo(() => ({ key: `${user?.id ?? 0}.${version}`, refresh }), [user?.id, version, refresh])
  return <VendorDataContext.Provider value={value}>{children}</VendorDataContext.Provider>
}

export function useVendorData() {
  return useContext(VendorDataContext)
}

/** GET a vendor endpoint; reloads when the params, the provider or the data version change. */
export function useVendorApi(url, params) {
  const { key } = useVendorData()
  return useApi(url, url ? { ...(params ?? {}), _v: key } : undefined)
}

export function useMoney() {
  const { lang } = useI18n()
  return useCallback((amount) => formatMoney(amount ?? '0', lang), [lang])
}

export function PageHead({ title, lead, action, back }) {
  return (
    <header className="vx-head">
      {back}
      <div className="vx-head__row">
        <div className="vx-head__text">
          <h1 className="fx-title vx-head__title">{title}</h1>
          {lead && <p className="vx-head__lead">{lead}</p>}
        </div>
        {action && <div className="vx-head__action">{action}</div>}
      </div>
    </header>
  )
}

export function BackLink({ to, children }) {
  return (
    <Link to={to} className="vx-back">
      <span aria-hidden="true" className="vx-flip">←</span> {children}
    </Link>
  )
}

/** One compact figure. With `to`, the whole card opens the related filtered view. */
export function Metric({ label, value, hint, to, tone = 'blush', loading }) {
  const body = (
    <>
      <span className="vx-metric__label">{label}</span>
      <strong className="vx-metric__value">{loading ? <Skeleton width={90} height={28} /> : value}</strong>
      {hint && <span className="vx-metric__hint">{hint}</span>}
    </>
  )
  return to
    ? <Link to={to} className={`vx-metric vx-metric--${tone} vx-metric--link`}>{body}</Link>
    : <div className={`vx-metric vx-metric--${tone}`}>{body}</div>
}

export function Panel({ title, action, children, className = '', id }) {
  return (
    <section className={`vx-panel ${className}`} aria-labelledby={title ? `${id ?? title}-title` : undefined}>
      {(title || action) && (
        <div className="vx-panel__head">
          {title && <h2 id={`${id ?? title}-title`} className="vx-panel__title">{title}</h2>}
          {action}
        </div>
      )}
      {children}
    </section>
  )
}

/** Loading, error (with retry) and not-found states for a request made with useApi. */
export function LoadGate({ state, children, rows = 3 }) {
  const { t } = useI18n()
  if (state.error) {
    const notFound = state.error.response?.status === 404
    return (
      <div className="vx-state">
        <StateBlock
          tone="error"
          icon="!"
          title={notFound ? t('vendor.state.notFound') : t('vendor.state.error')}
          action={!notFound && <Button size="sm" variant="ghost" onClick={state.reload}>{t('vendor.state.retry')}</Button>}
        />
      </div>
    )
  }
  if (!state.data) {
    return (
      <div className="vx-skeletons" aria-busy="true" aria-label={t('vendor.state.loading')}>
        {Array.from({ length: rows }).map((_, i) => <Skeleton key={i} height={56} radius={12} />)}
      </div>
    )
  }
  return children(state.data)
}

export function Empty({ title, text, action }) {
  return <div className="vx-state"><StateBlock title={title} text={text} action={action} /></div>
}

export function Pagination({ meta, onPage }) {
  const { t } = useI18n()
  if (!meta || meta.last_page <= 1) return null
  return (
    <nav className="vx-pages" aria-label={t('vendor.bookings.pagination')}>
      <Button size="sm" variant="ghost" disabled={meta.current_page <= 1} onClick={() => onPage(meta.current_page - 1)}>{t('vendor.bookings.prev')}</Button>
      <span aria-live="polite">{t('vendor.bookings.page', { p: meta.current_page, n: meta.last_page })}</span>
      <Button size="sm" variant="ghost" disabled={meta.current_page >= meta.last_page} onClick={() => onPage(meta.current_page + 1)}>{t('vendor.bookings.next')}</Button>
    </nav>
  )
}

/** Confirmation dialog with an optional body; the confirm button shows a spinner while busy. */
export function ConfirmDialog({ open, title, children, confirmLabel, cancelLabel, onConfirm, onClose, busy, danger }) {
  const { t } = useI18n()
  return (
    <Modal open={open} onClose={busy ? () => {} : onClose} title={title} closeLabel={t('nav.close')}>
      <div className="vx-confirm">
        {children}
        <div className="vx-confirm__actions">
          <Button variant="ghost" onClick={onClose} disabled={busy}>{cancelLabel}</Button>
          <Button variant={danger ? 'danger' : 'primary'} loading={busy} onClick={onConfirm}>{confirmLabel}</Button>
        </div>
      </div>
    </Modal>
  )
}

/** A booking status in the provider's words (Pending to prepare, Active booking, Ready, Delivered, Cancelled). */
export function VendorStatus({ status }) {
  const { t } = useI18n()
  return <span className={`badge badge--${status}`}>{t(`vendor.status.${status}`)}</span>
}

/** A small preview of an image link (Unsplash links are resized by Unsplash; other links load as they are). */
export function thumb(url, width = 240) {
  if (!url || !url.includes('images.unsplash.com')) return url
  return `${url}${url.includes('?') ? '&' : '?'}w=${width}&h=${Math.round(width * 0.75)}&fit=crop&q=70`
}

/*
 * The next fulfilment step (Start preparing → Mark as ready → Mark as delivered), always confirmed
 * first. The server checks every step again (own booking, no skipping, delivered on the event day).
 *   const step = useStepAction(); step.ask(booking); ... {step.dialog}
 */
export function useStepAction() {
  const { t } = useI18n()
  const toast = useToast()
  const { refresh } = useVendorData()
  const [booking, setBooking] = useState(null)
  const [busy, setBusy] = useState(false)
  const next = booking?.next_action?.status

  const run = async () => {
    setBusy(true)
    try {
      await api.patch(`/vendor/bookings/${booking.id}/status`, { status: next })
      toast?.show(t('vendor.moved', { status: t(`vendor.status.${next}`) }))
      setBooking(null)
      refresh() // detail, lists, overview and earnings reload
    } catch (e) {
      toast?.error(readError(e, t('common.error')).message)
    } finally {
      setBusy(false)
    }
  }

  const dialog = (
    <ConfirmDialog open={Boolean(booking)} title={next ? t(`vendor.step.title.${next}`) : ''} confirmLabel={next ? t(`vendor.to.${next}`) : ''}
      cancelLabel={t('vendor.step.keep')} onConfirm={run} onClose={() => setBooking(null)} busy={busy}>
      {booking && <p className="vx-muted"><strong>{booking.service}</strong> · <span dir="ltr">{booking.reference}</span></p>}
      {next && <p className="vx-muted">{t(`vendor.step.text.${next}`)}</p>}
    </ConfirmDialog>
  )

  return { ask: setBooking, dialog, busyId: busy ? booking?.id : null }
}

/** Turns a Laravel 422 into { field: message } for inputs named with dots (options.0.name). */
export function fieldErrors(error) {
  const fields = error?.response?.data?.errors ?? {}
  return Object.fromEntries(Object.entries(fields).map(([k, v]) => [k, v[0]]))
}
