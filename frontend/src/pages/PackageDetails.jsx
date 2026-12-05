import { Link, useParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { ErrorBlock, FavoriteButton, Img, Loading, Money } from '../components/ui.jsx'
import NotFound from './NotFound.jsx'
import './PackageDetails.css'

/*
 * Package details. Booking a package (one payment → separate bookings per service)
 * waits for the owner's decision on how the discount and commission combine.
 */
export default function PackageDetails() {
  const { id } = useParams()
  const { t, pick } = useI18n()
  const { data, loading, error, reload } = useApi(`/packages/${id}`)

  if (loading) return <Loading />
  if (error?.response?.status === 404) return <NotFound />
  if (error) return <div className="container section"><ErrorBlock onRetry={reload} /></div>

  const p = data.data

  return (
    <section className="container package-page">
      <nav className="breadcrumbs"><Link to="/packages">{t('nav.packages')}</Link><span>/</span><span>{pick(p)}</span></nav>

      <div className="package-hero">
        <div className="package-hero__img">
          <Img src={p.image_url} alt={pick(p)} ratio={4 / 3} sizes="(max-width: 900px) 100vw, 55vw" eager />
          <span className="ribbon" aria-hidden="true" />
        </div>
        <div className="package-hero__copy">
          {p.event_type && <span className="eyebrow">{pick(p.event_type)}</span>}
          <h1>{pick(p)}</h1>
          <p className="lead">{pick(p, 'description')}</p>
          {p.guest_count && <p className="muted">{t('packages.guests', { n: p.guest_count })}</p>}
          <div className="package-price">
            <div><span className="faint">{t('packages.was')}</span><s><Money amount={p.original_total} /></s></div>
            <div><span className="faint">{t('packages.now')}</span><strong><Money amount={p.price} /></strong></div>
            <span className="package-price__save">{t('packages.save', { p: p.saving_percent })}</span>
          </div>
          <div className="package-actions">
            <FavoriteButton type="package" id={p.id} />
            <p className="muted small">{t('packages.soon')}</p>
          </div>
        </div>
      </div>

      <h2 className="package-items-title">{t('packages.includes')}</h2>
      <ul className="package-items">
        {p.items.map((item) => (
          <li key={item.service.id}>
            <Link to={`/services/${item.service.id}`} className="package-item">
              <div className="package-item__img"><Img src={item.service.image} ratio={1} sizes="120px" /></div>
              <div>
                <span className="faint small">{pick(item.service.category)} · {pick(item.service.provider)}</span>
                <h3>{pick(item.service)}</h3>
                <span className="muted small">× {item.quantity}</span>
              </div>
              <div className="package-item__price">
                <s className="faint"><Money amount={item.original_total} /></s>
                <strong><Money amount={item.total} /></strong>
              </div>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  )
}
