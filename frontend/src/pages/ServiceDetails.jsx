import { Link, useParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { formatMoney } from '../lib/format.js'
import { CheckIcon, PinIcon } from '../components/Icons.jsx'
import { Badge, FavoriteToggle, Rating, Skeleton, StateBlock } from '../components/ds/Display.jsx'
import { Button } from '../components/ds/Button.jsx'
import { CardImage } from '../components/ds/Cards.jsx'
import ServiceGallery from '../components/service/ServiceGallery.jsx'
import BookingPanel from '../components/service/BookingPanel.jsx'
import ServiceReviews from '../components/service/ServiceReviews.jsx'
import NotFound from './NotFound.jsx'
import './ServiceDetails.css'

/*
 * Service Details page (approved spec 2026-12-04): overview, pricing & booking information,
 * category specifications, customisation, provider, reviews, quantity and Add to cart.
 * Everything comes from the selected service (GET /api/services/{id}).
 * No date or time picker: the event date and time are chosen at Checkout.
 */
export default function ServiceDetails() {
  const { id } = useParams()
  const { t, pick, lang } = useI18n()
  const { data, loading, error, reload } = useApi(`/services/${id}`)

  if (loading && !data) {
    return (
      <div className="fx-container sd-page sd-layout">
        <div className="sd-main"><Skeleton height={460} radius={22} /><Skeleton height={40} width="60%" /><Skeleton height={120} /></div>
        <Skeleton height={520} radius={22} />
      </div>
    )
  }
  if (error?.response?.status === 404) return <NotFound />
  if (error) return <div className="fx-container sd-page"><StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={reload}>{t('common.retry')}</Button>} /></div>

  const s = data.data
  const name = pick(s, 'name')
  const rules = s.booking_rules ?? {}
  const unit = lang === 'ar' || !s.pricing_unit ? t(`common.per.${s.pricing_method}`) : s.pricing_unit
  const advance = rules.advance_notice_days ?? 0

  return (
    <div className="sd-page">
      <div className="fx-container">
        <nav className="sd-crumbs" aria-label="Breadcrumb">
          <Link to="/services">{t('detail.breadcrumb')}</Link>
          <span aria-hidden="true">/</span>
          {s.category && <><Link to={`/services?category=${s.category.slug}`}>{pick(s.category, 'name')}</Link><span aria-hidden="true">/</span></>}
          <span aria-current="page">{name}</span>
        </nav>

        <div className="sd-layout">
          <div className="sd-main">
            {/* A. Overview — above the gallery (2026-12-07) so the name, rating and provider show first */}
            <header className="sd-head">
              <div className="sd-head__badges">
                {s.category && <Badge tone="blush">{pick(s.category, 'name')}</Badge>}
              </div>
              <div className="sd-head__title">
                <h1 className="fx-title fx-title--lg">{name}</h1>
                <FavoriteToggle type="service" id={s.id} name={name} />
              </div>
              <div className="sd-head__meta">
                <Rating rating={s.rating} count={s.reviews_count} />
                {s.provider && <span>{t('detail.by')} <strong>{pick(s.provider, 'name')}</strong></span>}
                {s.provider?.city && <span className="sd-inline"><PinIcon /> {s.provider.city}</span>}
              </div>
              {s.event_types?.length > 0 && (
                <div className="sd-occasions">
                  <span className="sd-label">{t('detail.occasions')}</span>
                  {s.event_types.map((e) => <Badge key={e.slug} tone="lavender">{pick(e, 'name')}</Badge>)}
                </div>
              )}
            </header>

            <ServiceGallery images={s.images ?? []} name={name} />


            <section className="sd-section" aria-labelledby="sd-about">
              <h2 id="sd-about" className="sd-section__title">{t('detail.about')}</h2>
              <p className="fx-lead">{pick(s, 'description')}</p>
              {s.inclusions?.length > 0 && (
                <>
                  <h3 className="sd-subtitle">{t('detail.includes')}</h3>
                  <ul className="sd-checks">
                    {s.inclusions.map((inc) => <li key={inc.en}><CheckIcon size={16} /> {lang === 'ar' ? inc.ar || inc.en : inc.en}</li>)}
                  </ul>
                </>
              )}
            </section>

            {/* B. Pricing & booking information */}
            <section className="sd-section" aria-labelledby="sd-pricing">
              <h2 id="sd-pricing" className="sd-section__title">{t('detail.pricing')}</h2>
              <div className="sd-facts">
                <div className="sd-fact sd-fact--price">
                  <span className="sd-label">{s.quantity_based ? unit : t('detail.priceFixed')}</span>
                  <strong>{formatMoney(s.price, lang)}</strong>
                </div>
                <div className="sd-fact">
                  <span className="sd-label">{t('detail.advance')}</span>
                  <strong>{advance === 0 ? t('detail.sameDay') : advance === 1 ? t('detail.day') : t('detail.days', { n: advance })}</strong>
                </div>
                {s.quantity_based && rules.min_quantity && (
                  <div className="sd-fact">
                    <span className="sd-label">{t('detail.minQuantity')}</span>
                    <strong>{rules.min_quantity}</strong>
                  </div>
                )}
                {s.duration_minutes > 0 && (
                  <div className="sd-fact">
                    <span className="sd-label">{t('detail.duration')}</span>
                    <strong>{s.duration_minutes % 60 === 0 ? t('detail.hoursN', { n: s.duration_minutes / 60 }) : t('detail.minutes', { n: s.duration_minutes })}</strong>
                  </div>
                )}
              </div>
              {s.provider?.delivery_zones?.length > 0 && (
                <p className="sd-areas">
                  <span className="sd-label">{t('detail.deliversTo')}</span>{' '}
                  {s.provider.delivery_zones.map((z) => (lang === 'ar' ? z.area_ar || z.area : z.area)).join(lang === 'ar' ? '، ' : ', ')}
                </p>
              )}
            </section>

            {/* C. Specifications (only the fields of this category) */}
            {s.specifications?.length > 0 && (
              <section className="sd-section" aria-labelledby="sd-specs">
                <h2 id="sd-specs" className="sd-section__title">{t('detail.specs')}</h2>
                <dl className="sd-specs">
                  {s.specifications.map((spec) => (
                    <div key={spec.key}>
                      <dt>{lang === 'ar' ? spec.label_ar : spec.label}</dt>
                      <dd>{lang === 'ar' ? spec.value_ar || spec.value : spec.value}</dd>
                    </div>
                  ))}
                </dl>
              </section>
            )}

            {/* E. Provider */}
            {s.provider && <ProviderSection provider={s.provider} />}

            {/* G. Reviews */}
            <ServiceReviews service={s} />
          </div>

          {/* D + H. Customisation, quantity, total, Add to cart */}
          <aside className="sd-aside" aria-label={t('detail.customize')}>
            <div className="sd-aside__price">
              <span className="fx-price__now">{formatMoney(s.price, lang)}</span>
              <span className="fx-muted">{s.quantity_based ? unit : t('detail.priceFixed')}</span>
            </div>
            <BookingPanel service={s} />
          </aside>
        </div>
      </div>
    </div>
  )
}

