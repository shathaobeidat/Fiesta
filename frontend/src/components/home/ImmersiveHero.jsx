import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { heroMemory } from './heroMemory.js'
import { useI18n } from '../../i18n/I18nContext.jsx'
import corridorBg from '../../assets/hero/corridor-bg.svg'
import floorLine from '../../assets/hero/floor-line.svg'
import decorationGate from '../../assets/hero/decoration-gate.svg'
import decorationStalls from '../../assets/hero/decoration-stalls.svg'
import decorationNear from '../../assets/hero/decoration-near.svg'
import decorationHanging from '../../assets/hero/decoration-hanging.svg'
import sweetsGate from '../../assets/hero/sweets-gate.svg'
import sweetsStalls from '../../assets/hero/sweets-stalls.svg'
import sweetsNear from '../../assets/hero/sweets-near.svg'
import sweetsHanging from '../../assets/hero/sweets-hanging.svg'
import giftsGate from '../../assets/hero/gifts-gate.svg'
import giftsStalls from '../../assets/hero/gifts-stalls.svg'
import giftsNear from '../../assets/hero/gifts-near.svg'
import giftsHanging from '../../assets/hero/gifts-hanging.svg'
import photoGate from '../../assets/hero/photo-gate.svg'
import photoStalls from '../../assets/hero/photo-stalls.svg'
import photoNear from '../../assets/hero/photo-near.svg'
import photoHanging from '../../assets/hero/photo-hanging.svg'
import connectorSweets from '../../assets/hero/connector-sweets.svg'
import connectorGifts from '../../assets/hero/connector-gifts.svg'
import connectorPhoto from '../../assets/hero/connector-photo.svg'
import cateringGate from '../../assets/hero/catering-gate.svg'
import cateringStalls from '../../assets/hero/catering-stalls.svg'
import cateringNear from '../../assets/hero/catering-near.svg'
import cateringHanging from '../../assets/hero/catering-hanging.svg'
import connectorCatering from '../../assets/hero/connector-catering.svg'
import MarketStreet from './MarketStreet.jsx'
import { Logo } from '../ds/Logo.jsx'
import './ImmersiveHero.css'


/*
 * Immersive Hero (approved spec): a first-person walk through the Fiesta market.
 *
 * How it works
 * - The section is several screens tall; inside it a "stage" sticks to the screen.
 *   Scroll progress p (0 → 1) through the section drives a camera position.
 * - Every layer has a depth Z along the corridor. Its on-screen scale is F / (Z − camera),
 *   applied around the vanishing point. That is real perspective: near layers grow
 *   faster than far ones, which creates the parallax without any 3D library.
 * - The five areas follow one another along the same corridor (no stacked panels);
 *   Catering Corner was added as the fifth on 2026-12-04.
 * - At the end the corridor fades and the Fiesta market street rises into view under
 *   "All in One Place.": five storefronts side by side (MarketStreet, redesign 2026-12-04,
 *   replacing the earlier circular overhead map). Its shops are links to the Services page
 *   filtered by category (approved 2026-12-04); they work only once the street is in view.
 *   The walk itself stays display-only.
 *   Where the street is wider than the screen (phones, portrait tablets) it pans sideways
 *   with the scroll so every shop is seen at a readable size.
 * - After the hero the page scrolls normally. With "reduce motion" the final view is
 *   shown still, without the walk.
 *
 * Layers are plain image files in src/assets/hero/ (see scripts/hero-art.mjs) and can be
 * replaced by final illustrations drawn in the same 1600×900 frame.
 */

const FRAME_W = 1600
const FRAME_H = 900
const FOCAL = 220         // distance at which a layer is drawn at scale 1
const SPACING = 430       // distance between two areas
const CAMERA_START = -FOCAL * 1.6
const CAMERA_END = 4 * SPACING + 120 // five areas: decoration, sweets, gifts, photo, catering

