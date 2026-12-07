import { Link } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { useApi } from '../lib/useApi.js'
import { HeartIcon } from '../components/Icons.jsx'
import { Button } from '../components/ds/Button.jsx'
import { PackageTile, ServiceTile } from '../components/ds/Cards.jsx'
import { Skeleton, StateBlock } from '../components/ds/Display.jsx'

/* Favorites (2026-12-07): the same service and package cards as the rest of the site. */
export default function Favorites() {
  const { t, pick } = useI18n()
  const { favoritesCount } = useSession()
  // Re-load when a heart is toggled so removed items disappear.
  const { data, loading, error, reload } = useApi('/me/favorites', { v: favoritesCount })

  const services = data?.data.services ?? []
  const packages = data?.data.packages ?? []

  return (
    <div className="fx-page">
      <div className="fx-container">
        <header className="fx-page-intro">
          <div className="fx-page-intro__text">
            <h1 className="fx-title">{t('favorites.title')}</h1>
            <p>{t('favorites.lead')}</p>
          </div>
        </header>

        {loading && !data ? (
          <div className="fx-grid">{Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} height={400} radius={16} />)}</div>
        ) : error ? (
          <StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={reload}>{t('common.retry')}</Button>} />
        ) : services.length + packages.length === 0 ? (
          <div className="fx-empty-panel">
            <StateBlock
              icon={<HeartIcon size={26} />}
              title={t('favorites.empty')}
              text={t('favorites.emptyText')}
              action={(
                <div className="fx-state__actions">
                  <Link to="/services" className="fx-btn fx-btn--primary">{t('favorites.explore')}</Link>
                  <Link to="/packages" className="fx-btn fx-btn--ghost">{t('favorites.explorePackages')}</Link>
                </div>
              )}
            />
          </div>
        ) : (
          <div className="fx-stack">
            {packages.length > 0 && (
              <section aria-labelledby="fav-packages">
                <h2 id="fav-packages" className="fx-title fx-title--md fx-stack__title">{t('nav.packages')}</h2>
                <div className="fx-grid fx-grid--3">{packages.map((p) => <PackageTile key={p.id} pkg={p} />)}</div>
              </section>
            )}
            {services.length > 0 && (
              <section aria-labelledby="fav-services">
                <h2 id="fav-services" className="fx-title fx-title--md fx-stack__title">{t('nav.services')}</h2>
                <div className="fx-grid">{services.map((s) => <ServiceTile key={s.id} service={s} to={`/services/${s.id}`} description={pick(s, 'excerpt')} />)}</div>
              </section>
            )}
          </div>
        )}
      </div>
    </div>
  )
}
