import { Link } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { unsplash, unsplashSrcSet } from '../../lib/images.js'
import { PinIcon } from '../Icons.jsx'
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
 * `to` makes the whole card a link; `actions` adds buttons in the footer
 * (e.g. Replace / Remove inside the AI Planner).
 */
export function ServiceTile({ service, to, description, actions, showFavorite = true, editorial = true }) {
  const { t, pick, lang } = useI18n()
  // The provider's own pricing unit ("per kg"); units are written in English, so Arabic uses the generic one.
  const unit = lang === 'ar' || !service.pricing_unit ? t(`common.per.${service.pricing_method}`) : service.pricing_unit
  const name = pick(service, 'name')
  const Wrapper = to ? Link : 'article'

  return (
    <Wrapper to={to} className={`fx-card${editorial ? ' fx-card--editorial' : ''}${to ? ' fx-card--interactive' : ''}`}>
      <div className="fx-card__media">
        <CardImage src={service.image} alt={name} ratio={editorial ? 4 / 5 : 4 / 3} sizes="(max-width: 559px) 100vw, (max-width: 899px) 50vw, (max-width: 1359px) 33vw, 25vw" />
        {service.category && <Badge tone="blush">{pick(service.category, 'name')}</Badge>}
        {showFavorite && <FavoriteToggle type="service" id={service.id} name={name} />}
      </div>
      <div className="fx-card__body">
        <h3 className="fx-card__title">{name}</h3>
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
    </Wrapper>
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
