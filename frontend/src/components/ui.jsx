import { useState } from 'react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { formatMoney } from '../lib/format.js'
import { unsplash, unsplashSrcSet } from '../lib/images.js'
import { HeartIcon, StarIcon } from './Icons.jsx'
import './Cards.css' // shared image, money, rating and favorite styles

/** Sharp, lazy-loaded Unsplash image with a srcset for every screen density. */
export function Img({ src, alt = '', ratio = 4 / 3, sizes = '(max-width: 720px) 100vw, 33vw', eager = false, className = '' }) {
  const [loaded, setLoaded] = useState(false)
  return (
    <img
      className={`img${loaded ? ' is-loaded' : ''} ${className}`}
      src={unsplash(src, 1200, { height: Math.round(1200 / ratio) })}
      srcSet={unsplashSrcSet(src, [480, 800, 1200, 1600, 2400], { ratio })}
      sizes={sizes}
      alt={alt}
      loading={eager ? 'eager' : 'lazy'}
      decoding="async"
      onLoad={() => setLoaded(true)}
    />
  )
}

export function Money({ amount }) {
  const { lang } = useI18n()
  return <span className="money">{formatMoney(amount, lang)}</span>
}

export function Rating({ rating, count }) {
  const { t } = useI18n()
  if (!rating) return <span className="rating rating--new">{t('common.noReviews')}</span>
  return (
    <span className="rating">
      <StarIcon /> {rating.toFixed(1)} <span className="faint">({t('common.reviews', { n: count })})</span>
    </span>
  )
}

export function FavoriteButton({ type, id, className = '' }) {
  const { t } = useI18n()
  const { user, isFavorite, toggleFavorite } = useSession()
  const navigate = useNavigate()
  const location = useLocation()
  const [busy, setBusy] = useState(false)
  const active = user && isFavorite(type, id)

  const onClick = async (e) => {
    e.preventDefault()
    e.stopPropagation()
    if (!user) {
      navigate('/login', { state: { from: location.pathname } })
      return
    }
    setBusy(true)
    try {
      await toggleFavorite(type, id)
    } finally {
      setBusy(false)
    }
  }

  return (
    <button
      type="button"
      className={`fav-btn${active ? ' is-active' : ''} ${className}`}
      aria-pressed={!!active}
      aria-label={active ? t('favorites.remove') : t('favorites.add')}
      disabled={busy}
      onClick={onClick}
    >
      <HeartIcon size={20} filled={!!active} />
    </button>
  )
}

export function EmptyState({ title, text, action }) {
  return (
    <div className="empty">
      <h3>{title}</h3>
      {text && <p>{text}</p>}
      {action}
    </div>
  )
}

// `eyebrow` is accepted but no longer shown: page intros are a title and one line (redesign 2026-12-04).
// eslint-disable-next-line no-unused-vars
export function PageHero({ eyebrow, title, lead, children }) {
  return (
    <section className="page-hero">
      <div className="container">
        <h1>{title}</h1>
        {lead && <p className="lead">{lead}</p>}
        {children}
      </div>
    </section>
  )
}

export function Loading() {
  const { t } = useI18n()
  return (
    <div className="loading-block" role="status">
      <span className="spinner" /> <span className="visually-hidden">{t('common.loading')}</span>
    </div>
  )
}

export function ErrorBlock({ onRetry }) {
  const { t } = useI18n()
  return (
    <div className="empty">
      <p>{t('common.error')}</p>
      {onRetry && <button type="button" className="btn btn--ghost" onClick={onRetry}>{t('common.retry')}</button>}
    </div>
  )
}

/** Pages that need a signed-in customer. */
export function RequireAuth({ children }) {
  const { user, ready } = useSession()
  const location = useLocation()
  if (!ready) return <Loading />
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  return children
}

export function ButtonLink({ to, children, variant = 'primary', ...rest }) {
  return <Link to={to} className={`btn btn--${variant}`} {...rest}>{children}</Link>
}
