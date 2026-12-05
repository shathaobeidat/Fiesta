import { useCallback, useEffect, useId, useRef, useState } from 'react'

/*
 * Accessible menu button.
 *  - Click, Enter, Space or ArrowDown opens it; focus moves to the first item.
 *  - ArrowUp/ArrowDown/Home/End move between items; Escape closes and returns focus.
 *  - Clicking outside, pressing Tab, or choosing an item closes it.
 * `trigger` renders the button content; children are the items (use <MenuItem>).
 */
export function Dropdown({ trigger, label, triggerClassName = '', menuClassName = '', header, children }) {
  const [open, setOpen] = useState(false)
  const rootRef = useRef(null)
  const buttonRef = useRef(null)
  const menuRef = useRef(null)
  const menuId = useId()

  const items = () => Array.from(menuRef.current?.querySelectorAll('[role="menuitem"]') ?? [])

  const close = useCallback((returnFocus = false) => {
    setOpen(false)
    if (returnFocus) buttonRef.current?.focus()
  }, [])

  useEffect(() => {
    if (!open) return undefined
    items()[0]?.focus()
    const onDown = (e) => rootRef.current && !rootRef.current.contains(e.target) && close()
    document.addEventListener('mousedown', onDown)
    return () => document.removeEventListener('mousedown', onDown)
  }, [open, close])

  const onButtonKey = (e) => {
    if (['ArrowDown', 'Enter', ' '].includes(e.key)) {
      e.preventDefault()
      setOpen(true)
    }
  }

  const onMenuKey = (e) => {
    const list = items()
    const index = list.indexOf(document.activeElement)
    const move = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: list.length - 1 }[e.key]
    if (move !== undefined) {
      e.preventDefault()
      list[(move + list.length) % list.length]?.focus()
    } else if (e.key === 'Escape') {
      e.preventDefault()
      close(true)
    } else if (e.key === 'Tab') {
      close()
    }
  }

  return (
    <div className="fx-dropdown" ref={rootRef}>
      <button
        ref={buttonRef}
        type="button"
        className={triggerClassName}
        aria-haspopup="menu"
        aria-expanded={open}
        aria-controls={open ? menuId : undefined}
        aria-label={label}
        onClick={() => setOpen((o) => !o)}
        onKeyDown={onButtonKey}
      >
        {trigger}
      </button>
      {open && (
        // Choosing any item (link or button) closes the menu.
        <div id={menuId} ref={menuRef} role="menu" className={`fx-menu ${menuClassName}`} onKeyDown={onMenuKey} onClick={(e) => e.target.closest('[role="menuitem"]') && close()}>
          {header && <div className="fx-menu__head" role="presentation">{header}</div>}
          {children}
        </div>
      )}
    </div>
  )
}

/* One menu entry. Pass `as={Link}` + `to` for navigation, or `onClick` for an action. */
export function MenuItem({ as: Component = 'button', danger = false, className = '', children, ...rest }) {
  return (
    <Component
      role="menuitem"
      tabIndex={-1}
      className={`fx-menu__item${danger ? ' fx-menu__item--danger' : ''} ${className}`}
      {...(Component === 'button' ? { type: 'button' } : {})}
      {...rest}
    >
      {children}
    </Component>
  )
}

export function MenuSeparator() {
  return <hr className="fx-menu__sep" role="separator" />
}
