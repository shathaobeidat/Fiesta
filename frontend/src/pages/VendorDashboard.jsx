import { useState } from 'react'
import { Navigate } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api, readError } from '../lib/api.js'
import { useApi } from '../lib/useApi.js'
import { formatDate, formatMoney, formatTime } from '../lib/format.js'
import { Loading } from '../components/ui.jsx'
import { StatusBadge } from '../components/BookingBits.jsx'
import { CalendarIcon, PinIcon } from '../components/Icons.jsx'
import { Button } from '../components/ds/Button.jsx'
import { StateBlock } from '../components/ds/Display.jsx'
import './VendorDashboard.css'

/*
 * Vendor dashboard (minimal version, 2026-12-05).
 * The provider sees their paid bookings, moves each one forward one stage at a time
 * (Preparing → Ready → In progress → Completed) and can cancel one that has not started
 * (full refund to the customer). Every rule is checked again by the backend (/api/vendor/...).
 */
const VIEWS = ['active', 'completed', 'cancelled']

function BookingCard({ booking, onChanged }) {
  const { t, lang } = useI18n()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [cancelling, setCancelling] = useState(false)
  const [reason, setReason] = useState('')

  const act = async (request) => {
    setBusy(true)
    setError(null)
    try {
      await request()
      onChanged()
    } catch (e) {
      setError(readError(e, t('common.error')).message)
      setBusy(false)
    }
  }
  const advance = () => act(() => api.patch(`/vendor/bookings/${booking.id}/status`, { status: booking.next_status }))
  const cancel = (e) => {
    e.preventDefault()
    if (reason.trim()) act(() => api.post(`/vendor/bookings/${booking.id}/cancel`, { reason: reason.trim() }))
  }

  const b = booking
  return (
    <li className="vd-card">
      <div className="vd-card__when">
        <strong>{formatDate(b.event_date, lang, { day: 'numeric', month: 'short' })}</strong>
        <span>{formatTime(b.start_time, lang)}{b.end_time && ` – ${formatTime(b.end_time, lang)}`}</span>
      </div>

      <div className="vd-card__main">
        <div className="vd-card__head">
          <h3>{b.service}</h3>
          <StatusBadge status={b.status} />
        </div>
        <p className="vd-card__ref">{b.reference}</p>
        <dl className="vd-card__facts">
          {b.guest_count && <div><dt>{t('vendor.guests')}</dt><dd>{b.guest_count}</dd></div>}
          {b.options.length > 0 && <div><dt>{t('vendor.options')}</dt><dd>{b.options.join(' · ')}</dd></div>}
          {b.event_end_time && <div><dt>{t('vendor.eventEnds')}</dt><dd>{formatTime(b.event_end_time, lang)}</dd></div>}
          <div><dt>{t('vendor.customer')}</dt><dd>{b.customer.name}{b.customer.phone && <> · <a href={`tel:${b.customer.phone}`} dir="ltr">{b.customer.phone}</a></>}</dd></div>
          {b.notes && <div><dt>{t('vendor.notes')}</dt><dd>{b.notes}</dd></div>}
          {b.cancellation_reason && <div><dt>{t('vendor.reason')}</dt><dd>{b.cancellation_reason}</dd></div>}
        </dl>
        <p className="vd-card__where">
          <PinIcon size={15} /> {[b.event_address, b.delivery_area].filter(Boolean).join(' · ')}
          {b.map_url && <a href={b.map_url} target="_blank" rel="noreferrer">{t('vendor.openMap')}</a>}
        </p>

        {error && <p className="fx-field__error" role="alert">{error}</p>}

        {cancelling ? (
          <form className="vd-cancel" onSubmit={cancel}>
            <label htmlFor={`reason-${b.id}`}>{t('vendor.cancelReason')}</label>
            <textarea id={`reason-${b.id}`} className="fx-input" rows={2} maxLength={500} value={reason} onChange={(e) => setReason(e.target.value)} required />
            <p className="vd-cancel__note">{t('vendor.cancelNote')}</p>
            <div className="vd-card__actions">
              <Button type="submit" size="sm" variant="danger" loading={busy} disabled={busy || !reason.trim()}>{t('vendor.confirmCancel')}</Button>
              <Button size="sm" variant="ghost" onClick={() => setCancelling(false)} disabled={busy}>{t('vendor.keep')}</Button>
            </div>
          </form>
        ) : (b.next_status || b.can_cancel) && (
          <div className="vd-card__actions">
            {b.next_status && <Button size="sm" loading={busy} disabled={busy} onClick={advance}>{t(`vendor.to.${b.next_status}`)}</Button>}
            {b.can_cancel && <Button size="sm" variant="ghost" disabled={busy} onClick={() => setCancelling(true)}>{t('vendor.cancel')}</Button>}
          </div>
        )}
      </div>

      <div className="vd-card__money">
        <span>{t('vendor.yourEarning')}</span>
        <strong>{b.earning ? formatMoney(b.earning, lang) : '—'}</strong>
      </div>
    </li>
  )
}

export default function VendorDashboard() {
  const { t, lang } = useI18n()
  const { user, ready } = useSession()
  const [view, setView] = useState('active')
  const list = useApi('/vendor/bookings', { view })

  if (!ready) return <Loading />
  if (!user) return <Navigate to="/login" replace state={{ from: '/vendor' }} />
  if (user.role !== 'vendor') return <Navigate to="/" replace />

  const meta = list.data?.meta
  return (
    <div className="fx-page vd-page">
      <div className="fx-container">
        <header className="fx-page-intro">
          <div className="fx-page-intro__text">
            <h1 className="fx-title">{t('vendor.title')}</h1>
            <p>{t('vendor.lead', { name: user.name })}</p>
          </div>
          {meta && (
            <dl className="vd-earnings">
              <div><dt>{t('vendor.pending')}</dt><dd>{formatMoney(meta.earnings.pending, lang)}</dd></div>
              <div><dt>{t('vendor.available')}</dt><dd>{formatMoney(meta.earnings.available, lang)}</dd></div>
            </dl>
          )}
        </header>

        <div className="vd-tabs" role="tablist" aria-label={t('vendor.title')}>
          {VIEWS.map((v) => (
            <button key={v} type="button" role="tab" aria-selected={view === v} className={`vd-tab${view === v ? ' is-on' : ''}`} onClick={() => setView(v)}>
              {t(`vendor.views.${v}`)} {meta && <span>{meta.counts[v]}</span>}
            </button>
          ))}
        </div>

        {list.loading && !list.data ? <Loading /> : list.error ? (
          <StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={list.reload}>{t('common.retry')}</Button>} />
        ) : list.data.data.length === 0 ? (
          <StateBlock icon={<CalendarIcon size={22} />} title={t(`vendor.empty.${view}`)} />
        ) : (
          <ul className="vd-list">
            {list.data.data.map((b) => <BookingCard key={b.id} booking={b} onChanged={list.reload} />)}
          </ul>
        )}
      </div>
    </div>
  )
}
