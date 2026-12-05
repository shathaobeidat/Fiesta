import { useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { api, readError } from '../../lib/api.js'
import { formatMoney } from '../../lib/format.js'
import { CheckIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { Badge } from '../ds/Display.jsx'
import { Field } from '../ds/Field.jsx'
import { useToast } from '../ds/Toast.jsx'
import { CatalogCard, GiftBox, ProviderDrawer, ServicePicker } from './PlannerParts.jsx'

/*
 * Step 3 — the three packages as gift boxes (spec 9.6–9.18).
 *
 * Each package keeps its OWN state (items, prices, "customised", "in bag"): changing one box
 * never changes another. Every change is re-priced by the backend (/planner/quote): the page
 * only sends service ids and quantities, never prices. "Add to bag" saves the customised
 * package as one bag line; the customer stays here and can keep browsing.
 */
export default function PlannerResults({ results, prompt, address, setAddress, onEditRequirements, onStartOver }) {
  const { t, pick, lang } = useI18n()
  const { setCartCount } = useSession()
  const toast = useToast()
  const navigate = useNavigate()
  const panelRef = useRef(null)

  const [packs, setPacks] = useState(() => results.packages.map((p) => ({
    level: p.level, data: p, items: p.items, explanation: p.explanation,
    customized: false, updating: false, adding: false, inBag: false,
  })))
  const [openLevel, setOpenLevel] = useState(null)
  const [opened, setOpened] = useState(() => new Set())
  const [picker, setPicker] = useState(null)
  const [providerId, setProviderId] = useState(null)
  const [comparing, setComparing] = useState(false)

  const filters = results.filters
  const current = packs.find((p) => p.level === openLevel)
  const allOver = packs.every((p) => p.data.budget.status === 'over')
  const patch = (level, changes) => setPacks((list) => list.map((p) => (p.level === level ? { ...p, ...changes } : p)))

  const openBox = (level) => {
    setOpenLevel(level)
    setOpened((s) => new Set(s).add(level))
    requestAnimationFrame(() => panelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }))
  }

  /* Re-price one package after a change; on failure the package stays as it was. */
  const reprice = async (level, items) => {
    const before = packs.find((p) => p.level === level)
    patch(level, { updating: true })
    try {
      const { data } = await api.post('/planner/quote', { filters, level, items, lang })
      patch(level, { data: data.data, items: data.data.items, customized: true, inBag: false, updating: false })
    } catch (e) {
      patch(level, { data: before.data, items: before.items, updating: false })
      toast.error(readError(e, t('planner.error')).message)
    }
  }

  const removeLine = (pack, index) => {
    if (pack.items.length === 1) {
      toast.error(t('planner.lastService'))
      return
    }
    reprice(pack.level, pack.items.filter((_, i) => i !== index))
  }

  const onPick = (option) => {
    const pack = packs.find((p) => p.level === picker.level)
    const items = picker.type === 'replace'
      ? pack.items.map((item, i) => (i === picker.index ? { service_id: option.service.id, quantity: option.quantity } : item))
      : [...pack.items, { service_id: option.service.id, quantity: option.quantity }]
    setPicker(null)
    reprice(pack.level, items)
  }

  const addToBag = async (pack) => {
    if (!address?.trim()) {
      toast.error(t('planner.addressNeeded'))
      document.getElementById('pl-address')?.focus()
      return
    }
    patch(pack.level, { adding: true })
    try {
      const { data } = await api.post('/planner/cart', {
        filters: { ...filters, event_address: address.trim() },
        level: pack.level,
        items: pack.items,
        explanation: pack.customized ? null : pack.explanation,
        prompt: prompt || null,
        lang,
      })
      setCartCount(data.data.cart_count)
      patch(pack.level, { adding: false, inBag: true })
      toast.show(t('planner.addedToBag'), { action: { label: t('planner.viewBag'), onClick: () => navigate('/bag') } })
    } catch (e) {
      patch(pack.level, { adding: false })
      toast.error(readError(e, t('planner.error')).message)
    }
  }

  const budgetText = (budget) => t(`planner.budget.${budget.status}`, { d: formatMoney(budget.difference, lang) })
  const categoryName = (slug) => {
    for (const p of packs) {
      const line = p.data.services.find((s) => s.category === slug)
      if (line?.service.category) return pick(line.service.category, 'name')
    }
    return slug
  }
  const compareRows = [...new Set(packs.flatMap((p) => p.data.services.map((s) => s.category)))]

  return (
    <section className="pl-results">
      <div className="fx-container">
        <header className="pl-results__head">
          <div>
            <p className="fx-eyebrow">{t('planner.resultsEyebrow')}</p>
            <h1 className="fx-title fx-title--lg">{t('planner.resultsTitle')}</h1>
            <p className="fx-lead">{t('planner.resultsLead')}</p>
          </div>
          <div className="pl-results__actions">
            <Button variant="ghost" size="sm" onClick={onEditRequirements}>{t('planner.editRequirements')}</Button>
            <Button variant="quiet" size="sm" onClick={onStartOver}>{t('planner.startOver')}</Button>
          </div>
        </header>

        {allOver && <p className="pl-notice" role="status">{t('planner.allOver')}</p>}
        {results.unavailable_categories?.length > 0 && (
          <p className="pl-notice pl-notice--soft" role="status">
            {t('planner.unavailable', { list: results.unavailable_categories.map(categoryName).join(lang === 'ar' ? '، ' : ', ') })}
          </p>
        )}

        <div className="pl-gifts">
          {packs.map((pack) => (
            <GiftBox key={pack.level} pack={pack} isOpen={openLevel === pack.level} wasOpened={opened.has(pack.level)} onOpen={() => openBox(pack.level)} />
          ))}
        </div>

        {current && (
          <div id="pl-package-panel" ref={panelRef} className={`pl-panel pl-panel--${current.level}`} aria-busy={current.updating}>
            <div className="pl-panel__summary">
              <div>
                <p className="fx-eyebrow">{t('planner.inThisBox')} · {t(`planner.levels.${current.level}`)}</p>
                <dl className="pl-totals">
                  <div><dt>{t('planner.servicesTotal')}</dt><dd>{formatMoney(current.data.totals.services, lang)}</dd></div>
                  <div><dt>{t('planner.deliveryFees')}</dt><dd>{formatMoney(current.data.totals.delivery_fees, lang)}</dd></div>
                  <div className="pl-totals__total"><dt>{t('planner.total')}</dt><dd>{formatMoney(current.data.totals.total, lang)}</dd></div>
                </dl>
                <Badge tone={current.data.budget.status === 'over' ? 'blush' : current.data.budget.status === 'within' ? 'sage' : 'butter'}>
                  {budgetText(current.data.budget)}
                </Badge>
              </div>
              <div className="pl-why">
                <h2>{t('planner.whyPrice')}</h2>
                <p>{current.customized ? t('planner.customizedNote') : current.explanation}</p>
              </div>
            </div>

            {current.updating && <p className="pl-updating" role="status">{t('planner.updating')}</p>}

            <div className="pl-catalog">
              {current.data.services.map((line, index) => (
                <CatalogCard
                  key={`${line.service.id}-${index}`}
                  line={line}
                  busy={current.updating}
                  onProvider={setProviderId}
                  onReplace={() => setPicker({ type: 'replace', level: current.level, index, line })}
                  onRemove={() => removeLine(current, index)}
                />
              ))}
              <button type="button" className="pl-add-tile" onClick={() => setPicker({ type: 'add', level: current.level })} disabled={current.updating}>
                <span aria-hidden="true">+</span>{t('planner.addService')}
              </button>
            </div>

            <div className="pl-bag">
              <Field
                id="pl-address" className="pl-bag__address" label={t('planner.fields.event_address')} value={address ?? ''} maxLength={500}
                onChange={(e) => setAddress(e.target.value)} hint={address?.trim() ? undefined : t('planner.addressNeeded')}
              />
              {current.inBag ? (
                <Button size="lg" variant="secondary" onClick={() => navigate('/bag')}><CheckIcon /> {t('planner.inBag')} · {t('planner.viewBag')}</Button>
              ) : (
                <Button size="lg" loading={current.adding} disabled={current.updating || current.adding} onClick={() => addToBag(current)}>
                  {t('planner.addToBag', { level: t(`planner.levels.${current.level}`) })}
                </Button>
              )}
            </div>
          </div>
        )}

        {opened.size > 0 && (
          <div className="pl-compare">
            <Button variant="ghost" onClick={() => setComparing((c) => !c)} aria-expanded={comparing} aria-controls="pl-compare-table">
              {comparing ? t('planner.hideCompare') : t('planner.compare')}
            </Button>
            {comparing && (
              <div className="pl-compare__wrap" id="pl-compare-table">
                <table className="pl-compare__table">
                  <caption className="fx-visually-hidden">{t('planner.compareTitle')}</caption>
                  <thead>
                    <tr>
                      <th scope="col"><span className="fx-visually-hidden">{t('planner.fields.categories')}</span></th>
                      {packs.map((p) => (
                        <th key={p.level} scope="col" className={`pl-compare__col--${p.level}`}>
                          {t(`planner.levels.${p.level}`)}
                          {p.customized && <Badge tone="butter">{t('planner.customized')}</Badge>}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {compareRows.map((slug) => (
                      <tr key={slug}>
                        <th scope="row">{categoryName(slug)}</th>
                        {packs.map((p) => {
                          const lines = p.data.services.filter((s) => s.category === slug)
                          return (
                            <td key={p.level}>
                              {lines.length === 0 ? t('planner.notIncluded') : lines.map((l) => (
                                <span key={l.service.id} className="pl-compare__cell">
                                  {pick(l.service, 'name')}<small>{formatMoney(l.price, lang)}</small>
                                </span>
                              ))}
                            </td>
                          )
                        })}
                      </tr>
                    ))}
                  </tbody>
                  <tfoot>
                    <tr>
                      <th scope="row">{t('planner.total')}</th>
                      {packs.map((p) => (
                        <td key={p.level}>
                          <strong>{formatMoney(p.data.totals.total, lang)}</strong>
                          <small>{budgetText(p.data.budget)}</small>
                        </td>
                      ))}
                    </tr>
                  </tfoot>
                </table>
              </div>
            )}
          </div>
        )}
      </div>

      <ServicePicker
        mode={picker}
        filters={filters}
        lang={lang}
        currentIds={picker ? packs.find((p) => p.level === picker.level).items.map((i) => i.service_id) : []}
        onPick={onPick}
        onClose={() => setPicker(null)}
      />
      <ProviderDrawer providerId={providerId} onClose={() => setProviderId(null)} />
    </section>
  )
}
