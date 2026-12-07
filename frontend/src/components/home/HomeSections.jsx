import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useApi } from '../../lib/useApi.js'
import { ArrowIcon, CalendarIcon, CheckIcon, ChevronIcon, HeartIcon, SparkleIcon, StarIcon } from '../Icons.jsx'
import { Button } from '../ds/Button.jsx'
import { Skeleton, StateBlock } from '../ds/Display.jsx'
import { CardImage, PackageTile, ServiceTile } from '../ds/Cards.jsx'
import { useReveal } from './useReveal.js'
import './HomeSections.css'

/* Homepage sections 3–8 (approved order). Every list comes from the real API. */

const TONES = ['blush', 'lavender', 'butter', 'sage', 'blush', 'lavender']

/* `center` lays the heading out in the middle, like the hero (any action then goes below the content). */
function SectionHead({ eyebrow, title, lead, action, center = false }) {
  return (
    <div className={`fx-home__head${center ? ' fx-home__head--center' : ''}`}>
      <div>
        <p className="fx-eyebrow">{eyebrow}</p>
        <h2 className="fx-title fx-title--md">{title}</h2>
        {lead && <p className="fx-lead fx-home__lead">{lead}</p>}
      </div>
      {action}
    </div>
  )
}

function ViewAll({ to }) {
  const { t } = useI18n()
  return (
    <Link to={to} className="fx-btn fx-btn--ghost fx-btn--sm fx-home__view-all">
      {t('common.viewAll')} <span className="fx-home__arrow"><ArrowIcon size={16} /></span>
    </Link>
  )
}

/* ---------- Shop by occasion (2026-12-07) ----------
 * Real occasions from GET /api/event-types in round image cards; each opens the Services page filtered
 * by that occasion. Occasions have no image in the API, so each known one gets a matching photo here;
 * a new occasion without a photo shows a soft sparkle instead.
 */
const OCCASION_IMAGES = {
  birthday: '1531956531700-dc0ee0f1f9a5',
  engagement: '1515934751635-c81c6bc9a2d8',
  graduation: '1627556704290-2b1f5853ff78',
  'katb-kitab': '1469371670807-013ccf25f16a',
  'private-celebration': '1530103862676-de8c9debad1d',
  'baby-shower': '1544126592-807ade215a0b',
}

export function OccasionsSection() {
  const { t, pick } = useI18n()
  const { data, loading } = useApi('/event-types')
  const ref = useReveal()
  const occasions = data?.data ?? []
  if (!loading && occasions.length === 0) return null

  return (
    <section ref={ref} className="fx-home__section fx-reveal" aria-labelledby="home-occasions-title">
      <div className="fx-container">
        <SectionHead eyebrow={t('home.occasionsEyebrow')} title={<span id="home-occasions-title">{t('home.occasionsTitle')}</span>} lead={t('home.occasionsLead')} center />
        <ul className="fx-home__cats">
          {loading
            ? Array.from({ length: 6 }).map((_, i) => <li key={i}><Skeleton height="auto" className="fx-home__cat-skeleton" radius="50%" /></li>)
            : occasions.map((o) => (
              <li key={o.slug}>
                <Link to={`/services?event_type=${o.slug}`} className="fx-home__cat">
                  <span className="fx-home__cat-media">
                    {OCCASION_IMAGES[o.slug]
                      ? <CardImage src={`https://images.unsplash.com/photo-${OCCASION_IMAGES[o.slug]}`} alt="" ratio={1} sizes="200px" />
                      : <span className="fx-home__cat-fallback" aria-hidden="true"><SparkleIcon size={36} /></span>}
                  </span>
                  <span className="fx-home__cat-name">{pick(o, 'name')}</span>
                </Link>
              </li>
            ))}
        </ul>
      </div>
    </section>
  )
}

/* ---------- Featured Services: a carousel of the newest real services (2026-12-07) ----------
 * Uses the shared service card. Scrolls with the buttons, touch or trackpad, and snaps to whole
 * cards so none is left awkwardly cut. Shows GET /api/services?sort=newest.
 */
