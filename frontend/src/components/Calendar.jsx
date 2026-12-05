import { useMemo, useState } from 'react'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useApi } from '../lib/useApi.js'
import { ChevronIcon } from './Icons.jsx'
import './Calendar.css'

const AR = 'ar-JO-u-nu-latn' // Arabic month names, Western digits

/*
 * Month calendar fed by GET /api/services/{id}/availability/month.
 * Only days the backend marks "bookable" can be chosen. Weeks start on Saturday
 * (the same week the backend uses for weekly limits).
 */
export default function Calendar({ serviceId, value, onChange }) {
  const { t, lang } = useI18n()
  const today = new Date()
  const [cursor, setCursor] = useState(() => new Date(today.getFullYear(), today.getMonth(), 1))
  const month = `${cursor.getFullYear()}-${String(cursor.getMonth() + 1).padStart(2, '0')}`
  const { data, loading } = useApi(`/services/${serviceId}/availability/month`, { month })

  const days = data?.data?.days ?? []
  const offset = (new Date(cursor.getFullYear(), cursor.getMonth(), 1).getDay() + 1) % 7 // Saturday = 0
  const isCurrentMonth = cursor.getFullYear() === today.getFullYear() && cursor.getMonth() === today.getMonth()
  const title = cursor.toLocaleDateString(lang === 'ar' ? AR : 'en-GB', { month: 'long', year: 'numeric' })

  const cells = useMemo(() => [...Array.from({ length: offset }, () => null), ...days], [offset, days])

  const move = (n) => setCursor((c) => new Date(c.getFullYear(), c.getMonth() + n, 1))

  return (
    <div className={`calendar${loading ? ' is-loading' : ''}`}>
      <div className="calendar__head">
        <button type="button" className="icon-btn" onClick={() => move(-1)} disabled={isCurrentMonth} aria-label={t('calendar.prev')}>
          <ChevronIcon dir={lang === 'ar' ? 'right' : 'left'} />
        </button>
        <strong>{title}</strong>
        <button type="button" className="icon-btn" onClick={() => move(1)} aria-label={t('calendar.next')}>
          <ChevronIcon dir={lang === 'ar' ? 'left' : 'right'} />
        </button>
      </div>
      <div className="calendar__grid" role="grid">
        {t('calendar.weekdays').map((d) => <span key={d} className="calendar__dow">{d}</span>)}
        {cells.map((day, i) =>
          day ? (
            <button
              key={day.date}
              type="button"
              className={`calendar__day${day.bookable ? ' is-open' : ''}${value === day.date ? ' is-selected' : ''}`}
              disabled={!day.bookable}
              aria-pressed={value === day.date}
              title={day.bookable ? undefined : t(`service.reasons.${day.reason}`)}
              aria-label={day.bookable ? day.date : `${day.date} — ${t(`service.reasons.${day.reason}`)}`}
              onClick={() => onChange(day.date)}
            >
              {Number(day.date.slice(8))}
            </button>
          ) : (
            <span key={`e${i}`} />
          ),
        )}
      </div>
    </div>
  )
}
