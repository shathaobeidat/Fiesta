import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api } from '../lib/api.js'
import { formatDate, formatTime } from '../lib/format.js'
import { EmptyState, ErrorBlock, Img, Loading, Money, PageHero } from '../components/ui.jsx'
import { BagIcon, CalendarIcon, ChevronIcon, PinIcon, TrashIcon } from '../components/Icons.jsx'
import './Bag.css'

/*
 * A package in the bag (spec 9.17–9.18): ONE line with its name, image and total.
 * Its services can be shown, but not changed here; removing deletes the whole package.
 */
function PackageLine({ line, onRemove }) {
  const { t, pick, lang } = useI18n()
  const [open, setOpen] = useState(false)
  const pkg = line.package
  const listId = `bag-package-${line.id}`

  return (
    <li className={`bag-line bag-line--package${line.available ? '' : ' is-unavailable'}`}>
      <span className="bag-line__img">{pkg?.image_url && <Img src={pkg.image_url} ratio={1} sizes="120px" />}</span>
      <div className="bag-line__info">
        <span className="faint small">{pkg?.type === 'ai' ? t('bag.aiPackage') : t('bag.package')} · {t('bag.services', { n: line.services.length })}</span>
        <h3>{pkg ? pick(pkg) : t('bag.unavailable')}</h3>
        <p className="bag-line__meta">
          {line.event_date ? (
            <>
              <span><CalendarIcon /> {formatDate(line.event_date, lang)} · {t('bag.eventAt', { time: formatTime(line.event_time, lang) })}</span>
              {line.delivery_area && <span><PinIcon /> {line.delivery_area}</span>}
            </>
          ) : <span><CalendarIcon /> {t('bag.timeLater')}</span>}
        </p>
        {!line.available && <p className="field-error">{line.problem}</p>}
        {line.services.length > 0 && (
          <button type="button" className="btn btn--link small bag-package__toggle" aria-expanded={open} aria-controls={listId} onClick={() => setOpen((o) => !o)}>
            {open ? t('bag.hideServices') : t('bag.showServices')} <ChevronIcon size={14} dir={open ? 'up' : 'down'} />
          </button>
        )}
        {open && (
          <div id={listId} className="bag-package">
            <ul className="bag-package__services">
              {line.services.map((s) => (
                <li key={s.service.id}>
                  <span>
                    <strong>{pick(s.service)}</strong>
                    <span className="faint small">{pick(s.service.provider)}{s.start_time && ` · ${formatTime(s.start_time, lang)}`}{s.end_time && ` – ${formatTime(s.end_time, lang)}`}{s.quantity > 1 ? ` · × ${s.quantity}` : ''}</span>
                  </span>
                  {/* Price inside the package (after any package discount); delivery is listed separately. */}
                  <Money amount={(Number(s.original_amount) - Number(s.discount)).toFixed(3)} />
                </li>
              ))}
              {Number(line.totals?.delivery_fees) > 0 && (
                <li className="bag-package__delivery"><span>{t('bag.delivery')}</span><Money amount={line.totals.delivery_fees} /></li>
              )}
            </ul>
            <p className="faint small">{t('bag.packageNote')}</p>
          </div>
        )}
      </div>
      <div className="bag-line__side">
        {line.total ? <strong><Money amount={line.total} /></strong> : <span className="badge badge--unavailable">{t('bag.unavailable')}</span>}
        <button type="button" className="bag-line__remove" onClick={() => onRemove(line.id)}><TrashIcon /> {t('common.remove')}</button>
      </div>
    </li>
  )
}

