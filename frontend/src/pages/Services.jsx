import { useEffect, useState } from 'react'
import { Navigate, useNavigate, useParams, useSearchParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { ArrowIcon, SearchIcon } from '../components/Icons.jsx'
import { Button } from '../components/ds/Button.jsx'
import { Skeleton, StateBlock } from '../components/ds/Display.jsx'
import { ServiceTile } from '../components/ds/Cards.jsx'
import './Services.css'

/*
 * Services page (approved spec 2026-12-04).
 * - Every available service is shown immediately; no "Load more".
 * - Two filters: service category and event type. They combine, and can be cleared.
 *   Search and sort are kept from the previous page (approved).
 * - Filters live in the address, so links from the homepage open the page already filtered and
 *   the back button works. The occasion is part of the path (2026-12-12): /occasions/birthday;
 *   the other filters stay in the query (?category=sweets&sort=…). Older ?event_type= links redirect.
 */
export default function Services() {
  const { t, pick } = useI18n()
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const { occasion } = useParams()
  const category = params.get('category') ?? ''
  const eventType = occasion ?? ''
  const sort = params.get('sort') ?? 'recommended'
  const query = params.get('q') ?? ''
  const [q, setQ] = useState(query)

  const update = (changes) => {
    const next = new URLSearchParams(params)
    const { event_type: nextOccasion, ...rest } = changes
    Object.entries(rest).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if ('event_type' in changes) {
      // The occasion is the path: /occasions/{slug}, or back to /services for all occasions.
      const search = next.toString()
      navigate(`${nextOccasion ? `/occasions/${nextOccasion}` : '/services'}${search ? `?${search}` : ''}`, { replace: true })
      return
    }
    setParams(next, { replace: true })
  }

  // Search as you type, after a short pause.
  useEffect(() => {
    if (q.trim() === query) return undefined
    const id = setTimeout(() => update({ q: q.trim() || null }), 350)
    return () => clearTimeout(id)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q])

  const categories = useApi('/categories')
  const occasions = useApi('/event-types')
  const services = useApi('/services', {
    all: 1,
    sort,
    ...(category && { category }),
    ...(eventType && { event_type: eventType }),
    ...(query && { q: query }),
  })

  const list = services.data?.data ?? []
  const filtered = Boolean(category || eventType || query)
  const clear = () => {
    setQ('')
    navigate(`/services${sort !== 'recommended' ? `?sort=${sort}` : ''}`, { replace: true })
  }

  // Older links (/services?event_type=birthday) open the cleaner address.
  const legacy = params.get('event_type')
  if (legacy) {
    const rest = new URLSearchParams(params)
    rest.delete('event_type')
    return <Navigate to={`/occasions/${encodeURIComponent(legacy)}${rest.toString() ? `?${rest}` : ''}`} replace />
  }

  return (
    <div className="fx-page sv-page">
      <div className="fx-container">
        {/* Compact intro: title and one line, search on the same row (no big hero). */}
        <header className="fx-page-intro">
          <div className="fx-page-intro__text">
            <h1 className="fx-title">{t('services.title')}</h1>
            <p>{t('services.lead')}</p>
          </div>
          <label className="sv-search">
            <SearchIcon />
            <span className="fx-visually-hidden">{t('services.search')}</span>
            <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('services.search')} />
          </label>
        </header>

        {/* Filter 1: service category, as tabs. */}
        <nav className="sv-tabs" aria-label={t('services.categoryLabel')}>
          <button type="button" className="sv-tab" aria-pressed={!category} onClick={() => update({ category: null })}>{t('services.allCategories')}</button>
          {categories.data?.data?.map((c) => (
            <button key={c.slug} type="button" className="sv-tab" aria-pressed={category === c.slug} onClick={() => update({ category: c.slug })}>
              {pick(c, 'name')}
            </button>
          ))}
        </nav>

        {/* Filter 2: occasion. Then result count, clear and sort. */}
        <div className="sv-toolbar">
          <div className="sv-occasions" role="group" aria-labelledby="sv-event-label">
            <span id="sv-event-label" className="sv-label">{t('services.eventLabel')}</span>
            <div className="sv-chips">
              <button type="button" className="sv-chip" aria-pressed={!eventType} onClick={() => update({ event_type: null })}>{t('services.allEvents')}</button>
              {occasions.data?.data?.map((o) => (
                <button key={o.slug} type="button" className="sv-chip" aria-pressed={eventType === o.slug} onClick={() => update({ event_type: o.slug })}>
                  {pick(o, 'name')}
                </button>
              ))}
            </div>
          </div>
          <div className="sv-toolbar__end">
            <span id="sv-results" className="sv-count" aria-live="polite">{services.data ? t('services.results', { n: list.length }) : ''}</span>
            {filtered && <button type="button" className="sv-clear" onClick={clear}>{t('services.clear')}</button>}
            <label className="sv-sort">
              <span className="sv-label">{t('services.sort')}</span>
              <select value={sort} onChange={(e) => update({ sort: e.target.value === 'recommended' ? null : e.target.value })}>
                {Object.entries(t('services.sorts')).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
              </select>
            </label>
          </div>
        </div>

        <section aria-labelledby="sv-results">
        {services.error ? (
          <StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={services.reload}>{t('common.retry')}</Button>} />
        ) : services.loading && !services.data ? (
          <div className="fx-grid fx-grid--dense">{Array.from({ length: 8 }).map((_, i) => <div key={i} className="sv-skeleton"><Skeleton height="auto" radius={14} className="sv-skeleton__img" /><Skeleton height={20} width="70%" /><Skeleton height={14} width="45%" /></div>)}</div>
        ) : list.length ? (
          <div className={`fx-grid fx-grid--dense sv-grid${services.loading ? ' is-refreshing' : ''}`}>
            {list.map((s) => (
              <ServiceTile
                key={s.id}
                service={s}
                to={`/services/${s.id}`}
                description={pick(s, 'excerpt')}
                actions={<span className="sv-more" aria-hidden="true">{t('services.viewDetails')} <span className="sv-flip"><ArrowIcon size={16} /></span></span>}
              />
            ))}
          </div>
        ) : (
          <div className="sv-empty"><StateBlock title={t('services.empty')} text={t('services.emptyText')} action={<Button size="sm" variant="ghost" onClick={clear}>{t('services.clear')}</Button>} /></div>
        )}
        </section>
      </div>
    </div>
  )
}
