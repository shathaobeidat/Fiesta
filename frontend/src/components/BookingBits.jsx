import { useState } from 'react'
import { useI18n } from '../i18n/I18nContext.jsx'
import { api, readError } from '../lib/api.js'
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

/** Opens a new Stripe page for an unpaid booking (nothing is reserved until it is paid). */
export function PayNowButton({ group, className = 'btn btn--primary' }) {
  const { t } = useI18n()
  const [state, setState] = useState({ busy: false, error: null })
  const pay = async (e) => {
    e.preventDefault()
    e.stopPropagation()
    setState({ busy: true, error: null })
    try {
      const { data } = await api.post(`/checkout/${group}/pay`)
      window.location.assign(data.data.payment_url)
    } catch (error) {
      setState({ busy: false, error: readError(error).message })
    }
  }
  return (
    <div className="pay-now">
      <button type="button" className={className} onClick={pay} disabled={state.busy}>{state.busy ? <span className="spinner" /> : t('purchases.payNow')}</button>
      {state.error && <p className="field-error">{state.error}</p>}
    </div>
  )
}