const FEATURED_MAX = 12

export function ServicesSection() {
  const { t, pick, lang } = useI18n()
  const { data, loading, error, reload } = useApi('/services', { sort: 'newest', per_page: FEATURED_MAX })
  const ref = useReveal()
  const track = useRef(null)
  const [edges, setEdges] = useState({ start: true, end: false })
  const featured = data?.data ?? []

  const measure = useCallback(() => {
    const el = track.current
    if (!el) return
    const x = Math.abs(el.scrollLeft) // negative in RTL
    setEdges({ start: x < 8, end: x + el.clientWidth >= el.scrollWidth - 8 })
  }, [])
  useEffect(() => {
    measure()
    window.addEventListener('resize', measure)
    return () => window.removeEventListener('resize', measure)
  }, [measure, featured.length])

  const move = (dir) => {
    const el = track.current
    if (!el) return
    const step = el.clientWidth * 0.9 * dir * (lang === 'ar' ? -1 : 1)
    el.scrollBy({ left: step, behavior: 'smooth' })
  }

  return (
    <section ref={ref} className="fx-home__section fx-home__section--warm fx-reveal" aria-labelledby="home-services-title">
      <div className="fx-container">
        <div className="fx-home__head">
          <div>
            <p className="fx-eyebrow">{t('home.servicesEyebrow')}</p>
            <h2 id="home-services-title" className="fx-title fx-title--md">{t('home.featuredTitle')}</h2>
            <p className="fx-lead fx-home__lead">{t('home.featuredLead')}</p>
          </div>
          <div className="fx-home__head-actions">
            {featured.length > 0 && (
              <div className="fx-home__arrows">
                <button type="button" className="fx-home__arrow-btn" onClick={() => move(-1)} disabled={edges.start} aria-label={t('home.featuredPrev')}><span className="fx-flip"><ChevronIcon dir="left" /></span></button>
                <button type="button" className="fx-home__arrow-btn" onClick={() => move(1)} disabled={edges.end} aria-label={t('home.featuredNext')}><span className="fx-flip"><ChevronIcon dir="right" /></span></button>
              </div>
            )}
            <ViewAll to="/services" />
          </div>
        </div>

        {error ? (
          <StateBlock tone="error" icon="!" title={t('common.error')} action={<Button size="sm" variant="ghost" onClick={reload}>{t('common.retry')}</Button>} />
        ) : (
          <ul ref={track} className="fx-home__carousel" onScroll={measure} aria-label={t('home.featuredTitle')}>
            {loading && !data
              ? Array.from({ length: 4 }).map((_, i) => <li key={i}><Skeleton height={420} radius={16} /></li>)
              : featured.map((sv) => (
                <li key={sv.id}>
                  <ServiceTile service={sv} to={`/services/${sv.id}`} description={pick(sv, 'excerpt')} sizes="(max-width: 600px) 85vw, 340px" />
                </li>
              ))}
          </ul>
        )}
      </div>
    </section>
  )
}

/* ---------- Curated Packages (shared package card) ---------- */
export function PackagesSection() {
  const { t } = useI18n()
  const { data, loading } = useApi('/packages')
  const ref = useReveal()
  const packages = data?.data ?? []

  if (!loading && packages.length === 0) return null

  return (
    <section ref={ref} className="fx-home__section fx-reveal" aria-labelledby="home-packages-title">
      <div className="fx-container">
        <SectionHead
          eyebrow={t('home.packagesEyebrow')}
          title={<span id="home-packages-title">{t('home.packagesTitle')}</span>}
          lead={t('home.packagesLead')}
          action={<ViewAll to="/packages" />}
        />
        <div className="fx-grid fx-grid--3 fx-home__packages">
          {loading
            ? Array.from({ length: 3 }).map((_, i) => <Skeleton key={i} height={480} radius={16} />)
            : packages.slice(0, 3).map((p) => <PackageTile key={p.id} pkg={p} />)}
        </div>
      </div>
    </section>
  )
}