/* E. Provider name, profile, rating and portfolio (from the provider's public profile). */
function ProviderSection({ provider }) {
  const { t, pick } = useI18n()
  const profile = useApi(`/providers/${provider.id}`)
  const p = profile.data?.data
  const name = pick(provider, 'name')
  const initials = name.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase()

  return (
    <section className="sd-section" aria-labelledby="sd-provider">
      <h2 id="sd-provider" className="sd-section__title">{t('detail.provider')}</h2>
      <div className="sd-provider">
        {provider.logo_url ? <img className="fx-provider__logo" src={provider.logo_url} alt="" /> : <span className="fx-provider__logo" aria-hidden="true">{initials}</span>}
        <div className="sd-provider__info">
          <h3>{name}</h3>
          <Rating rating={p?.rating ?? null} count={p?.reviews_count} />
          {[provider.address, provider.city].filter(Boolean).length > 0 && <p className="sd-inline fx-muted"><PinIcon /> {[provider.address, provider.city].filter(Boolean).join(', ')}</p>}
        </div>
        <FavoriteToggle type="vendor" id={provider.id} name={name} />
      </div>
      {pick(provider, 'description') && <p className="fx-text">{pick(provider, 'description')}</p>}
      {p?.portfolio?.length > 0 && (
        <>
          <h3 className="sd-subtitle">{t('detail.portfolio')}</h3>
          <div className="sd-portfolio">
            {p.portfolio.slice(0, 6).map((src) => <CardImage key={src} src={src} alt="" ratio={1} sizes="160px" />)}
          </div>
        </>
      )}
    </section>
  )
}
