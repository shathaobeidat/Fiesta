import { useEffect, useId, useRef } from 'react'
import { createPortal } from 'react-dom'
import { CloseIcon } from '../Icons.jsx'

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'

/*
 * Dialog shown above the page. `placement="drawer"` slides it in from the side
 * (used later for provider details in the AI Planner).
 *  - Focus moves into the dialog and stays there (Tab cycles); Escape or the overlay closes it.
 *  - Focus returns to the element that opened it; the page behind does not scroll.
 */
export function Modal({ open, onClose, title, placement = 'center', wide = false, closeLabel = 'Close', children }) {
  const dialogRef = useRef(null)
  const titleId = useId()
  // Latest onClose without re-running the effect (which would move focus) on every parent render.
  const closeRef = useRef(onClose)
  closeRef.current = onClose

  useEffect(() => {
    if (!open) return undefined
    const opener = document.activeElement
    const { overflow } = document.body.style
    document.body.style.overflow = 'hidden'

    const first = dialogRef.current?.querySelector(FOCUSABLE)
    ;(first ?? dialogRef.current)?.focus()

    const onKey = (e) => {
      if (e.key === 'Escape') {
        e.stopPropagation()
        closeRef.current()
      } else if (e.key === 'Tab') {
        const nodes = Array.from(dialogRef.current?.querySelectorAll(FOCUSABLE) ?? [])
        if (nodes.length === 0) return
        const [firstNode, lastNode] = [nodes[0], nodes[nodes.length - 1]]
        if (e.shiftKey && document.activeElement === firstNode) {
          e.preventDefault()
          lastNode.focus()
        } else if (!e.shiftKey && document.activeElement === lastNode) {
          e.preventDefault()
          firstNode.focus()
        }
      }
    }
    document.addEventListener('keydown', onKey)

    return () => {
      document.removeEventListener('keydown', onKey)
      document.body.style.overflow = overflow
      opener?.focus?.()
    }
  }, [open])

  if (!open) return null

  return createPortal(
    <div className={`fx-overlay${placement === 'drawer' ? ' fx-overlay--drawer' : ''}`} onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div
        ref={dialogRef}
        className={`fx-modal${wide ? ' fx-modal--wide' : ''}`}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
      >
        <div className="fx-modal__head">
          <h2 id={titleId} className="fx-modal__title">{title}</h2>
          <button type="button" className="fx-icon-btn" aria-label={closeLabel} onClick={onClose}>
            <CloseIcon />
          </button>
        </div>
        <div className="fx-modal__body">{children}</div>
      </div>
    </div>,
    document.body,
  )
}
