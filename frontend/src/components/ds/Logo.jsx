import { Link } from 'react-router-dom'
import fullSvg from '../../assets/brand/fiesta-logo-blush.svg?raw'
import headerSvg from '../../assets/brand/fiesta-logo-horizontal.svg?raw'

/*
 * The approved Fiesta logo (concept A, "Blush Ring"), drawn inline so its subtitle
 * uses the site's own Manrope font. The SVG files are our own static brand assets.
 *  variant="header" → wordmark + balloons (readable at header height)
 *  variant="full"   → circle, wordmark, balloons and "EVENTS & CELEBRATIONS"
 */
export function Logo({ variant = 'header', to = '/', label = 'Fiesta — home' }) {
  const svg = variant === 'full' ? fullSvg : headerSvg
  const content = <span className="fx-logo-art" dangerouslySetInnerHTML={{ __html: svg }} />

  if (!to) return <span className={`fx-logo fx-logo--${variant}`} role="img" aria-label="Fiesta">{content}</span>
  return <Link to={to} className={`fx-logo fx-logo--${variant}`} aria-label={label}>{content}</Link>
}
