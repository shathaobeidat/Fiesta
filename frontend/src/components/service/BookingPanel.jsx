import { useEffect, useMemo, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { api, readError } from '../../lib/api.js'
import { formatMoney } from '../../lib/format.js'
import { CheckIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { Badge } from '../ds/Display.jsx'
import { Modal } from '../ds/Modal.jsx'

/*
 * Customise, choose a quantity and add to the cart (spec D + H).
 * - The total is always the backend's quote (POST /services/{id}/quote); the page never computes prices.
 * - Fixed-price services have no quantity: their price is for the whole service.
 * - No date or time here: they are chosen once at Checkout (approved).
 */
const QUANTITY_FIELD = { per_person: 'guest_count', per_item: 'quantity', duration: 'quantity' }

export default function BookingPanel({ service }) {
  const { t, pick, lang } = useI18n()
  const { user, setCartCount } = useSession()
  const navigate = useNavigate()
  const location = useLocation()

  const rules = service.booking_rules ?? {}
  const min = rules.min_quantity ?? 1
  const max = rules.max_quantity ?? 1000
  const field = QUANTITY_FIELD[service.pricing_method] // undefined → fixed price, no quantity
  const quantityLabel = service.pricing_method === 'per_person' ? t('detail.guests') : service.pricing_method === 'duration' ? t('detail.hours') : t('detail.quantity')

  // Required choices start on their first option, so the price is complete from the start.
  const [choices, setChoices] = useState(() => Object.fromEntries(
    (service.choice_groups ?? []).filter((g) => g.required && g.options.length).map((g) => [g.key, g.options[0].key]),
  ))
  const [addons, setAddons] = useState([])
  const [notes, setNotes] = useState('')
  const [quantity, setQuantity] = useState(min)
  const [quote, setQuote] = useState({ loading: true, data: null, error: null })
  const [adding, setAdding] = useState(false)
  const [added, setAdded] = useState(null) // { merged }

  const payload = useMemo(() => ({
    ...(field ? { [field]: Number(quantity) || min } : {}), // empty while typing → the minimum
    options: addons,
    choices,
  }), [field, quantity, min, addons, choices])

  // Live total from the backend, after a short pause while the customer is still changing things.
  useEffect(() => {
    let cancelled = false
    setQuote((q) => ({ ...q, loading: true }))
    const id = setTimeout(() => {
      api.post(`/services/${service.id}/quote`, payload)
        .then(({ data }) => !cancelled && setQuote({ loading: false, data: data.data, error: null }))
        .catch((e) => !cancelled && setQuote({ loading: false, data: null, error: readError(e, t('common.error')).message }))
    }, 250)
    return () => { cancelled = true; clearTimeout(id) }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [service.id, payload])

  const setQty = (value) => setQuantity(Math.max(min, Math.min(max, Number.isFinite(value) ? Math.round(value) : min)))
  const toggleAddon = (key) => setAddons((list) => (list.includes(key) ? list.filter((k) => k !== key) : [...list, key]))

  const addToCart = async () => {
    if (!user) {
      navigate('/login', { state: { from: location.pathname } })
      return
    }
    const missing = (service.choice_groups ?? []).find((g) => g.required && !choices[g.key])
    if (missing) {
      setQuote((q) => ({ ...q, error: t('detail.chooseFirst', { name: pick(missing, 'name') }) }))
      return
    }
    setAdding(true)
    try {
      const { data } = await api.post('/cart', { service_id: service.id, ...payload, notes: notes.trim() || null })
      setCartCount(data.meta.cart_count)
      setAdded({ merged: data.meta.merged })
    } catch (e) {
      setQuote((q) => ({ ...q, error: readError(e, t('common.error')).message }))
    } finally {
      setAdding(false)
    }
  }

  const q = quote.data
  const unit = lang === 'ar' || !service.pricing_unit ? t(`common.per.${service.pricing_method}`) : service.pricing_unit

  return (
    <div className="sd-panel">
      {(service.choice_groups ?? []).length > 0 && (
        <div className="sd-block">
          <h2 className="sd-panel__title">{t('detail.customize')}</h2>
          {service.choice_groups.map((group) => (
            <fieldset key={group.key} className="sd-choice">
              <legend>
                {pick(group, 'name')}
                <span className="sd-choice__req">{group.required ? t('detail.required') : t('detail.optional')}</span>
              </legend>
              <div className="sd-choice__options">
                {!group.required && (
                  <label className={`sd-option${!choices[group.key] ? ' is-on' : ''}`}>
                    <input type="radio" name={`choice-${group.key}`} checked={!choices[group.key]} onChange={() => setChoices((c) => { const n = { ...c }; delete n[group.key]; return n })} />
                    <span>{t('detail.none')}</span>
                  </label>
                )}
                {group.options.map((o) => (
                  <label key={o.key} className={`sd-option${choices[group.key] === o.key ? ' is-on' : ''}`}>
                    <input type="radio" name={`choice-${group.key}`} checked={choices[group.key] === o.key} onChange={() => setChoices((c) => ({ ...c, [group.key]: o.key }))} />
                    <span>{pick(o, 'name')}</span>
                    {Number(o.price) > 0 && <small>{t('detail.extra', { price: formatMoney(o.price, lang) })}</small>}
                  </label>
                ))}
              </div>
            </fieldset>
          ))}
        </div>
      )}

      {service.options?.length > 0 && (
        <fieldset className="sd-choice sd-block">
          <legend>{t('detail.addons')}<span className="sd-choice__req">{t('detail.optional')}</span></legend>
          <div className="sd-addons">
            {service.options.map((o) => {
              const on = addons.includes(o.key)
              return (
                <label key={o.key} className={`sd-addon${on ? ' is-on' : ''}`}>
                  <input type="checkbox" checked={on} onChange={() => toggleAddon(o.key)} />
                  <span className="sd-addon__box" aria-hidden="true">{on && <CheckIcon size={14} />}</span>
                  <span>{pick(o, 'name')}</span>
                  <small>{t('detail.extra', { price: formatMoney(o.price, lang) })}</small>
                </label>
              )
            })}
          </div>
        </fieldset>
      )}

      <div className="fx-field sd-block">
        <label className="fx-field__label" htmlFor="sd-notes">{t('detail.notes')}</label>
        <textarea id="sd-notes" className="fx-input" rows={3} maxLength={1000} placeholder={t('detail.notesHint')} value={notes} onChange={(e) => setNotes(e.target.value)} />
      </div>

      <div className="sd-buy">
        {field ? (
          <div className="sd-qty">
            <span className="fx-field__label" id="sd-qty-label">{quantityLabel}</span>
            <div className="sd-qty__control" role="group" aria-labelledby="sd-qty-label">
              <button type="button" className="fx-icon-btn" aria-label={t('detail.decrease')} disabled={quantity <= min} onClick={() => setQty(quantity - 1)}>−</button>
              <input
                type="number" inputMode="numeric" min={min} max={max} value={quantity}
                aria-labelledby="sd-qty-label" aria-describedby="sd-qty-hint"
                onChange={(e) => setQuantity(e.target.value === '' ? '' : Number(e.target.value))}
                onBlur={(e) => setQty(Number(e.target.value))}
              />
              <button type="button" className="fx-icon-btn" aria-label={t('detail.increase')} disabled={quantity >= max} onClick={() => setQty(quantity + 1)}>+</button>
            </div>
            <span id="sd-qty-hint" className="fx-field__hint">{t('detail.between', { min, max })} · {unit}</span>
          </div>
        ) : (
          <p className="sd-fixed"><Badge tone="sage">{t('detail.priceFixed')}</Badge></p>
        )}

        <dl className="sd-total" aria-live="polite" aria-busy={quote.loading}>
          {q && (
            <>
              <div><dt>{field ? t('detail.basePrice', { q: q.units, price: formatMoney(q.unit_price, lang) }) : pick(service, 'name')}</dt><dd>{formatMoney(q.base_amount, lang)}</dd></div>
              {Number(q.choices_amount) > 0 && <div><dt>{t('detail.choicesExtra')}</dt><dd>{formatMoney(q.choices_amount, lang)}</dd></div>}
              {Number(q.options_amount) > 0 && <div><dt>{t('detail.addonsExtra')}</dt><dd>{formatMoney(q.options_amount, lang)}</dd></div>}
              <div className="sd-total__sum"><dt>{t('detail.total')}</dt><dd>{formatMoney(q.subtotal, lang)}</dd></div>
            </>
          )}
        </dl>
        {quote.error && <p className="fx-field__error" role="alert">{quote.error}</p>}
        <p className="sd-note">{t('detail.dateLater')} {t('detail.deliveryNote')}</p>

        <Button size="lg" block loading={adding} disabled={adding || quote.loading || !q} onClick={addToCart}>
          {user ? t('detail.addToCart') : t('detail.loginToAdd')}
        </Button>
      </div>

      <Modal open={added !== null} onClose={() => setAdded(null)} title={added?.merged ? (field ? t('detail.updatedTitle') : t('detail.alreadyTitle')) : t('detail.addedTitle')} closeLabel={t('nav.close')}>
        <div className="sd-added">
          <p className="fx-text">{added?.merged ? (field ? t('detail.updatedText') : t('detail.alreadyText')) : pick(service, 'name')}</p>
          <div className="sd-added__actions">
            <Button variant="ghost" onClick={() => { setAdded(null); navigate('/services') }}>{t('detail.continueShopping')}</Button>
            <Button onClick={() => navigate('/bag')}>{t('detail.goToCart')}</Button>
          </div>
        </div>
      </Modal>
    </div>
  )
}
