import { useCallback, useEffect, useState } from 'react'
import { api } from './api.js'

/** GET a URL and keep { data, loading, error }. Re-runs when the URL or params change. */
export function useApi(url, params) {
  const key = url ? `${url}?${new URLSearchParams(params ?? {}).toString()}` : null
  const [state, setState] = useState({ data: null, loading: !!url, error: null })
  const [tick, setTick] = useState(0)

  useEffect(() => {
    if (!key) return undefined
    let cancelled = false
    setState((s) => ({ ...s, loading: true, error: null }))
    api.get(url, { params })
      .then((res) => !cancelled && setState({ data: res.data, loading: false, error: null }))
      .catch((error) => !cancelled && setState({ data: null, loading: false, error }))
    return () => {
      cancelled = true
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [key, tick])

  const reload = useCallback(() => setTick((n) => n + 1), [])
  return { ...state, reload }
}
