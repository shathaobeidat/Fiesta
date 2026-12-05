import { useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { PinIcon } from '../Icons.jsx'

/*
 * Event location at Checkout (2026-12-05) — replaces the typed address.
 * The customer either uses the device's current location or pastes a Google Maps link / coordinates.
 * Only the coordinates are sent; a small OpenStreetMap preview confirms the pin.
 */

const INSIDE_JORDAN = (lat, lng) => lat >= 29 && lat <= 33.5 && lng >= 34.8 && lng <= 39.5

/** Reads coordinates from a Google Maps link, an Apple/OSM link or "31.95, 35.91". Returns null when there are none. */
export function parseLocation(raw) {
  let text = (raw ?? '').trim()
  if (!text) return null
  try { text = decodeURIComponent(text) } catch { /* keep as typed */ }
  const patterns = [
    /!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/, // place pin inside a Google Maps link (most precise)
    /[?&](?:q|ll|query|destination|daddr|center|mlat)=(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)/,
    /@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/, // map view centre
    /^(-?\d{1,2}\.\d+)\s*,\s*(-?\d{1,3}\.\d+)$/, // plain coordinates
  ]
  for (const re of patterns) {
    const m = text.match(re)
    if (m) return { lat: Number(Number(m[1]).toFixed(7)), lng: Number(Number(m[2]).toFixed(7)) }
  }
  return null
}

export default function LocationField({ value, onChange, error, onBlur }) {
  const { t } = useI18n()
  const [text, setText] = useState(value?.text ?? '')
  const [problem, setProblem] = useState(null)
  const [locating, setLocating] = useState(false)

  const use = (point, label) => {
    if (!INSIDE_JORDAN(point.lat, point.lng)) {
      setProblem(t('checkout.locationOutside'))
      onChange(null)
      return
    }
    setProblem(null)
    onChange({ ...point, text: label })
  }

  const read = (raw) => {
    setText(raw)
    if (!raw.trim()) { setProblem(null); onChange(null); return }
    const point = parseLocation(raw)
    if (point) use(point, raw)
    else {
      onChange(null)
      setProblem(/goo\.gl|maps\.app/i.test(raw) ? t('checkout.locationShortLink') : t('checkout.locationUnread'))
    }
  }

  const current = () => {
    if (!navigator.geolocation) { setProblem(t('checkout.locationNoGps')); return }
    setLocating(true)
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        setLocating(false)
        const point = { lat: Number(pos.coords.latitude.toFixed(7)), lng: Number(pos.coords.longitude.toFixed(7)) }
        const label = `${point.lat}, ${point.lng}`
        setText(label)
        use(point, label)
      },
      () => { setLocating(false); setProblem(t('checkout.locationDenied')) },
      { enableHighAccuracy: true, timeout: 15000 },
    )
  }

  const shown = problem ?? error
  const d = 0.004 // ~400 m around the pin
  const embed = value && `https://www.openstreetmap.org/export/embed.html?bbox=${value.lng - d},${value.lat - d},${value.lng + d},${value.lat + d}&layer=mapnik&marker=${value.lat},${value.lng}`

  return (
    <div className={`fx-field co-location${shown ? ' is-invalid' : ''}`}>
      <label className="fx-field__label" htmlFor="co-location">{t('checkout.location')}</label>
      <div className="co-location__row">
        <input
          id="co-location" className="fx-input" dir="ltr" value={text} maxLength={1000} required
          placeholder={t('checkout.locationPlaceholder')} onChange={(e) => read(e.target.value)} onBlur={onBlur}
          aria-invalid={!!shown} aria-describedby="co-location-hint"
        />
        <button type="button" className="co-location__gps" onClick={current} disabled={locating}>
          <PinIcon size={16} /> {locating ? t('checkout.locating') : t('checkout.useLocation')}
        </button>
      </div>
      {shown
        ? <p id="co-location-hint" className="fx-field__error" role="alert">{shown}</p>
        : <p id="co-location-hint" className="fx-field__hint">{t('checkout.locationHint')}</p>}
      {value && (
        <div className="co-location__preview">
          <iframe title={t('checkout.locationPreview')} src={embed} loading="lazy" referrerPolicy="no-referrer" />
          <a href={`https://www.google.com/maps?q=${value.lat},${value.lng}`} target="_blank" rel="noreferrer" className="co-link">{t('checkout.openMap')}</a>
        </div>
      )}
    </div>
  )
}
