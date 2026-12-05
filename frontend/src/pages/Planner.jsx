import { useEffect, useRef, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api, readError } from '../lib/api.js'
import { useToast } from '../components/ds/Toast.jsx'
import PlannerLanding from '../components/planner/PlannerLanding.jsx'
import PlannerReview from '../components/planner/PlannerReview.jsx'
import PlannerResults from '../components/planner/PlannerResults.jsx'
import '../components/planner/planner.css'

/*
 * AI Event Planner (approved spec 9.x):
 *   1. input   — the customer describes the celebration in one message
 *   2. review  — the extracted requirements, editable, with short questions for what is missing
 *   3. results — three packages (Basic / Medium / Premium) to open, customise, compare and add to the bag
 *
 * Everything lives in this page's state: leaving the planner and coming back starts a new
 * experience (9.19). The bag and favorites are stored in the account, so they stay.
 * The only exception: the text is kept across the log-in step, so the customer doesn't retype it.
 */
const DRAFT_KEY = 'fiesta.planner.draft'

const EMPTY_FILTERS = {
  event_type: null, guest_count: null, budget: null, event_date: null, event_time: null, event_end_time: null,
  delivery_area: null, event_address: null, categories: [], requirements: [], theme: null,
}

/* Requirements that shape the packages (the address only matters for the bag). */
const signature = (f) => JSON.stringify({ ...f, event_address: null })

function readDraft() {
  try {
    const draft = sessionStorage.getItem(DRAFT_KEY)
    sessionStorage.removeItem(DRAFT_KEY)
    return draft
  } catch {
    return null
  }
}

