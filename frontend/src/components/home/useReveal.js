import { useEffect, useRef } from 'react'

/*
 * Adds "is-visible" to an element the first time it scrolls into view
 * (used for the gentle fade-up of homepage sections). With "reduce motion"
 * the CSS shows everything immediately, so nothing depends on this running.
 */
export function useReveal() {
  const ref = useRef(null)

  useEffect(() => {
    const el = ref.current
    if (!el) return undefined
    if (!('IntersectionObserver' in window)) {
      el.classList.add('is-visible')
      return undefined
    }
    const observer = new IntersectionObserver(([entry]) => {
      if (entry.isIntersecting) {
        el.classList.add('is-visible')
        observer.disconnect()
      }
    }, { threshold: 0.15 })
    observer.observe(el)
    return () => observer.disconnect()
  }, [])

  return ref
}