/* ---------- 5. AI Event Planner ---------- */
export function PlannerSection() {
  const { t, pick } = useI18n()
  const navigate = useNavigate()
  const occasions = useApi('/event-types')
  const [text, setText] = useState('')
  const inputRef = useRef(null)
  const ref = useReveal()

  // A shortcut fills the box with an editable example; it never submits on its own.
  const applyExample = (slug) => {
    const example = t(`home.plannerExamples.${slug}`)
    setText(example.startsWith('home.') ? '' : example)
    inputRef.current?.focus()
  }

  const submit = (e) => {
    e.preventDefault()
    navigate('/planner', { state: { prompt: text.trim() } })
  }

  return (
    <section ref={ref} className="fx-home__section fx-reveal" aria-labelledby="home-planner-title">
      <div className="fx-container fx-home__planner">
        <div className="fx-home__planner-copy">
          <p className="fx-eyebrow">{t('home.plannerEyebrow')}</p>
          <h2 id="home-planner-title" className="fx-title fx-title--md">{t('home.plannerTitle')}</h2>
          <p className="fx-lead">{t('home.plannerLead2')}</p>
          <div className="fx-home__boxes" aria-hidden="true">
            <span className="fx-home__box fx-home__box--basic">Basic</span>
            <span className="fx-home__box fx-home__box--medium">Medium</span>
            <span className="fx-home__box fx-home__box--premium">Premium</span>
          </div>
        </div>

        <form className="fx-home__planner-card" onSubmit={submit}>
          <label htmlFor="home-planner-input" className="fx-field__label">{t('home.plannerLabel')}</label>
          <textarea
            id="home-planner-input"
            ref={inputRef}
            className="fx-input fx-home__planner-input"
            rows={5}
            value={text}
            placeholder={t('home.plannerPlaceholder')}
            onChange={(e) => setText(e.target.value)}
          />
          <p className="fx-home__planner-chips-label">{t('home.plannerOccasions')}</p>
          <div className="fx-home__chips">
            {occasions.data?.data?.map((o) => (
              <button key={o.slug} type="button" className="fx-home__chip" onClick={() => applyExample(o.slug)}>
                <CalendarIcon size={14} /> {pick(o, 'name')}
              </button>
            ))}
          </div>
          <Button type="submit" size="lg" block>
            {t('home.plannerCta')} <span className="fx-home__arrow"><ArrowIcon /></span>
          </Button>
        </form>
      </div>
    </section>
  )
}

/* ---------- How Fiesta works (2026-12-07): the real three-step flow ---------- */
export function HowSection() {
  const { t } = useI18n()
  const ref = useReveal()
  const steps = t('home.how')

  return (
    <section ref={ref} className="fx-home__section fx-home__section--warm fx-reveal" aria-labelledby="home-how-title">
      <div className="fx-container">
        <SectionHead eyebrow={t('home.howEyebrow')} title={<span id="home-how-title">{t('home.howTitle')}</span>} center />
        <ol className="fx-home__how">
          {Array.isArray(steps) && steps.map((step, i) => (
            <li key={step.title} className="fx-home__how-step">
              <span className="fx-home__how-num" aria-hidden="true">{i + 1}</span>
              <h3>{step.title}</h3>
              <p>{step.text}</p>
            </li>
          ))}
        </ol>
      </div>
    </section>
  )
}

/* ---------- 6. Create Your Special Memory ---------- */
const MEMORIES = [
  { id: '1482731910308-31e96e5d1d28', en: 'Make a wish', ar: 'تمنَّ أمنية' },
  { id: '1627556704290-2b1f5853ff78', en: 'Caps in the air', ar: 'قبعات في السماء' },
  { id: '1496285416008-dfb54bbaedff', en: 'A promise', ar: 'وعد' },
  { id: '1701086490343-191fec37d255', en: 'Sweet tables', ar: 'طاولات حلوة' },
  { id: '1608790672275-309c02d888ff', en: 'Little ones', ar: 'الصغار' },
  { id: '1544155892-b2b6c64204fc', en: 'Pure joy', ar: 'فرح خالص' },
]

