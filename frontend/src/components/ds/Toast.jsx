import { createContext, useCallback, useContext, useMemo, useRef, useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { CloseIcon } from '../Icons.jsx'

/*
 * Short feedback messages after an action ("Added to your bag", "Saved to favorites").
 * Announced politely to screen readers; disappear on their own after a few seconds.
 *
 *   const toast = useToast()
 *   toast.show('Added to your bag', { action: { label: 'View bag', onClick } })
 *   toast.error('Something went wrong')
 */
const ToastContext = createContext(null)
const DURATION = 3800

export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([])
  const nextId = useRef(1)
  const { t } = useI18n()

  const dismiss = useCallback((id) => setToasts((list) => list.filter((item) => item.id !== id)), [])

  const push = useCallback((text, { tone = 'info', action } = {}) => {
    const id = nextId.current++
    setToasts((list) => [...list.slice(-2), { id, text, tone, action }]) // at most 3 on screen
    window.setTimeout(() => dismiss(id), DURATION)
    return id
  }, [dismiss])

  const api = useMemo(() => ({
    show: (text, options) => push(text, options),
    error: (text, options) => push(text, { ...options, tone: 'error' }),
    dismiss,
  }), [push, dismiss])

  return (
    <ToastContext.Provider value={api}>
      {children}
      <div className="fx-toasts" aria-live="polite" aria-atomic="false">
        {toasts.map((toast) => (
          <div key={toast.id} className={`fx-toast fx-toast--${toast.tone}`} role={toast.tone === 'error' ? 'alert' : 'status'}>
            <span className="fx-toast__dot" aria-hidden="true" />
            <span className="fx-toast__text">{toast.text}</span>
            {toast.action && (
              <button type="button" className="fx-toast__action" onClick={() => { toast.action.onClick(); dismiss(toast.id) }}>
                {toast.action.label}
              </button>
            )}
            <button type="button" className="fx-toast__close" aria-label={t('ds.dismiss')} onClick={() => dismiss(toast.id)}>
              <CloseIcon size={16} />
            </button>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  )
}

export function useToast() {
  return useContext(ToastContext)
}
