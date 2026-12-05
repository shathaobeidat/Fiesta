import { useEffect, useRef, useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useApi } from '../../lib/useApi.js'
import { ArrowIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { OccasionIcon, PlannerGifts } from './PlannerArt.jsx'

const MAX = 2000

/*
 * Step 1 — the customer describes the event in one message (spec 9.1–9.2).
 * Redesign 2026-12-05: two columns — heading, description, the message box, the button and round
 * occasion buttons on one side; pastel circles with three gift boxes (Basic, Medium, Premium) on the
 * other. No photographs and no "Try an example" list.
 * Behaviour is unchanged: an occasion fills the box with an editable example (it never submits), and
 * "Understand my request" sends the text through onSubmit exactly as before.
 */
export default function PlannerLanding({ text, setText, onSubmit, busy, error }) {
  const { t, pick } = useI18n()
  const occasions = useApi('/event-types')
  const inputRef = useRef(null)
  const [step, setStep] = useState(0)
  const [occasion, setOccasion] = useState(null)
  const steps = t('planner.analyzingSteps')

  // While the request is being read, show what is happening (short, honest steps).
  useEffect(() => {
    if (!busy) return undefined
    setStep(0)
    const id = window.setInterval(() => setStep((s) => Math.min(s + 1, steps.length - 1)), 1400)
    return () => window.clearInterval(id)
  }, [busy, steps.length])

  const fill = (value) => {
    setText(value)
    requestAnimationFrame(() => {
      inputRef.current?.focus()
      inputRef.current?.setSelectionRange(value.length, value.length)
    })
  }

  const fromOccasion = (slug) => {
    setOccasion(slug)
    const example = t(`home.plannerExamples.${slug}`)
    fill(example.startsWith('home.') ? '' : example)
  }

  const submit = (e) => {
    e.preventDefault()
    onSubmit()
  }

  return (
    <section className="pl-landing">
      <div className="fx-container pl-landing__grid">
        <div className="pl-landing__main">
          <p className="fx-eyebrow">{t('planner.eyebrow')}</p>
          <h1 className="fx-title pl-landing__title">{t('planner.heading')}</h1>
          <p className="pl-landing__lead">{t('planner.lead')}</p>

          <form className="pl-prompt" onSubmit={submit} aria-busy={busy}>
            <label htmlFor="planner-text" className="fx-field__label">{t('planner.inputLabel')}</label>
            <textarea
              id="planner-text"
              ref={inputRef}
              className="fx-input pl-prompt__input"
              value={text}
              maxLength={MAX}
              rows={6}
              placeholder={t('planner.placeholder')}
              onChange={(e) => setText(e.target.value)}
              aria-invalid={error ? true : undefined}
              aria-describedby={error ? 'planner-text-error' : 'planner-text-count'}
              disabled={busy}
            />
            <div className="pl-prompt__foot">
              <span id="planner-text-count" className="pl-prompt__count">{t('planner.chars', { n: text.length })}</span>
              <Button type="submit" size="lg" loading={busy} disabled={busy}>
                {t('planner.analyze')} <span className="pl-flip"><ArrowIcon /></span>
              </Button>
            </div>
            {error && <p id="planner-text-error" className="fx-field__error" role="alert">{error}</p>}
            {busy && (
              <ol className="pl-steps" aria-live="polite">
                {steps.map((s, i) => <li key={s} className={i < step ? 'is-done' : i === step ? 'is-current' : ''}>{s}</li>)}
              </ol>
            )}
          </form>

          {/* Occasions: round buttons that fill the box with an editable example. */}
          <div className="pl-occasions" role="group" aria-label={t('planner.occasionsTitle')}>
            {occasions.data?.data?.map((o) => (
              <button
                key={o.slug} type="button" className="pl-occasion" aria-pressed={occasion === o.slug}
                onClick={() => fromOccasion(o.slug)} disabled={busy}
              >
                <OccasionIcon slug={o.slug} />
                <span>{pick(o, 'name')}</span>
              </button>
            ))}
          </div>
        </div>

        {/* Decoration: pastel circles and the three package gift boxes. */}
        <div className="pl-showcase" aria-hidden="true">
          <PlannerGifts />
          <div className="pl-showcase__tiers">
            <span className="pl-tier pl-tier--basic"><GiftGlyph />{t('planner.levels.basic')}</span>
            <span className="pl-tier pl-tier--medium"><GiftGlyph />{t('planner.levels.medium')}</span>
            <span className="pl-tier pl-tier--premium"><GiftGlyph />{t('planner.levels.premium')}</span>
          </div>
        </div>
      </div>
    </section>
  )
}

function GiftGlyph() {
  return (
    <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <rect x="4" y="9" width="16" height="11" rx="1.5" /><path d="M3 9h18v-2.5H3V9Z" /><path d="M12 6.5V20" /><path d="M12 6.5C10 3 7 3.5 7.5 5.5 8 6.5 12 6.5 12 6.5Zm0 0c2-3.5 5-3 4.5-1 -.5 1-4.5 1-4.5 1Z" />
    </svg>
  )
}
