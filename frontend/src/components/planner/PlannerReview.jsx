import { useEffect } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useApi } from '../../lib/useApi.js'
import { formatDate, formatTime } from '../../lib/format.js'
import { CheckIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { Badge } from '../ds/Display.jsx'
import { Field } from '../ds/Field.jsx'

export const REQUIRED = ['event_type', 'guest_count', 'budget', 'event_date', 'event_time', 'delivery_area']

/** Fields still empty (the backend checks again; this only guides the customer). */
export function missingFields(filters) {
  const missing = REQUIRED.filter((f) => filters[f] === null || filters[f] === undefined || filters[f] === '')
  if (!filters.categories?.length) missing.push('categories')
  return missing
}

const MAX = 2000
const PAUSE_MS = 1500 // read the description again once the customer stops typing

/*
 * Step 2 — redesign 2026-12-05: one full-width workspace.
 *  1. The description is the main input: editing it re-reads it (same /planner/analyze as step 1,
 *     Claude when available, Fiesta's text reader otherwise) and updates the details below.
 *  2. The details (spec 9.4–9.5) stay fully editable. A field the customer changed is never
 *     overwritten: a different value found in the text is offered as "Use …" instead.
 * Validation, required badges, questions and package generation are unchanged.
 */
export default function PlannerReview({
  text, setText, extraction, onExtract, suggestions, onUseSuggestion, onTouch,
  source, questions, filters, setFilters, errors, onGenerate, busy, hasResults = false, changed = true, onBackToResults,
}) {
  const { t, pick, lang } = useI18n()
  const occasions = useApi('/event-types')
  const categories = useApi('/categories')
  const options = useApi('/planner/options')

  // Re-read the description after a short pause in typing.
  useEffect(() => {
    if (text.trim().length < 5) return undefined
    const id = window.setTimeout(() => onExtract(text), PAUSE_MS)
    return () => window.clearTimeout(id)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text])

  const missing = missingFields(filters)
  // Optional end time: when given, it must come after the start (the backend checks too).
  const endTooEarly = !!(filters.event_end_time && filters.event_time && filters.event_end_time <= filters.event_time)
  const questionFor = (field) => questions.find((q) => q.field === field)?.question
  const set = (field, value) => {
    setFilters((f) => ({ ...f, [field]: value }))
    onTouch(field)
  }
  const error = (field) => errors?.[`filters.${field}`]?.[0]

  // How a suggested value reads in the "From your description: …" button.
  const categoryList = categories.data?.data ?? []
  const describe = (field, value) => {
    if (field === 'event_type') return pick(occasions.data?.data?.find((o) => o.slug === value) ?? { name: value }, 'name')
    if (field === 'delivery_area') {
      const area = options.data?.data?.areas?.find((a) => a.area === value)
      return lang === 'ar' ? area?.area_ar || value : value
    }
    if (field === 'event_date') return formatDate(value, lang)
    if (field === 'event_time' || field === 'event_end_time') return formatTime(value, lang)
    if (field === 'categories') return value.map((slug) => pick(categoryList.find((c) => c.slug === slug) ?? { name: slug }, 'name')).join(lang === 'ar' ? '، ' : ', ')
    return String(value)
  }
  const suggestion = (field) => (field in (suggestions ?? {}) ? (
    <button type="button" className="pl-suggest" onClick={() => onUseSuggestion(field)}>
      {t('planner.suggestion', { value: describe(field, suggestions[field]) })} <strong>{t('planner.useSuggestion')}</strong>
    </button>
  ) : null)

  const fieldProps = (field) => {
    const needed = missing.includes(field)
    return {
      label: (
        <>
          {t(`planner.fields.${field}`)}
          {needed && <Badge tone="blush" className="pl-needed">{t('planner.needsAnswer')}</Badge>}
        </>
      ),
      hint: suggestion(field) ?? (needed ? questionFor(field) : undefined),
      error: error(field),
      className: needed ? 'pl-field--needed' : '',
    }
  }

  const toggleCategory = (slug) => {
    setFilters((f) => {
      const has = f.categories.includes(slug)
      return {
        ...f,
        categories: has ? f.categories.filter((c) => c !== slug) : [...f.categories, slug],
        requirements: has ? f.requirements.filter((r) => r.category !== slug) : f.requirements,
      }
    })
    onTouch('categories')
  }

  const detailsFor = (slug) => filters.requirements.find((r) => r.category === slug)?.details ?? ''
  const setDetails = (slug, details) => {
    setFilters((f) => ({
      ...f,
      requirements: [...f.requirements.filter((r) => r.category !== slug), ...(details.trim() ? [{ category: slug, details }] : [])],
    }))
    onTouch('requirements')
  }

  const submit = (e) => {
    e.preventDefault()
    onGenerate()
  }

  const missingLabels = missing.map((f) => t(`planner.fields.${f}`)).join(lang === 'ar' ? '، ' : ', ')
  const status = extraction?.state === 'busy'
    ? <span className="pl-reading is-busy"><span className="pl-reading__dot" aria-hidden="true" />{t('planner.extracting')}</span>
    : extraction?.state === 'error'
      ? <span className="pl-reading is-error">{extraction.message}</span>
      : <span className="pl-reading"><CheckIcon size={14} />{source === 'ai' ? t('planner.extracted') : t('planner.extractedRules')}</span>

  return (
    <section className="pl-review">
      <div className="fx-container">
        <header className="pl-review__head">
          <p className="fx-eyebrow">{t('planner.reviewEyebrow')}</p>
          <h1 className="fx-title fx-title--lg">{t('planner.reviewTitle')}</h1>
          <p className="pl-review__lead">{source === 'ai' ? t('planner.reviewLead') : t('planner.rulesLead')}</p>
        </header>

        <form className="pl-studio" onSubmit={submit} noValidate>
          {/* 1. The description: the main input. */}
          <div className="pl-studio__request">
            <label htmlFor="planner-describe" className="pl-studio__label">{t('planner.describeLabel')}</label>
            <textarea
              id="planner-describe"
              className="fx-input pl-studio__text"
              value={text}
              maxLength={MAX}
              rows={5}
              placeholder={t('planner.describePlaceholder')}
              onChange={(e) => setText(e.target.value)}
              onBlur={() => onExtract(text)}
              aria-describedby="planner-describe-status"
            />
            <div className="pl-studio__meta">
              <span id="planner-describe-status" aria-live="polite">{status}</span>
              <span className="pl-prompt__count">{t('planner.chars', { n: text.length })}</span>
            </div>
          </div>

          {/* 2. The details read from it, all editable. */}
          <div className="pl-studio__details">
            <h2 className="pl-studio__title">{t('planner.detailsTitle')}</h2>
            <div className="pl-filters__grid">
              <Field as="select" value={filters.event_type ?? ''} onChange={(e) => set('event_type', e.target.value || null)} {...fieldProps('event_type')}>
                <option value="">{t('planner.choose')}</option>
                {occasions.data?.data?.map((o) => <option key={o.slug} value={o.slug}>{pick(o, 'name')}</option>)}
              </Field>
              <Field type="number" inputMode="numeric" min={1} max={500} value={filters.guest_count ?? ''} onChange={(e) => set('guest_count', e.target.value ? Number(e.target.value) : null)} {...fieldProps('guest_count')} />
              <Field
                type="number" inputMode="decimal" min={1} step="1" value={filters.budget ?? ''}
                onChange={(e) => set('budget', e.target.value ? Number(e.target.value) : null)}
                {...fieldProps('budget')}
                hint={suggestion('budget') ?? (missing.includes('budget') ? questionFor('budget') : t('planner.budgetHint'))}
              />
              <Field type="date" min={options.data?.data?.today} value={filters.event_date ?? ''} onChange={(e) => set('event_date', e.target.value || null)} {...fieldProps('event_date')} />
              <Field type="time" step={900} value={filters.event_time ?? ''} onChange={(e) => set('event_time', e.target.value || null)} {...fieldProps('event_time')} />
              <Field
                type="time" step={900} value={filters.event_end_time ?? ''}
                onChange={(e) => set('event_end_time', e.target.value || null)}
                label={t('planner.fields.event_end_time')}
                hint={suggestion('event_end_time') ?? (endTooEarly ? undefined : t('planner.endHint'))}
                error={endTooEarly ? t('planner.endAfterStart') : error('event_end_time')}
              />
              <Field as="select" value={filters.delivery_area ?? ''} onChange={(e) => set('delivery_area', e.target.value || null)} {...fieldProps('delivery_area')} className={`pl-filters__area ${fieldProps('delivery_area').className}`}>
                <option value="">{t('planner.choose')}</option>
                {options.data?.data?.areas?.map((a) => <option key={a.area} value={a.area}>{lang === 'ar' ? a.area_ar || a.area : a.area}</option>)}
              </Field>
            </div>

            <fieldset className={`pl-categories${missing.includes('categories') ? ' pl-field--needed' : ''}`}>
              <legend className="fx-field__label">
                {t('planner.fields.categories')}
                {missing.includes('categories') && <Badge tone="blush" className="pl-needed">{t('planner.needsAnswer')}</Badge>}
              </legend>
              {suggestion('categories') ?? (missing.includes('categories') && questionFor('categories') && <p className="fx-field__hint">{questionFor('categories')}</p>)}
              <div className="pl-chips">
                {categoryList.map((c) => {
                  const on = filters.categories.includes(c.slug)
                  return (
                    <button key={c.slug} type="button" className={`pl-chip${on ? ' is-on' : ''}`} aria-pressed={on} onClick={() => toggleCategory(c.slug)}>
                      {on && <CheckIcon size={14} />} {pick(c, 'name')}
                    </button>
                  )
                })}
              </div>
              {error('categories') && <p className="fx-field__error" role="alert">{error('categories')}</p>}
              <div className="pl-details">
                {filters.categories.map((slug) => {
                  const category = categoryList.find((c) => c.slug === slug)
                  return (
                    <Field
                      key={slug} as="textarea" rows={2} maxLength={500}
                      label={t('planner.detailsFor', { c: category ? pick(category, 'name') : slug })}
                      placeholder={t('planner.detailsPlaceholder')}
                      value={detailsFor(slug)} onChange={(e) => setDetails(slug, e.target.value)}
                    />
                  )
                })}
              </div>
            </fieldset>

            <Field value={filters.theme ?? ''} maxLength={200} onChange={(e) => set('theme', e.target.value || null)} label={t('planner.fields.theme')} hint={suggestion('theme')} />

            <div className="pl-filters__foot">
              {missing.length > 0 && <p className="pl-filters__missing">{t('planner.missingSummary', { fields: missingLabels })}</p>}
              {hasResults && !changed && missing.length === 0 && <p className="pl-filters__missing">{t('planner.regenerateHint')}</p>}
              {hasResults && <Button variant="ghost" size="lg" onClick={onBackToResults} disabled={busy}>{t('planner.resultsTitle')}</Button>}
              <Button type="submit" size="lg" loading={busy} disabled={busy || extraction?.state === 'busy' || missing.length > 0 || endTooEarly || (hasResults && !changed)}>
                {busy ? t('planner.generating') : hasResults ? t('planner.regenerate') : t('planner.generate')}
              </Button>
            </div>
          </div>
        </form>
      </div>
    </section>
  )
}
