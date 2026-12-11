import { useEffect, useMemo, useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { api } from '../../lib/api.js'
import { useApi } from '../../lib/useApi.js'
import { formatMoney, formatTime } from '../../lib/format.js'
import { PinIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { CardImage } from '../ds/Cards.jsx'
import { Badge, FavoriteToggle, Price, Rating, Skeleton, StateBlock } from '../ds/Display.jsx'
import { Modal } from '../ds/Modal.jsx'

/* ---------- Gift box (closed until the customer opens it) ---------- */
export function GiftBox({ pack, isOpen, wasOpened, onOpen }) {
  const { t, lang } = useI18n()

  return (
    <button
      type="button"
      className={`pl-gift pl-gift--${pack.level}${isOpen ? ' is-open' : ''}${wasOpened ? ' was-opened' : ''}`}
      aria-pressed={isOpen}
      aria-controls="pl-package-panel"
      onClick={onOpen}
    >
      <span className="pl-gift__art" aria-hidden="true">
        <span className="pl-gift__lid"><span className="pl-gift__bow" /></span>
        <span className="pl-gift__body" />
        <span className="pl-gift__glow" />
      </span>
      <span className="pl-gift__label">
        <strong>{t(`planner.levels.${pack.level}`)}</strong>
        {wasOpened
          ? <span className="pl-gift__price">{formatMoney(pack.data.totals.total, lang)}</span>
          : <span className="pl-gift__hint">{t('planner.tapToOpen')}</span>}
        {pack.customized && <Badge tone="butter">{t('planner.customized')}</Badge>}
      </span>
    </button>
  )
}

/* ---------- One service inside an opened box (mini service catalog) ---------- */
export function CatalogCard({ line, onReplace, onRemove, onProvider, onOpen, busy }) {
  const { t, pick, lang } = useI18n()
  const service = line.service
  const name = pick(service, 'name')
  const description = lang === 'ar' ? line.description_ar || line.description : line.description

  return (
    <article className="fx-card fx-card--editorial pl-service">
      <div className="pl-service__media">
        {/* The picture and the name open the service (the package stays as it is behind it). */}
        {onOpen
          ? <button type="button" className="pl-service__open" onClick={() => onOpen(service.id)} aria-label={t('planner.openService', { name })}><CardImage src={service.image} alt="" sizes="(max-width: 720px) 100vw, 30vw" /></button>
          : <CardImage src={service.image} alt={name} sizes="(max-width: 720px) 100vw, 30vw" />}
        {service.category && <Badge tone="blush">{pick(service.category, 'name')}</Badge>}
        <FavoriteToggle type="service" id={service.id} name={name} />
      </div>
      <div className="pl-service__body">
        <h3 className="fx-card__title">
          {onOpen ? <button type="button" className="pl-service__title" onClick={() => onOpen(service.id)}>{name}</button> : name}
        </h3>
        {service.provider && (onProvider ? (
          <button type="button" className="fx-link fx-link--button pl-service__provider" onClick={() => onProvider(service.provider.id)}>
            {t('common.by')} {pick(service.provider, 'name')}
          </button>
        ) : (
          <span className="pl-service__provider fx-muted">{t('common.by')} {pick(service.provider, 'name')}</span>
        ))}
        <Rating rating={service.rating} count={service.reviews_count} />
        {description && <p className="fx-card__text pl-clamp">{description}</p>}
        <p className="pl-service__meta">
          {line.quantity > 1 && <span>{t('planner.qty', { q: line.quantity, unit: t(`common.per.${service.pricing_method}`) })}</span>}
          {line.start_time && <span>{t('planner.at', { time: formatTime(line.start_time, lang) })}</span>}
        </p>
        <div className="pl-service__foot">
          <Price amount={line.price} />
          {(onReplace || onRemove) && (
            <span className="pl-service__actions">
              {onReplace && <Button size="sm" variant="ghost" onClick={onReplace} disabled={busy}>{t('planner.replace')}</Button>}
              {onRemove && <Button size="sm" variant="quiet" onClick={onRemove} disabled={busy}>{t('planner.remove')}</Button>}
            </span>
          )}
        </div>
      </div>
    </article>
  )
}

/*
 * Replace (same category only, spec 9.8) or add (every category) — only services that are
 * really available for the event's date, time and area. Prices shown are the backend's.
 */
export function ServicePicker({ mode, filters, currentIds, lang, onPick, onClose }) {
  const { t, pick } = useI18n()
  const [state, setState] = useState({ loading: true, items: [], error: false })
  const [category, setCategory] = useState('all')
  const open = mode !== null

  useEffect(() => {
    if (!open) return undefined
    let cancelled = false
    setState({ loading: true, items: [], error: false })
    setCategory('all')
    api.post('/planner/services', {
      filters, lang, exclude: currentIds,
      ...(mode.type === 'replace' ? { category: mode.line.category } : {}),
    })
      .then(({ data }) => !cancelled && setState({ loading: false, items: data.data, error: false }))
      .catch(() => !cancelled && setState({ loading: false, items: [], error: true }))
    return () => { cancelled = true }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open, mode?.type, mode?.line?.service?.id])

  const categories = useMemo(() => {
    const seen = new Map()
    state.items.forEach((i) => i.service.category && seen.set(i.category, i.service.category))
    return [...seen.entries()]
  }, [state.items])

  if (!open) return null

  const title = mode.type === 'replace' ? t('planner.replaceTitle', { name: pick(mode.line.service, 'name') }) : t('planner.addTitle')
  const lead = mode.type === 'replace'
    ? t('planner.replaceLead', { category: mode.line.service.category ? pick(mode.line.service.category, 'name') : '' })
    : t('planner.addLead')
  const shown = category === 'all' ? state.items : state.items.filter((i) => i.category === category)

  return (
    <Modal open onClose={onClose} title={title} wide closeLabel={t('nav.close')}>
      <p className="fx-muted pl-picker__lead">{lead}</p>
      {mode.type === 'add' && categories.length > 1 && (
        <div className="pl-chips pl-picker__filters" role="group">
          <button type="button" className={`pl-chip${category === 'all' ? ' is-on' : ''}`} aria-pressed={category === 'all'} onClick={() => setCategory('all')}>{t('planner.all')}</button>
          {categories.map(([slug, c]) => (
            <button key={slug} type="button" className={`pl-chip${category === slug ? ' is-on' : ''}`} aria-pressed={category === slug} onClick={() => setCategory(slug)}>
              {pick(c, 'name')}
            </button>
          ))}
        </div>
      )}
      {state.loading && <div className="pl-picker__grid">{[0, 1, 2].map((i) => <Skeleton key={i} height={260} radius={18} />)}</div>}
      {state.error && <StateBlock tone="error" icon="!" title={t('common.error')} />}
      {!state.loading && !state.error && shown.length === 0 && <StateBlock title={t('planner.noAlternatives')} />}
      <div className="pl-picker__grid">
        {shown.map((option) => (
          <div key={option.service.id} className="pl-picker__item">
            <CatalogCard line={option} />
            <Button block onClick={() => onPick(option)}>{mode.type === 'replace' ? t('planner.pickThis') : t('planner.add')}</Button>
          </div>
        ))}
      </div>
    </Modal>
  )
}

/* ---------- A service of the package, opened from its card (2026-12-11) ----------
 * Shown in a side panel so the generated package stays exactly as it is; "Back to the package"
 * closes it. Uses the public service page data (GET /api/services/{id}).
 */
export function ServicePreview({ serviceId, onClose }) {
  const { t, pick, lang } = useI18n()
  const { data, loading, error } = useApi(serviceId ? `/services/${serviceId}` : null)
  const s = data?.data
  const [image, setImage] = useState(0)
  useEffect(() => setImage(0), [serviceId])
  const unit = s && t(`common.per.${s.pricing_method}`)

  return (
    <Modal open={serviceId !== null} onClose={onClose} title={s ? pick(s, 'name') : t('planner.serviceDetails')} placement="drawer" closeLabel={t('nav.close')}>
      <div className="pl-preview">
        {loading && <><Skeleton height={220} radius={14} /><Skeleton height={18} /><Skeleton height={60} /></>}
        {error && <StateBlock tone="error" icon="!" title={t('common.error')} />}
        {s && (
          <>
            <div className="pl-preview__gallery">
              <CardImage src={s.images?.[image] ?? s.image} alt={pick(s, 'name')} sizes="420px" />
              {s.images?.length > 1 && (
                <div className="pl-preview__thumbs">
                  {s.images.map((src, i) => (
                    <button key={src} type="button" aria-pressed={i === image} aria-label={t('planner.photo', { n: i + 1 })} onClick={() => setImage(i)}>
                      <CardImage src={src} alt="" ratio={1} sizes="64px" />
                    </button>
                  ))}
                </div>
              )}
            </div>
            <div className="pl-preview__head">
              {s.category && <Badge tone="blush">{pick(s.category, 'name')}</Badge>}
              <Rating rating={s.rating} />
              {s.provider && <span className="fx-muted">{t('common.by')} {pick(s.provider, 'name')}</span>}
            </div>
            <Price amount={s.price} unit={unit} />
            {pick(s, 'description') && <p className="fx-text">{pick(s, 'description')}</p>}
            {s.inclusions?.length > 0 && (
              <div>
                <h3 className="pl-provider__title">{t('planner.included')}</h3>
                <ul className="pl-preview__list">{s.inclusions.map((i) => <li key={i.en}>{lang === 'ar' ? i.ar || i.en : i.en}</li>)}</ul>
              </div>
            )}
            {s.specifications?.length > 0 && (
              <dl className="pl-preview__specs">
                {s.specifications.map((sp) => <div key={sp.key}><dt>{pick(sp, 'label')}</dt><dd>{pick(sp, 'value')}</dd></div>)}
              </dl>
            )}
          </>
        )}
        <Button block variant="ghost" onClick={onClose}><span className="pl-flip" aria-hidden="true">←</span> {t('planner.backToPackage')}</Button>
      </div>
    </Modal>
  )
}

/* ---------- Provider details (spec 9.14): info, rating, portfolio, location, reviews ---------- */
export function ProviderDrawer({ providerId, onClose }) {
  const { t, pick, lang } = useI18n()
  const { data, loading } = useApi(providerId ? `/providers/${providerId}` : null)
  const p = data?.data
  const name = p ? pick(p, 'name') : ''
  const initials = name.split(' ').map((w) => w[0]).slice(0, 2).join('').toUpperCase()

  return (
    <Modal open={providerId !== null} onClose={onClose} title={p ? name : t('planner.provider')} placement="drawer" closeLabel={t('nav.close')}>
      {loading && <div className="pl-provider"><Skeleton height={56} radius={28} width={56} /><Skeleton height={18} /><Skeleton height={140} radius={14} /></div>}
      {p && (
        <div className="pl-provider">
          <div className="pl-provider__head">
            {p.logo ? <img className="fx-provider__logo" src={p.logo} alt="" /> : <span className="fx-provider__logo" aria-hidden="true">{initials}</span>}
            <div>
              <Rating rating={p.rating} count={p.reviews_count} />
              <p className="pl-provider__place"><PinIcon /> {[p.address, p.city].filter(Boolean).join(', ')}</p>
            </div>
            <FavoriteToggle type="vendor" id={p.id} name={name} />
          </div>
          {pick(p, 'description') && <p className="fx-text">{pick(p, 'description')}</p>}

          {p.areas?.length > 0 && (
            <div>
              <h3 className="pl-provider__title">{t('planner.servesAreas')}</h3>
              <div className="pl-chips">{p.areas.map((a) => <Badge key={a.area} tone="outline">{lang === 'ar' ? a.area_ar || a.area : a.area}</Badge>)}</div>
            </div>
          )}

          {p.portfolio?.length > 0 && (
            <div>
              <h3 className="pl-provider__title">{t('planner.portfolio')}</h3>
              <div className="pl-provider__portfolio">
                {p.portfolio.map((src) => <CardImage key={src} src={src} alt="" ratio={1} sizes="140px" />)}
              </div>
            </div>
          )}

          <div>
            <h3 className="pl-provider__title">{t('planner.reviews')}</h3>
            {p.reviews.length === 0 && <p className="fx-muted">{t('planner.noReviews')}</p>}
            <ul className="pl-provider__reviews">
              {p.reviews.map((r) => (
                <li key={r.id}>
                  <Rating rating={r.rating} />
                  {r.comment && <p>“{r.comment}”</p>}
                  <span className="fx-muted">{r.customer}{r.service ? ` · ${pick(r.service, 'name')}` : ''}</span>
                </li>
              ))}
            </ul>
          </div>

          {p.services?.length > 0 && (
            <div>
              <h3 className="pl-provider__title">{t('planner.otherServices')}</h3>
              <ul className="pl-provider__services">
                {p.services.map((s) => (
                  <li key={s.id}>
                    <span>{pick(s, 'name')}</span>
                    <span className="fx-muted">{formatMoney(s.price, lang)}{t(`common.per.${s.pricing_method}`) ? ` · ${t(`common.per.${s.pricing_method}`)}` : ''}</span>
                    <FavoriteToggle type="service" id={s.id} name={pick(s, 'name')} />
                  </li>
                ))}
              </ul>
            </div>
          )}
        </div>
      )}
    </Modal>
  )
}
