import { Link, useParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { formatMoney } from '../lib/format.js'
import { ArrowIcon } from '../components/Icons.jsx'
import { ErrorBlock, Loading } from '../components/ui.jsx'
import { Badge, FavoriteToggle, Price } from '../components/ds/Display.jsx'
import { CardImage } from '../components/ds/Cards.jsx'
import AddPackageToCart from '../components/package/AddPackageToCart.jsx'
import NotFound from './NotFound.jsx'
import './PackageDetails.css'

/*
 * Package details (2026-12-07): image and a pricing card side by side, then the included services as cards.
 * "Add to cart" adds the whole package (its own date, time and area are chosen in a small form);
 * "Explore the included services" leads to the services below. Prices come from the server.
 */
export default function PackageDetails() {
  const { id } = useParams()
  const { t, pick, lang } = useI18n()
  const { data, loading, error, reload } = useApi(`/packages/${id}`)

  if (loading) return <Loading />
  if (error?.response?.status === 404) return <NotFound />
  if (error) return <div className="container section"><ErrorBlock onRetry={reload} /></div>

  const p = data.data
  const name = pick(p)

  return (
    <div className="fx-page pk-page">
      <div className="fx-container">
        <nav className="pk-crumbs" aria-label="Breadcrumb">
          <Link to="/packages">{t('nav.packages')}</Link><span aria-hidden="true">/</span><span aria-current="page">{name}</span>
        </nav>

        <div className="pk-hero">
          <div className="pk-hero__media">
            <CardImage src={p.image_url} alt={name} sizes="(max-width: 900px) 100vw, 720px" />
            {p.saving_percent > 0 && <Badge tone="butter">{t('packages.discount', { p: p.saving_percent })}</Badge>}
          </div>

          <div className="pk-hero__info">
            {p.event_type && <p className="fx-pkg__occasion">{pick(p.event_type)}</p>}
            <h1 className="fx-title pk-title">{name}</h1>
            <p className="pk-lead">{pick(p, 'description')}</p>
            <ul className="pk-facts">
              <li><strong>{p.items.length}</strong><span>{t('packages.factServices')}</span></li>
              {p.guest_count && <li><strong>{p.guest_count}</strong><span>{t('packages.factGuests')}</span></li>}
              {p.saving_percent > 0 && <li><strong>{p.saving_percent}%</strong><span>{t('packages.factDiscount')}</span></li>}
            </ul>

            <div className="pk-price">
              <div className="pk-price__row"><span>{t('packages.was')}</span><s>{formatMoney(p.original_total, lang)}</s></div>
              <div className="pk-price__row pk-price__row--now"><span>{t('packages.now')}</span><strong>{formatMoney(p.price, lang)}</strong></div>
              {Number(p.saving) > 0 && <p className="pk-price__save">{t('packages.youSave', { amount: formatMoney(p.saving, lang) })}</p>}
              <div className="pk-price__actions">
                <AddPackageToCart pkg={p} className="pk-price__cta" />
                <FavoriteToggle type="package" id={p.id} name={name} />
                <a href="#pk-included" className="fx-btn fx-btn--ghost fx-btn--lg pk-price__explore">{t('packages.exploreIncluded')}</a>
              </div>
            </div>
          </div>
        </div>

        <section id="pk-included" className="pk-included" aria-labelledby="pk-included-title">
          <h2 id="pk-included-title" className="fx-title fx-title--md">{t('packages.includes')}</h2>
          <ul className="pk-items">
            {p.items.map((item) => (
              <li key={item.service.id} className="pk-item">
                <div className="pk-item__media"><CardImage src={item.service.image} alt="" ratio={1} sizes="120px" /></div>
                <div className="pk-item__body">
                  <span className="pk-item__meta">{[pick(item.service.category), pick(item.service.provider)].filter(Boolean).join(' · ')}</span>
                  <h3 className="pk-item__name"><Link to={`/services/${item.service.id}`} className="fx-card__link">{pick(item.service)}</Link></h3>
                  <span className="pk-item__qty">× {item.quantity}</span>
                </div>
                <div className="pk-item__side">
                  <Price amount={item.total} original={item.original_total} />
                  <span className="pk-item__go" aria-hidden="true">{t('services.viewDetails')} <span className="fx-flip"><ArrowIcon size={14} /></span></span>
                </div>
              </li>
            ))}
          </ul>
        </section>
      </div>
    </div>
  )
}