const AREAS = [
  { key: 'decoration', gate: decorationGate, stalls: decorationStalls, near: decorationNear, hanging: decorationHanging },
  { key: 'sweets', gate: sweetsGate, stalls: sweetsStalls, near: sweetsNear, hanging: sweetsHanging, connector: connectorSweets },
  { key: 'gifts', gate: giftsGate, stalls: giftsStalls, near: giftsNear, hanging: giftsHanging, connector: connectorGifts },
  { key: 'photo', gate: photoGate, stalls: photoStalls, near: photoNear, hanging: photoHanging, connector: connectorPhoto },
  { key: 'catering', gate: cateringGate, stalls: cateringStalls, near: cateringNear, hanging: cateringHanging, connector: connectorCatering },
]

/* All corridor layers with their depth along the walk. */
function buildLayers() {
  const layers = []
  for (let z = -200; z <= CAMERA_END + 900; z += 80) layers.push({ id: `floor-${z}`, src: floorLine, z })
  AREAS.forEach((area, i) => {
    const z0 = i * SPACING
    if (area.connector) layers.push({ id: `${area.key}-connector`, src: area.connector, z: z0 - 150 })
    layers.push({ id: `${area.key}-gate`, src: area.gate, z: z0, sign: area.key })
    layers.push({ id: `${area.key}-near`, src: area.near, z: z0 + 60 })
    layers.push({ id: `${area.key}-hanging`, src: area.hanging, z: z0 + 130 })
    layers.push({ id: `${area.key}-stalls`, src: area.stalls, z: z0 + 190 })
  })
  return layers
}
const LAYERS = buildLayers()

const clamp = (v, a = 0, b = 1) => Math.min(b, Math.max(a, v))
const range = (p, a, b) => clamp((p - a) / (b - a))
const ease = (t) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2)

