import { useCallback, useEffect, useMemo, useState } from 'react'
import { Link, Navigate } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api, readError } from '../lib/api.js'
import { useApi } from '../lib/useApi.js'
import { formatDate, formatMoney, formatTime } from '../lib/format.js'
import { ArrowIcon, CalendarIcon } from '../components/Icons.jsx'
import { Button } from '../components/ds/Button.jsx'
import { Field } from '../components/ds/Field.jsx'
import { Skeleton, StateBlock } from '../components/ds/Display.jsx'
import { CardImage } from '../components/ds/Cards.jsx'
import LocationField from '../components/checkout/LocationField.jsx'
import EventDateField from '../components/checkout/EventDateField.jsx'
import './Checkout.css'

/*
 * Checkout (S4, approved 2026-12-04).
 * - ONE event (date, start time, optional end time, area) for every service line in the bag.
 * - The event location (2026-12-05, replaces the typed address): required for every line, packages included.
 *   Each service is booked to start at the event time, which must be within Fiesta's working hours.
 *   The date is picked on a calendar that greys out days any service in the bag can't take
 *   (blocked dates, monthly blocks, notice, full days); the backend checks again.
 * - Packages added in one click (no date yet) take the same event as the services (2026-12-11).
 *   Older package lines that carry their own date keep it.
 * - Prices, times and availability all come from the backend (POST /checkout/preview); the page computes nothing.
 * - Full payment in one go on Stripe's hosted page (no deposit). Bookings are confirmed only after Stripe confirms.
 */
const STORAGE_KEY = 'fiesta.checkout.event'
const LOCATION_KEY = 'fiesta.checkout.location'
const EMPTY_EVENT = { event_date: '', event_time: '', event_end_time: '', delivery_area: '' }

function todayInAmman() {
  // en-CA formats as YYYY-MM-DD.
  return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Amman' }).format(new Date())
}

/* What the API receives (older saved drafts may still carry an address). The end time is optional. */
const eventPayload = ({ event_date, event_time, event_end_time, delivery_area }) => ({ event_date, event_time, event_end_time: event_end_time || null, delivery_area })

function loadSavedLocation() {
  try { return JSON.parse(sessionStorage.getItem(LOCATION_KEY) ?? 'null') } catch { return null }
}

function loadSavedEvent() {
  try {
    const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null')
    if (saved && saved.event_date >= todayInAmman()) return { ...EMPTY_EVENT, ...saved }
  } catch { /* storage unavailable */ }
  return EMPTY_EVENT
}

