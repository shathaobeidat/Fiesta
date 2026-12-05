import { Link } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { useApi } from '../lib/useApi.js'
import { PackageCard, ServiceCard } from '../components/Cards.jsx'
import { EmptyState, ErrorBlock, Loading, PageHero } from '../components/ui.jsx'

export default function Favorites() {
  const { t } = useI18n()
  const { favoritesCount } = useSession()
  // Re-load when a heart is toggled so removed items disappear.
  const { data, loading, error, reload } = useApi('/me/favorites', { v: favoritesCount })

  const services = data?.data.services ?? []
  const packages = data?.data.packages ?? []

  return (
    <>
      <PageHero title={t('favorites.title')} />
      <section className="container section--tight">
        {loading && !data ? <Loading /> : error ? <ErrorBlock onRetry={reload} /> : services.length + packages.length === 0 ? (
          <EmptyState title={t('favorites.empty')} text={t('favorites.emptyText')} action={<Link to="/services" className="btn btn--primary">{t('home.heroCta')}</Link>} />
        ) : (
          <div style={{ display: 'grid', gap: 'var(--s8)' }}>
            {packages.length > 0 && (
              <div>
                <h2 style={{ marginBottom: 'var(--s5)' }}>{t('nav.packages')}</h2>
                <div className="package-grid">{packages.map((p, i) => <PackageCard key={p.id} pkg={p} tone={i} />)}</div>
              </div>
            )}
            {services.length > 0 && (
              <div>
                <h2 style={{ marginBottom: 'var(--s5)' }}>{t('nav.services')}</h2>
                <div className="card-grid">{services.map((s) => <ServiceCard key={s.id} service={s} />)}</div>
              </div>
            )}
          </div>
        )}
      </section>
    </>
  )
}
