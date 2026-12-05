import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { api } from '../lib/api.js'
import { useApi } from '../lib/useApi.js'
import { formatDate, formatTime } from '../lib/format.js'
import { EmptyState, ErrorBlock, Img, Loading, Money, PageHero } from '../components/ui.jsx'
import { PayNowButton, StatusBadge } from '../components/BookingBits.jsx'
import { CalendarIcon, CheckIcon } from '../components/Icons.jsx'
import './Purchases.css'

export default function Purchases() {
  const { t, pick, lang } = useI18n()
  const [params, setParams] = useSearchParams()
  const filter = params.get('filter') ?? 'all'
  const group = params.get('checkout')
  const [banner, setBanner] = useState(null)

  // Back from Stripe: ask the backend to confirm with Stripe directly (works before the webhook arrives).
  useEffect(() => {
    if (!group) return
    if (params.get('cancelled')) {
      setBanner({ type: 'info', text: t('purchases.cancelled') })
      return
    }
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
          {Object.entries(t('purchases.filters')).map(([key, label]) => (
            <button key={key} type="button" className="chip" aria-pressed={filter === key}
              onClick={() => setParams(key === 'all' ? {} : { filter: key }, { replace: true })}>{label}</button>
          ))}
        </div>

        {list.loading && !list.data ? <Loading /> : list.error ? <ErrorBlock onRetry={list.reload} /> : list.data.data.length === 0 ? (
          <EmptyState title={t('purchases.empty')} text={t('purchases.emptyText')} action={<Link to="/services" className="btn btn--primary">{t('home.heroCta')}</Link>} />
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
                    <StatusBadge status={b.payment_status === 'refunded' ? 'refunded' : b.status} />
                    <strong><Money amount={b.price.total} /></strong>
                    {b.can_pay && <PayNowButton group={b.checkout_group} className="btn btn--soft btn--sm" />}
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