export default function Checkout() {
  const { t, pick, lang } = useI18n()
  const { setCartCount } = useSession()
  const areas = useApi('/planner/options')
  const [cart, setCart] = useState({ loading: true, error: null, data: null })
  const [event, setEvent] = useState(loadSavedEvent)
  const [location, setLocationState] = useState(loadSavedLocation)
  const [touched, setTouched] = useState({})
  const [preview, setPreview] = useState({ loading: false, data: null, error: null })
  const [paying, setPaying] = useState({ busy: false, error: null })
  const today = todayInAmman()

  const loadCart = useCallback(async () => {
    try {
      const { data } = await api.get('/cart')
      setCart({ loading: false, error: null, data })
      setCartCount(data.meta.count)
    } catch (error) {
      setCart({ loading: false, error, data: null })
    }
  }, [setCartCount])

  useEffect(() => { loadCart() }, [loadCart])

  const lines = useMemo(() => cart.data?.data ?? [], [cart.data])
  // Lines that take the Checkout event: services, and packages added without a date.
  const hasServices = lines.some((l) => l.type === 'service' || (l.type === 'package' && !l.event_date))
  const ids = useMemo(() => lines.map((l) => l.id), [lines])
  // The calendar greys out days any of these can't take (the services of undated packages included).
  const serviceIds = useMemo(() => [...new Set(lines.flatMap((l) => {
    if (l.type === 'service') return l.service ? [l.service.id] : []
    return l.event_date ? [] : (l.services ?? []).map((s) => s.service.id)
  }))], [lines])
  const hours = areas.data?.data?.working_hours ?? { open: '10:00', close: '23:00' }

  const errors = {
    event_date: !event.event_date ? t('checkout.required') : event.event_date < today ? t('common.error') : null,
    event_time: !event.event_time ? t('checkout.required')
      : event.event_time < hours.open || event.event_time >= hours.close ? t('checkout.timeHint', { open: formatTime(hours.open, lang), close: formatTime(hours.close, lang) }) : null,
    event_end_time: event.event_end_time && event.event_time && event.event_end_time <= event.event_time ? t('checkout.endAfterStart') : null,
    delivery_area: !event.delivery_area ? t('checkout.required') : null,
  }
  // The preview needs the date, times and area; paying also needs the location.
  const eventReady = !hasServices || Object.values(errors).every((e) => !e)
  const locationError = !location ? t('checkout.locationRequired') : null

  const setLocation = (value) => {
    setLocationState(value)
    try { sessionStorage.setItem(LOCATION_KEY, JSON.stringify(value)) } catch { /* storage unavailable */ }
  }

  const set = (key, value) => {
    setEvent((e) => {
      const next = { ...e, [key]: value }
      try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next)) } catch { /* storage unavailable */ }
      return next
    })
  }

  // Ask the backend for each line's time, delivery fee and availability once the event is complete.
  useEffect(() => {
    if (!hasServices || !eventReady || ids.length === 0) {
      setPreview({ loading: false, data: null, error: null })
      return undefined
    }
    let cancelled = false
    setPreview((p) => ({ ...p, loading: true, error: null }))
    const id = setTimeout(() => {
      api.post('/checkout/preview', { event: eventPayload(event), cart_item_ids: ids })
        .then(({ data }) => !cancelled && setPreview({ loading: false, data: data.data, error: null }))
        .catch((e) => !cancelled && setPreview({ loading: false, data: null, error: readError(e, t('common.error')).message }))
    }, 400)
    return () => { cancelled = true; clearTimeout(id) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [hasServices, eventReady, ids, event.event_date, event.event_time, event.event_end_time, event.delivery_area])

  const remove = async (id) => {
    await api.delete(`/cart/${id}`)
    loadCart()
  }

  const pay = async () => {
    setTouched({ event_date: true, event_time: true, event_end_time: true, delivery_area: true, location: true })
    if (!eventReady || !location) return
    setPaying({ busy: true, error: null })
    try {
      const body = { cart_item_ids: ids, location: { lat: location.lat, lng: location.lng }, ...(hasServices && { event: eventPayload(event) }) }
      const { data } = await api.post('/checkout', body)
      window.location.assign(data.data.payment_url) // Stripe's hosted, secure page
    } catch (error) {
      setPaying({ busy: false, error: readError(error, t('common.error')).message })
      loadCart()
    }
  }

  if (cart.loading) {
    return (
      <div className="fx-page"><div className="fx-container co-layout co-layout--loading">
        <div className="co-main"><Skeleton height={36} width="40%" /><Skeleton height={260} radius={14} /><Skeleton height={320} radius={14} /></div>
        <Skeleton height={320} radius={18} />
      </div></div>
    )
  }
  if (cart.error) return <div className="fx-page"><div className="fx-container"><StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={loadCart}>{t('common.retry')}</Button>} /></div></div>
  if (lines.length === 0) return <Navigate to="/bag" replace />

  // Per-line result: from the preview for lines that take the event, from the bag for packages with their own date.
  const result = Object.fromEntries((preview.data?.lines ?? []).map((l) => [l.id, l]))
  const lineState = (l) => {
    if ((l.type === 'package' && l.event_date) || !hasServices) return { available: l.available, problem: l.problem, total: l.total }
    const r = result[l.id]
    return r ? { available: r.available, problem: r.problem, total: r.total, delivery: r.delivery_fee, start: r.start_time, end: r.end_time } : null
  }
  const states = lines.map(lineState)
  const known = states.every(Boolean)
  const deliveryFees = states.reduce((sum, s) => sum + Number(s?.delivery ?? 0), 0)
  const total = hasServices ? preview.data?.total : cart.data.meta.total
  const payable = known && states.every((s) => s.available) && (!hasServices || preview.data?.payable)
  const showErr = (k) => (touched[k] ? errors[k] : null)

  return (
    <div className="fx-page co-page">
      <div className="fx-container">
        <header className="fx-page-intro">
          <div className="fx-page-intro__text">
            <h1 className="fx-title">{t('checkout.title')}</h1>
            <p>{t('checkout.lead')}</p>
          </div>
          <Link to="/bag" className="co-back"><span className="co-flip"><ArrowIcon size={16} /></span> {t('checkout.back')}</Link>
        </header>

        <div className="co-layout">
          <div className="co-main">
            <section className="co-section" aria-labelledby="co-event">
                <div className="co-section__head">
                  <span className="co-step" aria-hidden="true">1</span>
                  <div>
                    <h2 id="co-event" className="co-section__title">{t('checkout.eventTitle')}</h2>
                    <p className="co-section__lead">{hasServices ? t('checkout.eventLead') : t('checkout.locationLead')}</p>
                  </div>
                </div>
                {hasServices && (
                <div className="co-event">
                  <EventDateField label={t('checkout.date')} min={today} value={event.event_date} serviceIds={serviceIds}
                    onChange={(v) => set('event_date', v)} onBlur={() => setTouched((x) => ({ ...x, event_date: true }))} error={showErr('event_date')} />
                  <Field label={t('checkout.time')} type="time" step={900} value={event.event_time} required min={hours.open} max={hours.close}
                    hint={t('checkout.timeHint', { open: formatTime(hours.open, lang), close: formatTime(hours.close, lang) })}
                    onChange={(e) => set('event_time', e.target.value)} onBlur={() => setTouched((x) => ({ ...x, event_time: true }))} error={showErr('event_time')} />
                  <Field label={t('checkout.endTime')} type="time" step={900} value={event.event_end_time ?? ''}
                    onChange={(e) => set('event_end_time', e.target.value)} onBlur={() => setTouched((x) => ({ ...x, event_end_time: true }))}
                    hint={t('checkout.endHint')} error={showErr('event_end_time')} />
                  <Field as="select" label={t('checkout.area')} value={event.delivery_area} required
                    onChange={(e) => set('delivery_area', e.target.value)} onBlur={() => setTouched((x) => ({ ...x, delivery_area: true }))} error={showErr('delivery_area')}>
                    <option value="">{t('checkout.areaPick')}</option>
                    {areas.data?.data?.areas?.map((a) => <option key={a.area} value={a.area}>{lang === 'ar' ? a.area_ar || a.area : a.area}</option>)}
                  </Field>
                </div>
                )}
                <LocationField value={location} onChange={setLocation} onBlur={() => setTouched((x) => ({ ...x, location: true }))} error={touched.location ? locationError : null} />
              </section>

            <section className="co-section" aria-labelledby="co-order">
              <div className="co-section__head">
                <span className="co-step" aria-hidden="true">2</span>
                <div>
                  <h2 id="co-order" className="co-section__title">{t('checkout.orderTitle')}</h2>
                  {hasServices && !eventReady && <p className="co-section__lead">{t('checkout.fillEvent')}</p>}
                  {preview.loading && <p className="co-section__lead" aria-live="polite">{t('checkout.checking')}</p>}
                </div>
              </div>

              <ul className={`co-lines${preview.loading ? ' is-busy' : ''}`}>
                {lines.map((l, i) => {
                  const s = states[i]
                  const isPackage = l.type === 'package'
                  const item = isPackage ? l.package : l.service
                  const extras = isPackage ? [] : [...(l.quote?.choices ?? []).map((c) => pick(c, 'name')), ...(l.quote?.options ?? []).map((o) => pick(o, 'name'))]
                  return (
                    <li key={l.id} className={`co-line${s && !s.available ? ' is-blocked' : ''}`}>
                      <span className="co-line__img">{(isPackage ? item?.image_url : item?.image) && <CardImage src={isPackage ? item.image_url : item.image} alt="" ratio={1} sizes="96px" />}</span>
                      <div className="co-line__info">
                        <span className="co-line__kicker">{isPackage ? (item?.type === 'ai' ? t('bag.aiPackage') : t('bag.package')) : pick(item?.provider)}</span>
                        <h3>{item ? pick(item) : t('bag.unavailable')}</h3>
                        {!isPackage && (
                          <p className="co-line__meta">
                            {l.guest_count ? t('bag.guests', { n: l.guest_count }) : l.quote?.pricing_method === 'duration' ? t('bag.hours', { n: l.quantity }) : l.quantity > 1 ? t('bag.qty', { n: l.quantity }) : null}
                            {extras.length > 0 && <span>{extras.join(' · ')}</span>}
                          </p>
                        )}
                        {isPackage && l.event_date && <p className="co-line__when"><CalendarIcon /> {t('checkout.ownDate', { date: formatDate(l.event_date, lang), time: formatTime(l.event_time, lang) })}</p>}
                        {isPackage && !l.event_date && s?.available && event.event_date && event.event_time && (
                          <p className="co-line__when"><CalendarIcon /> {formatDate(event.event_date, lang)} · {t('checkout.arrivesAt', { from: formatTime(event.event_time, lang) })}</p>
                        )}
                        {!isPackage && s?.start && (
                          <p className="co-line__when"><CalendarIcon /> {formatDate(event.event_date, lang)} · {s.end ? t('checkout.arrives', { from: formatTime(s.start, lang), to: formatTime(s.end, lang) }) : t('checkout.arrivesAt', { from: formatTime(s.start, lang) })}</p>
                        )}
                        {s && !s.available && <p className="fx-field__error" role="alert">{s.problem}</p>}
                        {s && !s.available && <button type="button" className="co-link" onClick={() => remove(l.id)}>{t('checkout.remove')}</button>}
                      </div>
                      <div className="co-line__price">
                        {s?.total ? <strong>{formatMoney(s.total, lang)}</strong> : l.total ? <strong className="fx-muted">{formatMoney(l.total, lang)}</strong> : <span className="fx-muted">—</span>}
                        {Number(s?.delivery) > 0 && <small>{t('checkout.delivery', { price: formatMoney(s.delivery, lang) })}</small>}
                      </div>
                    </li>
                  )
                })}
              </ul>
              {preview.error && <p className="fx-field__error" role="alert">{preview.error}</p>}
            </section>
          </div>

          <aside className="co-summary" aria-labelledby="co-summary-title">
            <h2 id="co-summary-title" className="co-summary__title">{t('checkout.summary')}</h2>
            <dl className="co-totals">
              <div><dt>{t('checkout.items')}</dt><dd>{lines.length}</dd></div>
              {hasServices && <div><dt>{t('checkout.deliveryFees')}</dt><dd>{known && payable ? formatMoney(deliveryFees.toFixed(3), lang) : '—'}</dd></div>}
              <div className="co-totals__sum"><dt>{t('checkout.total')}</dt><dd>{total && known && payable ? formatMoney(total, lang) : '—'}</dd></div>
            </dl>
            {/* Stripe charges USD at a fixed rate (approved): say so before the customer pays. */}
            {known && payable && preview.data?.charge && (
              <p className="co-charge">{t('checkout.charged', { currency: preview.data.charge.currency, amount: preview.data.charge.amount, rate: preview.data.charge.rate })}</p>
            )}
            {known && !payable && <p className="co-warn">{t('checkout.blocked')}</p>}
            {paying.error && <p className="fx-field__error" role="alert">{paying.error}</p>}
            <Button size="lg" block loading={paying.busy} disabled={paying.busy || preview.loading || (eventReady && !payable)} onClick={pay}>
              {paying.busy ? t('checkout.paying') : t('checkout.pay')}
            </Button>
            <p className="co-fine">{t('checkout.stripe')}</p>
            <p className="co-fine">{t('checkout.confirmNote')}</p>
          </aside>
        </div>
      </div>
    </div>
  )
}
