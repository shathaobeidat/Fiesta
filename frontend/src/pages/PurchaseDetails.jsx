import { Link, useParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { formatDate, formatMoney, formatTime } from '../lib/format.js'
import { ErrorBlock, Img, Loading, Money } from '../components/ui.jsx'
import { PaymentBadge, StatusBadge, Timeline } from '../components/BookingBits.jsx'
import NotFound from './NotFound.jsx'
import './Purchases.css'

export default function PurchaseDetails() {
  const { id } = useParams()
  const { t, pick, lang } = useI18n()
  const { data, loading, error, reload } = useApi(`/me/bookings/${id}`)

  if (loading) return <Loading />
  if (error?.response?.status === 404) return <NotFound />
  if (error) return <div className="container section"><ErrorBlock onRetry={reload} /></div>

  const b = data.data
  const refunded = b.refund

  return (
    <section className="container booking-detail">
      <nav className="breadcrumbs"><Link to="/purchases">{t('purchases.title')}</Link><span>/</span><span>{b.reference}</span></nav>

      <div className="booking-detail__head">
        <div className="booking-detail__img"><Img src={b.service?.image} ratio={1} sizes="160px" eager /></div>
        <div>
          <span className="eyebrow">{t('purchases.reference')} {b.reference}</span>
          <h1>{pick(b.service)}</h1>
          <div className="booking-detail__badges">
            <StatusBadge status={b.status} />
            <PaymentBadge status={b.payment_status} />
          </div>
        </div>
      </div>

      {refunded && (
        <div className="banner banner--info">
          <p>{t(refunded.status === 'refunded' ? 'purchases.refunded' : 'purchases.refundProcessing', { amount: formatMoney(refunded.amount, lang) })}</p>
        </div>
      )}

      <div className="booking-detail__grid">
        <div className="detail-card">
          <h2>{t('purchases.timeline')}</h2>
          {b.status === 'cancelled'
            ? <p className="muted">{b.cancellation?.reason || t('status.cancelled')}</p>
            : <Timeline steps={b.timeline} />}
        </div>

        <div className="detail-card">
          <dl className="detail-list">
            <div><dt>{t('purchases.provider')}</dt><dd>{pick(b.provider)}</dd></div>
            {b.provider?.phone && <div><dt>{t('purchases.contact')}</dt><dd dir="ltr">{b.provider.phone}</dd></div>}
            <div><dt>{t('purchases.when')}</dt><dd>{formatDate(b.event_date, lang)} · {formatTime(b.start_time, lang)}{b.end_time && ` – ${formatTime(b.end_time, lang)}`}</dd></div>
            {b.event_end_time && <div><dt>{t('purchases.eventEnds')}</dt><dd>{formatTime(b.event_end_time, lang)}</dd></div>}
            <div><dt>{t('purchases.where')}</dt><dd>{[b.event_address, b.delivery_area].filter(Boolean).join(' · ')}</dd></div>
            {b.location && <div><dt>{t('purchases.location')}</dt><dd><a href={b.location.map_url} target="_blank" rel="noreferrer">{t('checkout.openMap')}</a></dd></div>}
            {b.guest_count && <div><dt>{t('purchases.guests')}</dt><dd>{b.guest_count}</dd></div>}
            {b.service?.pricing_method === 'duration' && <div><dt>{t('purchases.hours')}</dt><dd>{t('bag.hours', { n: b.quantity })}</dd></div>}
            {!['per_person', 'duration'].includes(b.service?.pricing_method) && b.quantity > 1 && <div><dt>{t('purchases.qty')}</dt><dd>{b.quantity}</dd></div>}
            {b.options.length > 0 && <div><dt>{t('purchases.options')}</dt><dd>{b.options.map((o) => pick(o)).join(', ')}</dd></div>}
            {b.notes && <div><dt>{t('purchases.notes')}</dt><dd>{b.notes}</dd></div>}
          </dl>
        </div>

        <div className="detail-card">
          <h2>{t('purchases.price')}</h2>
          <dl className="quote">
            <div><dt>{t('service.subtotal')}</dt><dd><Money amount={b.price.subtotal} /></dd></div>
            {Number(b.price.discount) > 0 && <div><dt>−</dt><dd><Money amount={b.price.discount} /></dd></div>}
            <div><dt>{t('service.delivery')}</dt><dd><Money amount={b.price.delivery_fee} /></dd></div>
            <div className="quote__total"><dt>{t('service.total')}</dt><dd><Money amount={b.price.total} /></dd></div>
          </dl>
          {b.paid_at && <p className="faint small">{t('purchases.paidOn', { date: formatDate(b.paid_at, lang, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) })}</p>}
        </div>
      </div>
    </section>
  )
}
