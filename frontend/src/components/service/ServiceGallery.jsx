import { useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { ChevronIcon } from '../Icons.jsx'
import { CardImage } from '../ds/Cards.jsx'

/* Image gallery: a large photo, previous/next buttons (and arrow keys), and thumbnails. */
export default function ServiceGallery({ images, name }) {
  const { t } = useI18n()
  const [index, setIndex] = useState(0)
  const count = images.length
  const go = (step) => setIndex((i) => (i + step + count) % count)
  const rtl = typeof document !== 'undefined' && document.documentElement.dir === 'rtl'

  const onKey = (e) => {
    if (e.key === 'ArrowRight') go(rtl ? -1 : 1)
    if (e.key === 'ArrowLeft') go(rtl ? 1 : -1)
  }

  if (count === 0) return <div className="sd-gallery sd-gallery--empty" aria-hidden="true" />

  return (
    <section className="sd-gallery" aria-roledescription="carousel" aria-label={t('detail.gallery', { name })}>
      <div className="sd-gallery__main" tabIndex={0} onKeyDown={onKey}>
        {images.map((src, i) => (
          <div key={src} className={`sd-gallery__slide${i === index ? ' is-active' : ''}`} aria-hidden={i !== index}>
            <CardImage src={src} alt={i === index ? `${name} — ${t('detail.photo', { n: i + 1 })}` : ''} ratio={4 / 3} sizes="(max-width: 900px) 100vw, 60vw" />
          </div>
        ))}
        {count > 1 && (
          <>
            <button type="button" className="fx-icon-btn sd-gallery__nav sd-gallery__nav--prev" aria-label={t('detail.prev')} onClick={() => go(-1)}><span className="sd-flip"><ChevronIcon dir="left" /></span></button>
            <button type="button" className="fx-icon-btn sd-gallery__nav sd-gallery__nav--next" aria-label={t('detail.next')} onClick={() => go(1)}><span className="sd-flip"><ChevronIcon dir="right" /></span></button>
            <span className="sd-gallery__count" aria-live="polite">{index + 1} / {count}</span>
          </>
        )}
      </div>
      {count > 1 && (
        <div className="sd-gallery__thumbs">
          {images.map((src, i) => (
            <button key={src} type="button" className={`sd-gallery__thumb${i === index ? ' is-active' : ''}`} aria-label={t('detail.photo', { n: i + 1 })} aria-current={i === index} onClick={() => setIndex(i)}>
              <CardImage src={src} alt="" ratio={1} sizes="96px" />
            </button>
          ))}
        </div>
      )}
    </section>
  )
}