export default function Bag() {
  const [searchParams] = useSearchParams()
  const paymentCancelled = searchParams.get('payment') === 'cancelled'
  const { t, pick, lang } = useI18n()
  const { setCartCount } = useSession()
  const [state, setState] = useState({ loading: true, error: null, data: null })
  const navigate = useNavigate()

  const load = useCallback(async () => {
    try {
      const { data } = await api.get('/cart')
      setState({ loading: false, error: null, data })
      setCartCount(data.meta.count)
    } catch (error) {
      setState({ loading: false, error, data: null })
    }
  }, [setCartCount])

  useEffect(() => { load() }, [load])

  const remove = async (id) => {
    await api.delete(`/cart/${id}`)
    load()
  }

  // The event date, time and address are chosen on the Checkout page, which then opens Stripe.
  const toCheckout = () => navigate('/checkout')

  if (state.loading) return <Loading />
  if (state.error) return <div className="container section"><ErrorBlock onRetry={load} /></div>

  const lines = state.data.data
  const meta = state.data.meta

  return (
    <>
      <PageHero title={t('bag.title')} />
      <section className="container bag">
        {/* Back from Stripe without paying: nothing was booked and every line is still here. */}
        {paymentCancelled && <div className="banner banner--info" role="status"><p>{t('bag.paymentCancelled')}</p></div>}
        {lines.length === 0 ? (
          <EmptyState title={t('bag.empty')} text={t('bag.emptyText')} action={<Link to="/services" className="fx-btn fx-btn--primary">{t('home.heroCta')}</Link>} />
        ) : (
          <div className="bag__layout">
            <ul className="bag__lines">
              {lines.map((l) => l.type === 'package' ? <PackageLine key={l.id} line={l} onRemove={remove} /> : (
                <li key={l.id} className={`bag-line${l.available ? '' : ' is-unavailable'}`}>
                  <Link to={`/services/${l.service?.id}`} className="bag-line__img"><Img src={l.service?.image} ratio={1} sizes="120px" /></Link>
                  <div className="bag-line__info">
                    <span className="faint small">{pick(l.service?.provider)}</span>
                    <h3><Link to={`/services/${l.service?.id}`}>{pick(l.service)}</Link></h3>
                    <p className="bag-line__meta">
                      {l.event_date ? (
                        <>
                          <span><CalendarIcon /> {formatDate(l.event_date, lang)} · {formatTime(l.start_time, lang)}{l.end_time && ` – ${formatTime(l.end_time, lang)}`}</span>
                          {l.delivery_area && <span><PinIcon /> {l.delivery_area}</span>}
                        </>
                      ) : (
                        <span><CalendarIcon /> {t('bag.timeLater')}</span>
                      )}
                      {l.guest_count ? <span>{t('bag.guests', { n: l.guest_count })}</span> : l.quote?.pricing_method === 'duration' ? <span>{t('bag.hours', { n: l.quantity })}</span> : l.quantity > 1 ? <span>{t('bag.qty', { n: l.quantity })}</span> : null}
                    </p>
                    {l.quote?.choices?.length > 0 && <p className="faint small">{l.quote.choices.map((c) => pick(c)).join(' · ')}</p>}
                    {l.quote?.options?.length > 0 && <p className="faint small">+ {l.quote.options.map((o) => pick(o)).join(', ')}</p>}
                    {!l.available && <p className="field-error">{l.problem}</p>}
                  </div>
                  <div className="bag-line__side">
                    {l.quote ? <strong><Money amount={l.quote.total} /></strong> : <span className="badge badge--unavailable">{t('bag.unavailable')}</span>}
                    <button type="button" className="bag-line__remove" onClick={() => remove(l.id)} aria-label={`${t('common.remove')}: ${pick(l.service)}`}><TrashIcon /> {t('common.remove')}</button>
                  </div>
                </li>
              ))}
            </ul>

            {/* Order summary (redesign 2026-12-05): one quiet column, each item with its price, then the total. */}
            <aside className="bag__summary" aria-labelledby="bag-summary-title">
              <div className="bag__summary-head">
                <h2 id="bag-summary-title">{t('bag.summary')}</h2>
                <span className="faint small">{t('bag.items', { n: lines.length })}</span>
              </div>
              <ul className="bag__summary-list">
                {lines.map((l) => {
                  const amount = l.type === 'package' ? l.total : l.quote?.total
                  const name = l.type === 'package' ? (l.package ? pick(l.package) : t('bag.unavailable')) : pick(l.service)
                  return (
                    <li key={l.id} className={amount ? '' : 'is-unavailable'}>
                      <span>{name}</span>
                      {amount ? <Money amount={amount} /> : <span className="faint">{t('bag.unavailable')}</span>}
                    </li>
                  )
                })}
              </ul>
              <div className="bag__total"><span>{t('bag.total')}</span><strong><Money amount={meta.total} /></strong></div>
              <button type="button" className="fx-btn fx-btn--secondary fx-btn--lg fx-btn--block" disabled={meta.payable_count === 0} onClick={toCheckout}>
                <BagIcon size={20} /> {t('bag.checkout')}
              </button>
              <p className="faint small bag__summary-note">{t('bag.note')} {t('bag.stripe')}</p>
              <Link to="/services" className="bag__continue">{t('bag.continue')}</Link>
            </aside>
          </div>
        )}
      </section>
    </>
  )
}