export default function ImmersiveHero() {
  const { t } = useI18n()
  const sectionRef = useRef(null)
  const frameRef = useRef(null)
  const layerRefs = useRef({})
  const corridorRef = useRef(null)
  const streetRef = useRef(null)
  const streetOverflow = useRef(0)
  const welcomeRef = useRef(null)
  const taglineRef = useRef(null)
  const hintRef = useRef(null)
  const skipRef = useRef(null)
  const captionRefs = useRef([])
  // Night view of the market (2026-12-05): follows the device's dark mode, no button (removed at the owner's request).
  const [night, setNight] = useState(() => window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false)
  const [reduced, setReduced] = useState(() => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false)
  // The street's shop links work only once the street is fully in view (never while it is hidden during the walk).
  const [streetActive, setStreetActive] = useState(false)
  const streetActiveRef = useRef(false)

  useEffect(() => {
    const query = window.matchMedia?.('(prefers-color-scheme: dark)')
    if (!query) return undefined
    const onChange = () => setNight(query.matches)
    query.addEventListener('change', onChange)
    return () => query.removeEventListener('change', onChange)
  }, [])

  useEffect(() => {
    const query = window.matchMedia?.('(prefers-reduced-motion: reduce)')
    if (!query) return undefined
    const onChange = () => setReduced(query.matches)
    query.addEventListener('change', onChange)
    return () => query.removeEventListener('change', onChange)
  }, [])

  // Coming back to the homepage during the same visit: open at the end of the hero (before the first paint),
  // so the walk is not replayed. The router marks the hero as seen when the visitor leaves the homepage (App.jsx).
  useLayoutEffect(() => {
    if (!heroMemory.seen || reduced) return
    const section = sectionRef.current
    if (!section) return
    const end = section.getBoundingClientRect().top + window.scrollY + section.offsetHeight - window.innerHeight
    window.scrollTo({ top: Math.max(0, end), behavior: 'instant' })
    // Only when the homepage opens.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [])

  useEffect(() => {
    if (reduced) return undefined
    let frame = 0
    let lastP = -1

    // Fit the 1600×900 frame to the stage: cover on wide screens; on tall phones keep the stalls in view.
    const fit = () => {
      const stage = frameRef.current?.parentElement
      if (!stage) return
      const { width, height } = stage.getBoundingClientRect()
      const portrait = height > width
      const k = portrait ? (width / FRAME_W) * 1.6 : Math.max(width / FRAME_W, height / FRAME_H)
      frameRef.current.style.setProperty('--k', k.toFixed(4))
      // How far the street is wider than the screen (it then pans with the scroll).
      const street = streetRef.current
      const margin = street ? parseFloat(getComputedStyle(street).marginLeft) || 0 : 0
      streetOverflow.current = street ? Math.max(0, street.offsetWidth + 2 * margin - street.parentElement.clientWidth) : 0
      lastP = -1
    }

    const render = () => {
      frame = 0
      const section = sectionRef.current
      if (!section) return
      const rect = section.getBoundingClientRect()
      const travel = rect.height - window.innerHeight
      const p = clamp(-rect.top / (travel || 1))
      if (Math.abs(p - lastP) < 0.0005) return
      lastP = p

      // Camera: short pause on the welcome, then the walk, then the rise.
      const walk = ease(range(p, 0.05, 0.78))
      const camera = CAMERA_START + (CAMERA_END - CAMERA_START) * walk

      for (const layer of LAYERS) {
        const el = layerRefs.current[layer.id]
        if (!el) continue
        const distance = layer.z - camera
        if (distance < FOCAL * 0.2) {
          el.style.visibility = 'hidden'
          continue
        }
        const s = FOCAL / distance
        const opacity = clamp((s - 0.05) / 0.17) * (1 - range(s, 2.3, 4.6))
        if (opacity <= 0.001) {
          el.style.visibility = 'hidden'
          continue
        }
        el.style.visibility = 'visible'
        el.style.opacity = opacity.toFixed(3)
        el.style.transform = `scale(${s.toFixed(4)})`
      }

      // Area captions: the one whose gate the visitor is walking through.
      AREAS.forEach((area, i) => {
        const el = captionRefs.current[i]
        if (!el) return
        const local = camera - (i * SPACING - FOCAL * 1.4)
        const visible = range(local, 0, 50) * (1 - range(local, SPACING - 30, SPACING + 10)) * (1 - range(p, 0.74, 0.8))
        el.style.opacity = visible.toFixed(3)
        el.style.transform = `translateY(${((1 - visible) * 14).toFixed(1)}px)`
      })

      // Rise: the corridor fades away while the market street comes up into view.
      const rise = ease(range(p, 0.74, 0.92))
      corridorRef.current.style.opacity = (1 - range(p, 0.76, 0.87)).toFixed(3)
      corridorRef.current.style.transform = `translateY(${(rise * 18).toFixed(2)}%) scale(${(1 + rise * 0.12).toFixed(3)})`
      // On narrow screens the street then pans from its first shop to its last (right to left in Arabic).
      const pan = ease(range(p, 0.86, 0.995))
      const rtl = document.documentElement.dir === 'rtl'
      // English: starts at the left end (first shop) and moves left. Arabic: the drawing is mirrored,
      // so it starts at the right end (first shop) and moves right.
      const panX = -streetOverflow.current * (rtl ? 1 - pan : pan)
      const streetOpacity = range(p, 0.76, 0.88)
      streetRef.current.style.opacity = streetOpacity.toFixed(3)
      const isActive = streetOpacity >= 0.95
      if (isActive !== streetActiveRef.current) {
        streetActiveRef.current = isActive
        setStreetActive(isActive)
      }
      streetRef.current.style.transform = `translate3d(${panX.toFixed(1)}px, ${((1 - rise) * 26).toFixed(2)}%, 0) scale(${(1.12 - rise * 0.12).toFixed(3)})`

      welcomeRef.current.style.opacity = (1 - range(p, 0.04, 0.12)).toFixed(3)
      welcomeRef.current.style.transform = `translateY(${(-range(p, 0.04, 0.12) * 24).toFixed(1)}px)`
      hintRef.current.style.opacity = (1 - range(p, 0.01, 0.05)).toFixed(3)
      // "Skip intro" is not needed once the street is in view (and would cover its last shop).
      const skipOpacity = 1 - range(p, 0.84, 0.9)
      skipRef.current.style.opacity = skipOpacity.toFixed(3)
      skipRef.current.style.visibility = skipOpacity <= 0.001 ? 'hidden' : 'visible'
      taglineRef.current.style.opacity = range(p, 0.88, 0.97).toFixed(3)
      taglineRef.current.style.transform = `translateY(${((1 - range(p, 0.88, 0.97)) * 20).toFixed(1)}px)`
    }

    const request = () => {
      if (!frame) frame = requestAnimationFrame(render)
    }
    const onResize = () => {
      fit()
      request()
    }

    fit()
    render()
    window.addEventListener('scroll', request, { passive: true })
    window.addEventListener('resize', onResize)
    return () => {
      window.removeEventListener('scroll', request)
      window.removeEventListener('resize', onResize)
      cancelAnimationFrame(frame)
    }
  }, [reduced])

  // Skip to the first section after the hero.
  const skip = () => {
    const section = sectionRef.current
    if (!section) return
    const top = section.getBoundingClientRect().bottom + window.scrollY - (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--fx-header-h')) || 0)
    window.scrollTo({ top, behavior: reduced ? 'auto' : 'smooth' })
  }

  const areaNames = AREAS.map((a) => t(`hero.areas.${a.key}.name`))

  return (
    <section ref={sectionRef} className={`fx-hero${reduced ? ' fx-hero--still' : ''}${night ? ' fx-hero--night' : ''}`} aria-labelledby="fx-hero-title">
      <div className="fx-hero__stage">
        {/* Corridor (first-person walk). Decorative: the same content is described in text below. */}
        <div ref={corridorRef} className="fx-hero__corridor" aria-hidden="true">
          <div ref={frameRef} className="fx-hero__frame">
            <img className="fx-hero__bg" src={corridorBg} alt="" draggable="false" />
            {[...LAYERS].sort((a, b) => b.z - a.z).map((layer) => (
              <div key={layer.id} ref={(el) => { layerRefs.current[layer.id] = el }} className="fx-hero__layer">
                <img src={layer.src} alt="" draggable="false" decoding="async" />
                {layer.sign && <span className="fx-hero__sign">{t(`hero.areas.${layer.sign}.name`)}</span>}
              </div>
            ))}
          </div>
          <div className="fx-hero__corridor-glow" />
        </div>

        {/* The Fiesta market street: five storefronts side by side; each opens the Services page filtered to its category. */}
        <div className="fx-hero__street-wrap">
          <div ref={streetRef} className="fx-hero__street">
            <MarketStreet className="fx-hero__street-art" active={reduced || streetActive} night={night} />
          </div>
        </div>

        <div ref={welcomeRef} className="fx-hero__welcome">
          <h1 id="fx-hero-title" className="fx-hero__title">{t('hero.welcome')}</h1>
        </div>

        <ol className="fx-hero__captions" aria-label={t('hero.areasLabel')}>
          {AREAS.map((area, i) => (
            <li key={area.key} ref={(el) => { captionRefs.current[i] = el }} className={`fx-hero__caption fx-hero__caption--${area.key}`}>
              <span className="fx-hero__caption-num">0{i + 1}</span>
              <strong>{areaNames[i]}</strong>
              <span>{t(`hero.areas.${area.key}.text`)}</span>
            </li>
          ))}
        </ol>

        <div ref={taglineRef} className="fx-hero__tagline">
          <p>{t('hero.tagline')}</p>
          {/* The site's name under the headline: the Fiesta logo, not a link (the header logo already goes home). */}
          <span className="fx-hero__brand"><Logo variant="header" to={null} /></span>
        </div>

        <div ref={hintRef} className="fx-hero__hint" aria-hidden="true">
          <span className="fx-hero__hint-line" />
          {t('hero.scrollHint')}
        </div>
        <button ref={skipRef} type="button" className="fx-btn fx-btn--ghost fx-btn--sm fx-hero__skip" onClick={skip}>
          {t('hero.skip')}
        </button>
      </div>
    </section>
  )
}
