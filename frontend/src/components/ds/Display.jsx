import { useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { formatMoney } from '../../lib/format.js'
import { HeartIcon, StarIcon } from '../Icons.jsx'
import { useToast } from './Toast.jsx'

/* Small coloured label. tone: blush | lavender | butter | sage | outline | (default beige) */
export function Badge({ tone, children, className = '' }) {
  return <span className={`fx-badge${tone ? ` fx-badge--${tone}` : ''} ${className}`}>{children}</span>
}

/*
 * A price as the API sends it ("45.000"). With `original` higher than `amount`,
 * the genuine price is shown struck through (real saving only).
 */
export function Price({ amount, original, unit, className = '' }) {
  const { lang, t } = useI18n()
  const saving = original && Number(original) > Number(amount)
  return (
    <span className={`fx-price ${className}`}>
      <span className="fx-price__now">{formatMoney(amount, lang)}</span>
      {saving && (
        <span className="fx-price__was">
          <span className="fx-visually-hidden">{t('ds.originalPrice')} </span>
          {formatMoney(original, lang)}
        </span>
      )}
      {unit && <span className="fx-price__unit">{unit}</span>}
    </span>
  )
}

export function Rating({ rating, count }) {
  const { t } = useI18n()
  if (!rating) return <span className="fx-rating fx-rating__count">{t('common.noReviews')}</span>
  return (
    <span className="fx-rating" aria-label={t('ds.ratingLabel', { r: rating.toFixed(1), n: count ?? 0 })}>
      <span className="fx-rating__star" aria-hidden="true"><StarIcon /></span>
      <span aria-hidden="true">{rating.toFixed(1)}</span>
      {count !== undefined && <span className="fx-rating__count" aria-hidden="true">({count})</span>}
    </span>
  )
}

/* Grey placeholder while content loads. */
export function Skeleton({ width = '100%', height = 16, radius, className = '' }) {
  return <span className={`fx-skeleton ${className}`} style={{ width, height, borderRadius: radius }} aria-hidden="true" />
}

/* Empty or error message with an optional action. */
export function StateBlock({ tone = 'empty', icon, title, text, action }) {
  return (
    <div className={`fx-state fx-state--${tone}`} role={tone === 'error' ? 'alert' : undefined}>
      {icon && <span className="fx-state__icon" aria-hidden="true">{icon}</span>}
      <h3 className="fx-state__title">{title}</h3>
      {text && <p className="fx-state__text">{text}</p>}
      {action}
    </div>
  )
}

/*
 * Heart toggle for a service, package or provider (type = 'service' | 'package' | 'vendor').
 * Favorites belong to the customer's account; visitors are sent to log in first.
 */
export function FavoriteToggle({ type, id, name, className = '' }) {
  const { t } = useI18n()
  const { user, isFavorite, toggleFavorite } = useSession()
  const toast = useToast()
  const navigate = useNavigate()
  const location = useLocation()
  const [busy, setBusy] = useState(false)
  const active = Boolean(user && isFavorite(type, id))

  const onClick = async (e) => {
    e.preventDefault()
    e.stopPropagation()
    if (!user) {
      navigate('/login', { state: { from: location.pathname } })
      return
    }
    setBusy(true)
    try {
      const saved = await toggleFavorite(type, id)
      toast?.show(saved ? t('ds.savedToFavorites') : t('ds.removedFromFavorites'))
    } catch {
      toast?.error(t('common.error'))
    } finally {
      setBusy(false)
    }
  }

  const label = active ? t('favorites.remove') : t('favorites.add')
  return (
    <button
      type="button"
      className={`fx-fav${active ? ' is-active' : ''} ${className}`}
      aria-pressed={active}
      aria-label={name ? `${label}: ${name}` : label}
      disabled={busy}
      onClick={onClick}
    >
      <HeartIcon size={20} filled={active} />
    </button>
  )
}
