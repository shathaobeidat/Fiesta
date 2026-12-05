import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { PackageCard } from '../components/Cards.jsx'
import { EmptyState, ErrorBlock, Loading, PageHero } from '../components/ui.jsx'
import '../components/Cards.css'

export default function Packages() {
  const { t } = useI18n()
  const { data, loading, error, reload } = useApi('/packages')

  return (
    <>
      <PageHero eyebrow={t('packages.eyebrow')} title={t('packages.title')} lead={t('packages.lead')} />
      <section className="container section--tight">
        {loading ? <Loading /> : error ? <ErrorBlock onRetry={reload} /> : data.data.length === 0 ? (
          <EmptyState title={t('packages.empty')} />
        ) : (
          <div className="package-grid">
            {data.data.map((p, i) => <PackageCard key={p.id} pkg={p} tone={i} />)}
          </div>
        )}
      </section>
    </>
  )
}