export default function Planner() {
  const { t, lang } = useI18n()
  const { user, ready } = useSession()
  const toast = useToast()
  const navigate = useNavigate()
  const location = useLocation()

  const [stage, setStage] = useState('input')
  const [text, setText] = useState(() => location.state?.prompt ?? '')
  const [analysis, setAnalysis] = useState({ source: 'ai', questions: [] })
  const [prompt, setPrompt] = useState('')
  const [filters, setFilters] = useState(EMPTY_FILTERS)
  const [results, setResults] = useState(null)
  const [generation, setGeneration] = useState(0)
  const [address, setAddress] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [fieldErrors, setFieldErrors] = useState({})
  // Step 2 keeps the description and the details in sync (redesign 2026-12-05):
  // fields the customer changed by hand are never overwritten; a different value found in the text is offered instead.
  const [touched, setTouched] = useState({})
  const [suggestions, setSuggestions] = useState({})
  const [extraction, setExtraction] = useState({ state: 'idle', message: null })
  const touchedRef = useRef(touched)
  touchedRef.current = touched
  const extractedText = useRef('')

  // Back from logging in: restore the text the customer had written.
  useEffect(() => {
    if (!ready || !user) return
    const draft = readDraft()
    if (draft) setText(draft)
  }, [ready, user])

  // The address typed in the requirements also fills the bag step (it does not change the packages).
  useEffect(() => {
    if (filters.event_address) setAddress(filters.event_address)
  }, [filters.event_address])

  // Each stage starts at the top of the page.
  useEffect(() => {
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }, [stage])

  const analyze = async () => {
    const value = text.trim()
    if (value.length < 5) {
      setError(t('planner.tooShort'))
      return
    }
    if (!user) {
      try { sessionStorage.setItem(DRAFT_KEY, value) } catch { /* private mode: the text just isn't kept */ }
      toast.show(t('planner.loginNeeded'))
      navigate('/login', { state: { from: '/planner' } })
      return
    }

    setBusy(true)
    setError(null)
    try {
      const { data } = await api.post('/planner/analyze', { text: value, lang })
      setPrompt(value)
      setAnalysis({ source: data.data.source, questions: data.data.questions })
      setFilters({ ...EMPTY_FILTERS, ...data.data.filters })
      setFieldErrors({})
      setTouched({})
      setSuggestions({})
      extractedText.current = value
      setExtraction({ state: 'done', message: null })
      setStage('review')
    } catch (e) {
      setError(readError(e, t('planner.error')).message)
    } finally {
      setBusy(false)
    }
  }

  /*
   * Step 2: read the edited description again (same endpoint as step 1) and update the details.
   * Untouched fields follow the text (a value removed from the text empties the field); fields the
   * customer edited keep their value, and a different value from the text becomes a suggestion.
   */
  const reextract = async (raw) => {
    const value = raw.trim()
    if (value.length < 5 || value === extractedText.current) return
    extractedText.current = value
    setExtraction({ state: 'busy', message: null })
    try {
      const { data } = await api.post('/planner/analyze', { text: value, lang })
      const found = { ...EMPTY_FILTERS, ...data.data.filters }
      const edited = touchedRef.current
      const same = (a, b) => JSON.stringify(a ?? null) === JSON.stringify(b ?? null)
      const empty = (v) => v === null || v === undefined || v === '' || (Array.isArray(v) && v.length === 0)
      setFilters((current) => {
        const next = { ...current }
        const offers = {}
        for (const key of Object.keys(EMPTY_FILTERS)) {
          if (key === 'requirements') continue // follows the services below
          if (key === 'event_address') { next.event_address = current.event_address || found.event_address; continue } // asked in the bag, not on this screen
          if (edited[key]) {
            if (!empty(found[key]) && !same(found[key], current[key])) offers[key] = found[key]
          } else {
            next[key] = found[key]
            if (key === 'categories' && !edited.requirements) next.requirements = found.requirements
          }
        }
        setSuggestions(offers)
        return next
      })
      setPrompt(value)
      setAnalysis({ source: data.data.source, questions: data.data.questions })
      setExtraction({ state: 'done', message: null })
    } catch (e) {
      extractedText.current = '' // let the next pause try again
      setExtraction({ state: 'error', message: readError(e, t('planner.error')).message })
    }
  }

  const touch = (field) => {
    setTouched((s) => ({ ...s, [field]: true }))
    setSuggestions((s) => {
      if (!(field in s)) return s
      const next = { ...s }
      delete next[field]
      return next
    })
  }

  const applySuggestion = (field) => {
    setFilters((f) => ({ ...f, [field]: suggestions[field], ...(field === 'categories' ? { requirements: f.requirements.filter((r) => suggestions.categories.includes(r.category)) } : {}) }))
    setSuggestions((s) => {
      const next = { ...s }
      delete next[field]
      return next
    })
  }

  const generate = async () => {
    setBusy(true)
    setFieldErrors({})
    try {
      const { data } = await api.post('/planner/generate', { filters, lang })
      setResults({ ...data.data, filters })
      setGeneration((g) => g + 1) // a new set of boxes: previous customisations are replaced
      setAddress((a) => a || filters.event_address || '')
      setStage('results')
    } catch (e) {
      const { message, fields } = readError(e, t('planner.error'))
      setFieldErrors(fields)
      toast.error(message)
    } finally {
      setBusy(false)
    }
  }

  const startOver = () => {
    setStage('input')
    setResults(null)
    setFilters(EMPTY_FILTERS)
    setText('')
    setAddress('')
  }

  // Spec 9.20: new packages only after the request or the requirements changed.
  const changed = !results || signature(filters) !== signature(results.filters)

  return (
    <div className="pl-page">
      {stage === 'input' && <PlannerLanding text={text} setText={(v) => { setText(v); setError(null) }} onSubmit={analyze} busy={busy} error={error} />}
      {stage === 'review' && (
        <PlannerReview
          text={text}
          setText={setText}
          extraction={extraction}
          onExtract={reextract}
          suggestions={suggestions}
          onUseSuggestion={applySuggestion}
          onTouch={touch}
          source={analysis.source}
          questions={analysis.questions}
          filters={filters}
          setFilters={setFilters}
          errors={fieldErrors}
          onGenerate={generate}
          busy={busy}
          hasResults={!!results}
          changed={changed}
          onBackToResults={() => setStage('results')}
        />
      )}
      {/* Kept mounted while the customer edits the requirements, so customised boxes are not lost. */}
      {results && (
        <div hidden={stage !== 'results'}>
        <PlannerResults
          key={generation}
          results={results}
          prompt={prompt}
          address={address}
          setAddress={setAddress}
          onEditRequirements={() => setStage('review')}
          onStartOver={startOver}
        />
        </div>
      )}
    </div>
  )
}
