import { Link, useParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { formatDate, formatMoney, formatTime } from '../lib/format.js'
import { ErrorBlock, Img, Loading, Money } from '../components/ui.jsx'
import { PaymentBadge, PayNowButton, StatusBadge, Timeline } from '../components/BookingBits.jsx'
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
      {b.can_pay && (
        <div className="banner banner--pay">
          <p>{t('bag.note')}</p>
          <PayNowButton group={b.checkout_group} />
        </div>
      )}

      <div className="booking-detail__grid">
        <div className="detail-card">
          <h2>{t('purchases.timeline')}</h2>
          {b.payment_status === 'paid' && b.status !== 'expired'
            ? <Timeline steps={b.timeline} />
            : <p className="muted">{t(`status.${b.status}`)}</p>}
        </div>

        <div className="detail-card">
          <dl className="detail-list">
            <div><dt>{t('purchases.provider')}</dt><dd>{pick(b.provider)}</dd></div>
            {b.provider?.phone && <div><dt>{t('purchases.contact')}</dt><dd dir="ltr">{b.provider.phone}</dd></div>}
            <div><dt>{t('purchases.when')}</dt><dd>{formatDate(b.event_date, lang)} · {formatTime(b.start_time, lang)} – {formatTime(b.end_time, lang)}</dd></div>
            {b.event_end_time && <div><dt>{t('purchases.eventEnds')}</dt><dd>{formatTime(b.event_end_time, lang)}</dd></div>}
            <div><dt>{t('purchases.where')}</dt><dd>{[b.event_address, b.delivery_area].filter(Boolean).join(' · ')}</dd></div>
            {b.location && <div><dt>{t('purchases.location')}</dt><dd><a href={b.location.map_url} target="_blank" rel="noreferrer">{t('checkout.openMap')}</a></dd></div>}
            {b.guest_count && <div><dt>{t('purchases.guests')}</dt><dd>{b.guest_count}</dd></div>}
            {b.service?.pricing_method !== 'per_person' && b.quantity > 1 && <div><dt>{t('purchases.qty')}</dt><dd>{b.quantity}</dd></div>}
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
          {b.payment_attempts?.length > 0 && (
            <>
              <h3 className="attempts-title">{t('purchases.attempts')}</h3>
              <ul className="attempts">
                {b.payment_attempts.map((a, i) => (
                  <li key={i}><PaymentBadge status={a.status} /> <span className="faint small">{formatDate(a.at, lang, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}</span></li>
                ))}
              </ul>
            </>
          )}
        </div>
      </div>
    </section>
  )
}