/* One swag of the garland: the string and its six pinned photos (repeated to loop seamlessly). */
function Garland({ hidden = false }) {
  const { lang } = useI18n()
  return (
    <div className="fx-home__garland" aria-hidden={hidden || undefined} inert={hidden || undefined}>
      <svg className="fx-home__string" viewBox="0 0 1200 2" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 1 H 1200" />
      </svg>
      <ul className="fx-home__photos">
        {MEMORIES.map((m, i) => (
          <li key={m.id} className="fx-home__photo" style={{ '--i': i }}>
            <span className="fx-home__pin" aria-hidden="true" />
            <figure>
              <CardImage src={`https://images.unsplash.com/photo-${m.id}`} alt={hidden ? '' : (m[lang] ?? m.en)} ratio={4 / 5} sizes="260px" />
              <figcaption>{m[lang] ?? m.en}</figcaption>
            </figure>
          </li>
        ))}
      </ul>
    </div>
  )
}

/* Moving garland (2026-12-07): the photos drift slowly along the string in a loop. It pauses on hover,
 * on keyboard focus and with the pause button; with "reduce motion" it stays still and scrolls sideways. */
export function MemoriesSection() {
  const { t } = useI18n()
  const ref = useReveal()
  const [paused, setPaused] = useState(false)

  return (
    <section ref={ref} className="fx-home__section fx-home__memories fx-reveal" aria-labelledby="home-memory-title">
      <div className="fx-container fx-home__head fx-home__head--center">
        <div>
          <p className="fx-eyebrow">{t('home.memoryEyebrow')}</p>
          <h2 id="home-memory-title" className="fx-title fx-title--md">{t('home.memoryTitle')}</h2>
        </div>
      </div>
      <div className={`fx-home__line${paused ? ' is-paused' : ''}`}>
        <div className="fx-home__garlands">
          <Garland />
          <Garland hidden />
          <Garland hidden />
        </div>
      </div>
      <div className="fx-container fx-home__line-foot">
        <button type="button" className="fx-btn fx-btn--quiet fx-btn--sm" aria-pressed={paused} onClick={() => setPaused((p) => !p)}>
          {paused ? t('home.featuredPlay') : t('home.featuredPause')}
        </button>
      </div>
    </section>
  )
}

/* ---------- 7. Customer Reviews (genuine reviews only) ----------
 * Pastel cards (redesign 2026-12-04): each card takes the next colour of the Fiesta palette and one
 * of three very light celebration motifs (sparkles, a flower, confetti). Only real reviews from
 * GET /api/reviews/latest are shown; the cards centre themselves whether there is one or many.
 */
const REVIEW_TONES = ['blush', 'beige', 'lavender', 'butter', 'sage', 'ivory']

function ReviewMotif({ kind }) {
  // Decorative only: drawn in the card's own darker tint, very faint, in a corner away from the text.
  if (kind === 0) {
    return (
      <svg className="fx-home__review-motif" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
        <path d="M84 14 l4 12 12 4 -12 4 -4 12 -4 -12 -12 -4 12 -4 Z" />
        <path d="M104 52 l2.4 7 7 2.4 -7 2.4 -2.4 7 -2.4 -7 -7 -2.4 7 -2.4 Z" />
        <path d="M60 30 l1.8 5 5 1.8 -5 1.8 -1.8 5 -1.8 -5 -5 -1.8 5 -1.8 Z" />
      </svg>
    )
  }
  if (kind === 1) {
    return (
      <svg className="fx-home__review-motif" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
        {[0, 72, 144, 216, 288].map((a) => <ellipse key={a} cx="88" cy="20" rx="7" ry="14" transform={`rotate(${a} 88 34)`} />)}
        <circle cx="88" cy="34" r="5" className="fx-home__review-motif-center" />
      </svg>
    )
  }
  return (
    <svg className="fx-home__review-motif" viewBox="0 0 120 120" aria-hidden="true" focusable="false">
      <circle cx="70" cy="18" r="4" /><circle cx="98" cy="30" r="3" /><circle cx="84" cy="52" r="2.5" />
      <rect x="104" y="10" width="8" height="3" rx="1.5" transform="rotate(30 108 11)" />
      <rect x="54" y="40" width="8" height="3" rx="1.5" transform="rotate(-25 58 41)" />
      <rect x="96" y="70" width="8" height="3" rx="1.5" transform="rotate(55 100 71)" />
    </svg>
  )
}

