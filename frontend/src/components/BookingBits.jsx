import { useI18n } from '../i18n/I18nContext.jsx'
import { formatDate } from '../lib/format.js'

export function StatusBadge({ status }) {
  const { t } = useI18n()
  return <span className={`badge badge--${status}`}>{t(`status.${status}`)}</span>
}

export function PaymentBadge({ status }) {
  const { t } = useI18n()
  return <span className={`badge badge--${status}`}>{t(`status.pay.${status}`)}</span>
}

/** Confirmed → Preparing → Ready → In progress → Completed, with the time each step happened. */
export function Timeline({ steps }) {
  const { t, lang } = useI18n()
  const current = steps.filter((s) => s.reached).length - 1
  return (
    <ol className="timeline">
      {steps.map((s, i) => (
        <li key={s.status} className={`${s.reached ? 'is-done' : ''}${i === current ? ' is-current' : ''}`}>
          <span className="timeline__dot" />
          <div>
            <strong>{t(`status.${s.status}`)}</strong>
            {s.at && <span className="faint small">{formatDate(s.at, lang, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' })}</span>}
          </div>
        </li>
      ))}
    </ol>
  )
}
