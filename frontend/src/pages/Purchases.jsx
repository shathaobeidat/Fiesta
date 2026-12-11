import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { api } from '../lib/api.js'
import { useApi } from '../lib/useApi.js'
import { formatDate, formatTime } from '../lib/format.js'
import { EmptyState, ErrorBlock, Img, Loading, Money, PageHero } from '../components/ui.jsx'
import { StatusBadge } from '../components/BookingBits.jsx'
import { CalendarIcon, CheckIcon } from '../components/Icons.jsx'
import './Purchases.css'

/*
 * My Purchases (lifecycle approved 2026-12-11): only paid bookings, in three sections.
 *  Upcoming  → active (Upcoming), prepare (Preparing), ready
 *  Completed → delivered
 *  Cancelled → cancelled, with their refund
 * Unpaid lines never appear here: they stay in the bag until the payment succeeds.
 */
const FILTERS = ['upcoming', 'completed', 'cancelled']

export default function Purchases() {
  const { t, pick, lang } = useI18n()
  const [params, setParams] = useSearchParams()
  const filter = FILTERS.includes(params.get('filter')) ? params.get('filter') : 'upcoming'
  const group = params.get('checkout')
  const [banner, setBanner] = useState(null)

  // Back from Stripe: ask the backend to confirm with Stripe directly (works before the webhook arrives).
  useEffect(() => {
    if (!group) return
    setBanner({ type: 'checking', text: t('purchases.checking') })
    api.get(`/checkout/${group}`, { params: { session_id: params.get('session_id') } })
      .then(({ data }) => setBanner(data.data.paid
        ? { type: 'success', title: t('purchases.successTitle'), text: t('purchases.successText') }
        : { type: 'info', text: t('purchases.checking') }))
      .catch(() => setBanner(null))
      .finally(() => list.reload())
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [group])

  const list = useApi('/me/bookings', { filter })

  return (
    <>
      <PageHero title={t('purchases.title')} lead={t('purchases.lead')} />
      <section className="container purchases">
        {banner && (
          <div className={`banner banner--${banner.type}`} role="status">
            {banner.type === 'checking' ? <span className="spinner" /> : banner.type === 'success' ? <CheckIcon /> : null}
            <div>{banner.title && <strong>{banner.title}</strong>}<p>{banner.text}</p></div>
          </div>
        )}

        <div className="chips purchases__filters">
          {FILTERS.map((key) => (
            <button key={key} type="button" className="chip" aria-pressed={filter === key}
              onClick={() => setParams(key === 'upcoming' ? {} : { filter: key }, { replace: true })}>{t(`purchases.filters.${key}`)}</button>
          ))}
        </div>

        {list.loading && !list.data ? <Loading /> : list.error ? <ErrorBlock onRetry={list.reload} /> : list.data.data.length === 0 ? (
          <EmptyState title={t(`purchases.empty.${filter}`)} text={t('purchases.emptyText')} action={<Link to="/services" className="btn btn--primary">{t('home.heroCta')}</Link>} />
        ) : (
          <ul className="booking-list">
            {list.data.data.map((b) => (
              <li key={b.id}>
                <Link to={`/purchases/${b.id}`} className="booking-row">
                  <div className="booking-row__img"><Img src={b.service?.image} ratio={1} sizes="96px" /></div>
                  <div className="booking-row__info">
                    <span className="faint small">{b.reference} · {pick(b.provider)}</span>
                    <h3>{pick(b.service)}</h3>
                    <span className="booking-row__when"><CalendarIcon /> {formatDate(b.event_date, lang)} · {formatTime(b.start_time, lang)}</span>
                  </div>
                  <div className="booking-row__side">
                    <StatusBadge status={b.status === 'cancelled' && b.payment_status === 'refunded' ? 'cancelled_refunded' : b.status} />
                    <strong><Money amount={b.price.total} /></strong>
                  </div>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  )
}
