import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import en from './en.js'
import ar from './ar.js'

/*
 * Two languages without an extra library: one dictionary per language,
 * t('section.key', { n: 3 }) reads a text, pick(obj, 'name') chooses name / name_ar
 * from API data. Arabic switches the whole page to right-to-left.
 */
const dictionaries = { en, ar }
const I18nContext = createContext(null)

function readSavedLang() {
  try {
    return localStorage.getItem('fiesta.lang') === 'ar' ? 'ar' : 'en'
  } catch {
    return 'en'
  }
}

export function I18nProvider({ children }) {
  const [lang, setLang] = useState(readSavedLang)

  useEffect(() => {
    document.documentElement.lang = lang
    document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr'
    try {
      localStorage.setItem('fiesta.lang', lang)
    } catch {
      /* private mode: language just isn't remembered */
    }
  }, [lang])

  const t = useCallback(
    (key, vars = {}) => {
      const value = key.split('.').reduce((node, part) => node?.[part], dictionaries[lang])
      const fallback = key.split('.').reduce((node, part) => node?.[part], dictionaries.en)
      const text = value ?? fallback ?? key
      if (typeof text !== 'string') return text
      return text.replace(/\{(\w+)\}/g, (_, name) => (vars[name] ?? `{${name}}`))
    },
    [lang],
  )

  const pick = useCallback(
    (obj, field = 'name') => {
      if (!obj) return ''
      return (lang === 'ar' && obj[`${field}_ar`]) || obj[field] || ''
    },
    [lang],
  )

  const value = useMemo(
    () => ({ lang, dir: lang === 'ar' ? 'rtl' : 'ltr', t, pick, toggle: () => setLang((l) => (l === 'ar' ? 'en' : 'ar')) }),
    [lang, t, pick],
  )

  return <I18nContext.Provider value={value}>{children}</I18nContext.Provider>
}

export function useI18n() {
  return useContext(I18nContext)
}
