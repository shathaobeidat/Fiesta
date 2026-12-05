import { Link } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { FavoriteButton, Img, Money, Rating } from './ui.jsx'
import './Cards.css'

export function ServiceCard({ service }) {
  const { t, pick } = useI18n()
  const unit = t(`common.per.${service.pricing_method}`)

  return (
    <article className="service-card">
      <Link to={`/services/${service.id}`} className="service-card__media">
        <Img src={service.image} alt={pick(service)} ratio={4 / 5} sizes="(max-width: 640px) 100vw, (max-width: 1024px) 50vw, 25vw" />
      </Link>
      <FavoriteButton type="service" id={service.id} className="service-card__fav" />
      <div className="service-card__body">
        <span className="service-card__cat">{pick(service.category)}</span>
        <h3><Link to={`/services/${service.id}`}>{pick(service)}</Link></h3>
        <p className="service-card__provider">{t('common.by')} {pick(service.provider)}</p>
        <div className="service-card__meta">
          <span className="service-card__price">
            <Money amount={service.price} />
            {unit && <span className="faint"> / {unit}</span>}
          </span>
          <Rating rating={service.rating} count={service.reviews_count} />
        </div>
      </div>
    </article>
  )
}

/** Gift-inspired package card: pastel box, a soft ribbon, honest saving. */
export function PackageCard({ pkg, tone = 0 }) {
  const { t, pick } = useI18n()
  const tones = ['beige', 'blush', 'lavender']

  return (
    <article className={`package-card package-card--${tones[tone % 3]}`}>
      <Link to={`/packages/${pkg.id}`} className="package-card__media">
        <Img src={pkg.image_url} alt={pick(pkg)} ratio={4 / 3} sizes="(max-width: 640px) 100vw, (max-width: 1100px) 50vw, 25vw" />
        <span className="package-card__save">{t('packages.save', { p: pkg.saving_percent })}</span>
      </Link>
      <FavoriteButton type="package" id={pkg.id} className="package-card__fav" />
      <div className="package-card__body">
        <span className="package-card__ribbon" aria-hidden="true" />
        {pkg.event_type && <span className="eyebrow">{pick(pkg.event_type)}</span>}
        <h3><Link to={`/packages/${pkg.id}`}>{pick(pkg)}</Link></h3>
        <ul className="package-card__items">
          {pkg.items.map((item) => (
            <li key={item.service.id}>{pick(item.service)}</li>
          ))}
        </ul>
        <div className="package-card__price">
          <s className="faint"><Money amount={pkg.original_total} /></s>
          <strong><Money amount={pkg.price} /></strong>
        </div>
      </div>
    </article>
  )
}
