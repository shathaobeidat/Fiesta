import { useEffect, useId, useRef, useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useApi } from '../../lib/useApi.js'
import { formatDate } from '../../lib/format.js'
import { CalendarIcon, ChevronIcon } from '../Icons.jsx'
import './EventDateField.css'

/*
 * The event date at Checkout (2026-12-11). A month calendar fed by
 * GET /api/availability/month for every service in the bag: a day can be chosen only when all of
 * them can be booked, so blocked dates (once or every month), advance notice and full days are
 * greyed out. The server checks everything again at preview and payment.
 * Weeks start on Saturday, as on the provider side.
 */
const AR = 'ar-JO-u-nu-latn'

export default function EventDateField({ label, value, onChange, onBlur, error, serviceIds, min }) {
  const { t, lang } = useI18n()
  const id = useId()
  const wrap = useRef(null)
  const [open, setOpen] = useState(false)
  const start = value || min
  const [cursor, setCursor] = useState(() => start.slice(0, 7))
  const ready = open && serviceIds.length > 0
  const { data, loading } = useApi(ready ? '/availability/month' : null, ready ? { month: cursor, 'service_ids[]': serviceIds } : undefined)

  // Close on Escape or a click outside.
  useEffect(() => {
    if (!open) return undefined
    const key = (e) => e.key === 'Escape' && (setOpen(false), onBlur?.())
    const click = (e) => !wrap.current?.contains(e.target) && (setOpen(false), onBlur?.())
    document.addEventListener('keydown', key)
    document.addEventListener('mousedown', click)
    return () => { document.removeEventListener('keydown', key); document.removeEventListener('mousedown', click) }
  }, [open, onBlur])

  const [y, m] = cursor.split('-').map(Number)
  const lead = (new Date(y, m - 1, 1).getDay() + 1) % 7 // Saturday = 0
  const days = data?.data?.month === cursor ? data.data.days : []
  const move = (n) => {
    const d = new Date(y, m - 1 + n, 1)
    setCursor(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`)
  }
  const atFirstMonth = cursor <= min.slice(0, 7)
  const title = new Date(y, m - 1, 1).toLocaleDateString(lang === 'ar' ? AR : 'en-GB', { month: 'long', year: 'numeric' })
  const errorId = error ? `${id}-error` : undefined

  return (
    <div className="fx-field ed" ref={wrap}>
      <span className="fx-field__label" id={`${id}-label`}>{label}</span>
      <button type="button" id={id} className="fx-input ed__trigger" aria-haspopup="dialog" aria-expanded={open}
        aria-labelledby={`${id}-label ${id}`} aria-invalid={error ? true : undefined} aria-describedby={errorId}
        onClick={() => setOpen((o) => !o)}>
        <CalendarIcon size={18} />
        <span className={value ? '' : 'ed__placeholder'}>{value ? formatDate(value, lang, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric' }) : t('checkout.pickDate')}</span>
      </button>
      {error && <span id={errorId} className="fx-field__error" role="alert">{error}</span>}

      {open && (
        <div className={`ed__panel${loading ? ' is-loading' : ''}`} role="dialog" aria-label={label}>
          <div className="ed__head">
            <button type="button" className="ed__nav" onClick={() => move(-1)} disabled={atFirstMonth} aria-label={t('calendar.prev')}>
              <ChevronIcon dir={lang === 'ar' ? 'right' : 'left'} />
            </button>
            <strong aria-live="polite">{title}</strong>
            <button type="button" className="ed__nav" onClick={() => move(1)} aria-label={t('calendar.next')}>
              <ChevronIcon dir={lang === 'ar' ? 'left' : 'right'} />
            </button>
          </div>
          <div className="ed__grid" role="grid">
            {t('calendar.weekdays').map((d) => <span key={d} className="ed__dow" role="columnheader">{d}</span>)}
            {Array.from({ length: lead }, (_, i) => <span key={`b${i}`} />)}
            {days.map((day) => {
              const why = day.bookable ? null : t(`service.reasons.${day.reason}`)
              const long = formatDate(day.date, lang, { weekday: 'long', day: 'numeric', month: 'long' })
              return (
                <button key={day.date} type="button" role="gridcell"
                  className={`ed__day${day.bookable ? ' is-open' : ''}${value === day.date ? ' is-selected' : ''}`}
                  disabled={!day.bookable} aria-pressed={value === day.date} title={why ?? undefined}
                  aria-label={why ? `${long}. ${why}` : long}
                  onClick={() => { onChange(day.date); setOpen(false); onBlur?.() }}>
                  {Number(day.date.slice(8))}
                </button>
              )
            })}
          </div>
          <p className="ed__note">{t('checkout.calendarNote')}</p>
        </div>
      )}
    </div>
  )
}
