import { useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { api, readError } from '../../lib/api.js'
import { useApi } from '../../lib/useApi.js'
import { formatDate } from '../../lib/format.js'
import { StarIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { useToast } from '../ds/Toast.jsx'

function Stars({ value, size = 16 }) {
  return (
    <span className="sd-stars" aria-hidden="true">
      {[1, 2, 3, 4, 5].map((n) => <span key={n} className={n <= Math.round(value) ? 'is-on' : ''}><StarIcon size={size} /></span>)}
    </span>
  )
}

/*
 * Reviews (spec G): average out of 5, number of reviews, each review with its stars and optional comment.
 * The form appears only for a customer whose booking of this service is Completed and not yet reviewed
 * (the backend decides and checks again). No sorting or filtering.
 */
export default function ServiceReviews({ service }) {
  const { t, lang } = useI18n()
  const { user } = useSession()
  const toast = useToast()
  const eligibility = useApi(user ? `/me/services/${service.id}/review` : null)
  const [reviews, setReviews] = useState(service.reviews ?? [])
  const [summary, setSummary] = useState({ rating: service.rating, count: service.reviews_count ?? 0 })
  const [form, setForm] = useState({ rating: 0, comment: '', busy: false, error: null, done: false })

  const bookingId = eligibility.data?.data?.booking_id

  const submit = async (e) => {
    e.preventDefault()
    if (!form.rating) {
      setForm((f) => ({ ...f, error: t('detail.pickRating') }))
      return
    }
    setForm((f) => ({ ...f, busy: true, error: null }))
    try {
      const { data } = await api.post(`/me/bookings/${bookingId}/review`, { rating: form.rating, comment: form.comment.trim() || null })
      setReviews((list) => [data.data, ...list])
      setSummary((s) => ({ count: s.count + 1, rating: ((s.rating ?? 0) * s.count + data.data.rating) / (s.count + 1) }))
      setForm({ rating: 0, comment: '', busy: false, error: null, done: true })
      toast.show(t('detail.thanks'))
    } catch (err) {
      setForm((f) => ({ ...f, busy: false, error: readError(err, t('common.error')).message }))
    }
  }

  return (
    <section className="sd-section" aria-labelledby="sd-reviews">
      <h2 id="sd-reviews" className="sd-section__title">{t('detail.reviews')}</h2>

      <div className="sd-reviews__summary">
        <strong className="sd-reviews__avg">{summary.rating ? summary.rating.toFixed(1) : '—'}</strong>
        <div>
          <Stars value={summary.rating ?? 0} size={20} />
          <p className="fx-muted">{summary.rating ? t('detail.outOf', { r: summary.rating.toFixed(1) }) : ''} · {(summary.count === 1 ? t('detail.reviewOne') : t('detail.reviewsCount', { n: summary.count }))}</p>
        </div>
      </div>

      {bookingId && !form.done && (
        <form className="sd-review-form" onSubmit={submit}>
          <h3>{t('detail.writeReview')}</h3>
          <p className="fx-muted">{t('detail.writeReviewLead')}</p>
          <fieldset className="sd-rate">
            <legend className="fx-field__label">{t('detail.yourRating')}</legend>
            {[1, 2, 3, 4, 5].map((n) => (
              <label key={n} className={`sd-rate__star${n <= form.rating ? ' is-on' : ''}`}>
                <input type="radio" name="rating" value={n} checked={form.rating === n} onChange={() => setForm((f) => ({ ...f, rating: n, error: null }))} />
                <StarIcon size={28} />
                <span className="fx-visually-hidden">{n === 1 ? t('detail.star', { n }) : t('detail.stars', { n })}</span>
              </label>
            ))}
          </fieldset>
          <div className="fx-field">
            <label className="fx-field__label" htmlFor="sd-review-comment">{t('detail.comment')}</label>
            <textarea id="sd-review-comment" className="fx-input" rows={3} maxLength={1000} value={form.comment} onChange={(e) => setForm((f) => ({ ...f, comment: e.target.value }))} />
          </div>
          {form.error && <p className="fx-field__error" role="alert">{form.error}</p>}
          <Button type="submit" loading={form.busy}>{t('detail.submitReview')}</Button>
        </form>
      )}

      {reviews.length === 0 ? (
        <p className="fx-muted">{t('detail.noReviews')}</p>
      ) : (
        <ul className="sd-reviews__list">
          {reviews.map((r) => (
            <li key={r.id} className="sd-review">
              <div className="sd-review__head">
                <Stars value={r.rating} />
                <span className="fx-visually-hidden">{t('detail.stars', { n: r.rating })}</span>
                <strong>{r.customer}</strong>
                {r.created_at && <span className="fx-muted">{formatDate(r.created_at, lang)}</span>}
              </div>
              {r.comment && <p>{r.comment}</p>}
            </li>
          ))}
        </ul>
      )}
    </section>
  )
}
