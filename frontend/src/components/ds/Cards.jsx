import { Link } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { unsplash, unsplashSrcSet } from '../../lib/images.js'
import { formatMoney } from '../../lib/format.js'
import { ArrowIcon, CheckIcon, PinIcon } from '../Icons.jsx'
import { Badge, FavoriteToggle, Price, Rating } from './Display.jsx'

/* Image for design-system cards (Unsplash id or full URL), sharp on every screen density. */
export function CardImage({ src, alt = '', ratio = 4 / 3, sizes = '(max-width: 720px) 100vw, 33vw' }) {
  if (!src) return null
  const external = /^https?:/.test(src) && !src.includes('images.unsplash.com')
  return (
    <img
      src={external ? src : unsplash(src, 1200, { height: Math.round(1200 / ratio) })}
      srcSet={external ? undefined : unsplashSrcSet(src, [480, 800, 1200, 1600], { ratio })}
      sizes={sizes}
      alt={alt}
      loading="lazy"
      decoding="async"
    />
  )
}

/*
 * Service card (design system). `service` is the API's service card shape.
 * `to` makes the whole card clickable through one stretched link (the favorite button and any
 * `actions` stay separate buttons, never nested inside the link). `actions` adds buttons in the
 * footer (e.g. Replace / Remove inside the AI Planner).
 */
export function ServiceTile({ service, to, description, actions, showFavorite = true, editorial = true, sizes }) {
  const { t, pick, lang } = useI18n()
  // The provider's own pricing unit ("per kg"); units are written in English, so Arabic uses the generic one.
  const unit = lang === 'ar' || !service.pricing_unit ? t(`common.per.${service.pricing_method}`) : service.pricing_unit
  const name = pick(service, 'name')

  return (
    <article className={`fx-card${editorial ? ' fx-card--editorial' : ''}${to ? ' fx-card--interactive' : ''}`}>
      <div className="fx-card__media">
        <CardImage src={service.image} alt="" ratio={4 / 3} sizes={sizes ?? '(max-width: 559px) 100vw, (max-width: 899px) 50vw, (max-width: 1279px) 33vw, 340px'} />
        {service.category && <Badge tone="blush">{pick(service.category, 'name')}</Badge>}
        {showFavorite && <FavoriteToggle type="service" id={service.id} name={name} />}
      </div>
      <div className="fx-card__body">
        <h3 className="fx-card__title">
          {to ? <Link to={to} className="fx-card__link">{name}</Link> : name}
        </h3>
        <div className="fx-card__meta">
          {service.provider && <span>{t('common.by')} {pick(service.provider, 'name')}</span>}
          <Rating rating={service.rating} count={service.reviews_count} />
        </div>
        {description && <p className="fx-card__text">{description}</p>}
        <div className="fx-card__foot">
          <Price amount={service.price} unit={unit} />
          {actions}
        </div>
      </div>
    </article>
  )
}

/*
 * Package card (design system, 2026-12-07): one card for the homepage, the Packages page and Favorites.
 * Discount, saving and prices come straight from the package API (nothing is calculated or hardcoded here).
 */
export function PackageTile({ pkg, sizes = '(max-width: 599px) 100vw, (max-width: 1023px) 50vw, 440px' }) {
  const { t, pick, lang } = useI18n()
  const name = pick(pkg, 'name')
  const items = pkg.items ?? []
  const shown = items.slice(0, 3)
  const saving = Number(pkg.saving) > 0

  return (
    <article className="fx-card fx-card--editorial fx-card--interactive fx-pkg">
      <div className="fx-card__media">
        <CardImage src={pkg.image_url} alt="" sizes={sizes} />
        {pkg.saving_percent > 0 && <Badge tone="butter">{t('packages.discount', { p: pkg.saving_percent })}</Badge>}
        <FavoriteToggle type="package" id={pkg.id} name={name} />
      </div>
      <div className="fx-card__body">
        {pkg.event_type && <p className="fx-pkg__occasion">{pick(pkg.event_type, 'name')}</p>}
        <h3 className="fx-card__title"><Link to={`/packages/${pkg.id}`} className="fx-card__link">{name}</Link></h3>
        <p className="fx-card__meta">
          <span>{t('packages.servicesIncluded', { n: items.length })}</span>
          {pkg.guest_count && <span>· {t('packages.perGuest', { n: pkg.guest_count })}</span>}
        </p>
        <ul className="fx-pkg__services">
          {shown.map((i) => <li key={i.service.id}><CheckIcon size={14} /> <span>{pick(i.service, 'name')}</span></li>)}
          {items.length > shown.length && <li className="fx-pkg__more">{t('packages.more', { n: items.length - shown.length })}</li>}
        </ul>
        <div className="fx-card__foot fx-pkg__foot">
          <div className="fx-pkg__price">
            <Price amount={pkg.price} original={pkg.original_total} />
            {saving && <span className="fx-pkg__save">{t('packages.youSave', { amount: formatMoney(pkg.saving, lang) })}</span>}
          </div>
          <span className="fx-pkg__cta" aria-hidden="true">{t('packages.viewPackage')} <span className="fx-flip"><ArrowIcon size={16} /></span></span>
        </div>
      </div>
    </article>
  )
}

/* Provider card: logo (or initials), name, city, rating and a favorite toggle. */
export function ProviderCard({ provider, onOpen, showFavorite = true }) {
  const { pick } = useI18n()
  const name = pick(provider, 'name')
  const initials = name?.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase()

  return (
    <article className="fx-card fx-provider">
      {provider.logo
        ? <img className="fx-provider__logo" src={provider.logo} alt="" />
        : <span className="fx-provider__logo" aria-hidden="true">{initials}</span>}
      <div>
        <h3 className="fx-provider__name">
          {onOpen ? <button type="button" className="fx-link fx-link--button" onClick={onOpen}>{name}</button> : name}
        </h3>
        <div className="fx-card__meta">
          {provider.city && <span><PinIcon /> {provider.city}</span>}
          <Rating rating={provider.rating} count={provider.reviews_count} />
        </div>
      </div>
      {showFavorite && <FavoriteToggle type="vendor" id={provider.id} name={name} />}
    </article>
  )
}
