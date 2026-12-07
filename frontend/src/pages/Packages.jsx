import { useSearchParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { Button } from '../components/ds/Button.jsx'
import { PackageTile } from '../components/ds/Cards.jsx'
import { Skeleton, StateBlock } from '../components/ds/Display.jsx'

/*
 * Packages page (2026-12-07): compact intro, an occasion filter built from the packages themselves
 * (only occasions that really have a package), and the shared package card.
 * The filter lives in the address (?occasion=birthday) so it survives the back button.
 */
export default function Packages() {
  const { t, pick } = useI18n()
  const [params, setParams] = useSearchParams()
  const occasion = params.get('occasion') ?? ''
  const { data, loading, error, reload } = useApi('/packages')

  const all = data?.data ?? []
  const occasions = [...new Map(all.filter((p) => p.event_type).map((p) => [p.event_type.slug, p.event_type])).values()]
  const list = occasion ? all.filter((p) => p.event_type?.slug === occasion) : all
  const choose = (slug) => setParams(slug ? { occasion: slug } : {}, { replace: true })

  return (
    <div className="fx-page">
      <div className="fx-container">
        <header className="fx-page-intro">
          <div className="fx-page-intro__text">
            <h1 className="fx-title">{t('packages.title')}</h1>
            <p>{t('packages.lead')}</p>
          </div>
        </header>

        {occasions.length > 1 && (
          <div className="fx-toolbar">
            <div className="fx-chips" role="group" aria-label={t('packages.occasionLabel')}>
              <button type="button" className="fx-chip" aria-pressed={!occasion} onClick={() => choose('')}>{t('packages.allOccasions')}</button>
              {occasions.map((o) => (
                <button key={o.slug} type="button" className="fx-chip" aria-pressed={occasion === o.slug} onClick={() => choose(o.slug)}>{pick(o, 'name')}</button>
              ))}
            </div>
            <div className="fx-toolbar__end">
              <span aria-live="polite">{t('packages.results', { n: list.length })}</span>
              {occasion && <button type="button" className="fx-toolbar__clear" onClick={() => choose('')}>{t('packages.clear')}</button>}
            </div>
          </div>
        )}

        {error ? (
          <StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={reload}>{t('common.retry')}</Button>} />
        ) : loading ? (
          <div className="fx-grid fx-grid--3">{Array.from({ length: 3 }).map((_, i) => <Skeleton key={i} height={480} radius={16} />)}</div>
        ) : list.length === 0 ? (
          <StateBlock title={t('packages.empty')} action={occasion && <Button size="sm" variant="ghost" onClick={() => choose('')}>{t('packages.clear')}</Button>} />
        ) : (
          <div className="fx-grid fx-grid--3">
            {list.map((p) => <PackageTile key={p.id} pkg={p} />)}
          </div>
        )}
      </div>
    </div>
  )
}