export function ReviewsSection() {
  const { t, pick } = useI18n()
  const { data, loading } = useApi('/reviews/latest')
  const ref = useReveal()
  const reviews = data?.data ?? []

  return (
    <section ref={ref} className="fx-home__section fx-reveal" aria-labelledby="home-reviews-title">
      <div className="fx-container">
        <div className="fx-home__head fx-home__head--center">
          <div>
            <p className="fx-eyebrow">{t('home.reviewsEyebrow')}</p>
            <h2 id="home-reviews-title" className="fx-title fx-title--md">{t('home.reviewsTitle')}</h2>
          </div>
        </div>
        {loading && <div className="fx-home__reviews"><Skeleton height={280} radius={22} /></div>}
        {!loading && reviews.length === 0 && (
          <div className="fx-home__reviews-empty"><StateBlock icon={<StarIcon size={26} />} title={t('home.reviewsTitle')} text={t('home.reviewsEmpty')} /></div>
        )}
        {reviews.length > 0 && (
          <ul className="fx-home__reviews" aria-label={t('home.reviewsTitle')}>
            {reviews.map((r, i) => (
              <li key={r.id} className={`fx-home__review fx-home__review--${REVIEW_TONES[i % REVIEW_TONES.length]}`}>
                <ReviewMotif kind={i % 3} />
                <span className="fx-home__review-quote" aria-hidden="true">“</span>
                <span className="fx-home__stars" role="img" aria-label={t('home.reviewRating', { n: r.rating })}>
                  {Array.from({ length: 5 }).map((_, k) => <span key={k} className={k < r.rating ? 'is-on' : ''} aria-hidden="true"><StarIcon size={18} /></span>)}
                </span>
                {r.comment && <blockquote>{r.comment}</blockquote>}
                <p className="fx-home__review-by">
                  <strong>{r.customer}</strong>
                  {r.service && <Link className="fx-home__review-service" to={`/services/${r.service.id}`}>{pick(r.service, 'name')}</Link>}
                </p>
              </li>
            ))}
          </ul>
        )}
      </div>
    </section>
  )
}

/* ---------- 8. Why Choose Fiesta? ---------- */
const WHY_ICONS = [<span key="a">JOD</span>, <CalendarIcon key="b" size={22} />, <HeartIcon key="c" size={22} />, <CheckIcon key="d" size={22} />]

export function WhySection() {
  const { t } = useI18n()
  const ref = useReveal()
  const points = t('home.why')

  return (
    <section ref={ref} className="fx-home__section fx-reveal" aria-labelledby="home-why-title">
      <div className="fx-container">
        <SectionHead eyebrow={t('home.whyEyebrow')} title={<span id="home-why-title">{t('home.whyTitle')}</span>} center />
        <ul className="fx-home__why">
          {Array.isArray(points) && points.map((w, i) => (
            <li key={w.title} className={`fx-home__why-item fx-home__why-item--${TONES[i]}`} style={{ '--i': i }}>
              <span className="fx-home__why-icon" aria-hidden="true">{WHY_ICONS[i]}</span>
              <h3>{w.title}</h3>
              <p>{w.text}</p>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}
