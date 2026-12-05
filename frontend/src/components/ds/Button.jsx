import { Link } from 'react-router-dom'

/*
 * Fiesta buttons (design system). Variants:
 *  primary   → blush, the main action on a screen
 *  secondary → warm brown, strong secondary action
 *  ghost     → outlined
 *  quiet     → text-like, for low-emphasis actions
 * Pass `to` to render a router link that looks like a button.
 */
export function Button({ variant = 'primary', size, block = false, loading = false, to, className = '', children, disabled, ...rest }) {
  const classes = [
    'fx-btn',
    `fx-btn--${variant}`,
    size && `fx-btn--${size}`,
    block && 'fx-btn--block',
    loading && 'is-loading',
    className,
  ].filter(Boolean).join(' ')

  if (to) {
    return (
      <Link to={to} className={classes} aria-disabled={disabled || undefined} {...rest}>
        {children}
      </Link>
    )
  }

  return (
    <button type="button" className={classes} disabled={disabled || loading} aria-busy={loading || undefined} {...rest}>
      {children}
    </button>
  )
}

/* Round icon button. `label` is required: it is the accessible name. `count` shows a small badge. */
export function IconButton({ label, count, to, className = '', children, ...rest }) {
  const content = (
    <>
      {children}
      {count > 0 && <span className="fx-icon-btn__count" aria-hidden="true">{count > 99 ? '99+' : count}</span>}
    </>
  )
  const name = count > 0 ? `${label} (${count})` : label

  if (to) {
    return <Link to={to} className={`fx-icon-btn ${className}`} aria-label={name} {...rest}>{content}</Link>
  }
  return <button type="button" className={`fx-icon-btn ${className}`} aria-label={name} {...rest}>{content}</button>
}
