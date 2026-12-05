import { useId } from 'react'

/*
 * Labelled form fields with hint and error text, wired for screen readers
 * (aria-describedby / aria-invalid). `as` = 'input' | 'textarea' | 'select'.
 */
export function Field({ label, hint, error, as = 'input', id, className = '', children, ...rest }) {
  const autoId = useId()
  const fieldId = id ?? autoId
  const hintId = hint ? `${fieldId}-hint` : undefined
  const errorId = error ? `${fieldId}-error` : undefined
  const describedBy = [hintId, errorId].filter(Boolean).join(' ') || undefined
  const Control = as

  return (
    <div className={`fx-field ${className}`}>
      {label && <label className="fx-field__label" htmlFor={fieldId}>{label}</label>}
      <Control
        id={fieldId}
        className="fx-input"
        aria-invalid={error ? true : undefined}
        aria-describedby={describedBy}
        {...rest}
      >
        {as === 'select' ? children : undefined}
      </Control>
      {hint && !error && <span id={hintId} className="fx-field__hint">{hint}</span>}
      {error && <span id={errorId} className="fx-field__error" role="alert">{error}</span>}
    </div>
  )
}
