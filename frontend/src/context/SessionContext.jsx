import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react'
import { api } from '../lib/api.js'

/*
 * The signed-in customer, the bag count and the favorite ids, shared by every page.
 * The server is the source of truth: this only mirrors what /api/auth/me returns.
 */
const SessionContext = createContext(null)

export function SessionProvider({ children }) {
  const [user, setUser] = useState(null)
  const [ready, setReady] = useState(false)
  const [cartCount, setCartCount] = useState(0)
  const [favorites, setFavorites] = useState({ service: new Set(), package: new Set(), vendor: new Set() })

  const loadFavorites = useCallback(async () => {
    try {
      const { data } = await api.get('/me/favorites')
      setFavorites({ service: new Set(data.meta.service_ids), package: new Set(data.meta.package_ids), vendor: new Set(data.meta.vendor_ids ?? []) })
    } catch {
      setFavorites({ service: new Set(), package: new Set(), vendor: new Set() })
    }
  }, [])

  const refresh = useCallback(async () => {
    try {
      const { data } = await api.get('/auth/me')
      setUser(data.data)
      setCartCount(data.meta.cart_count)
      // Favorites belong to customers; providers have none (the endpoint refuses them).
      if (data.data.role === 'customer') await loadFavorites()
      else setFavorites({ service: new Set(), package: new Set(), vendor: new Set() })
    } catch {
      setUser(null)
      setCartCount(0)
      setFavorites({ service: new Set(), package: new Set(), vendor: new Set() })
    } finally {
      setReady(true)
    }
  }, [loadFavorites])

  useEffect(() => {
    refresh()
  }, [refresh])

  // Returns the signed-in account, so the login page can send a provider to the vendor dashboard.
  const login = useCallback(async (payload) => {
    const { data } = await api.post('/auth/login', payload)
    await refresh()
    return data.data
  }, [refresh])

  const register = useCallback(async (payload) => {
    await api.post('/auth/register', payload)
    await refresh()
  }, [refresh])

  const logout = useCallback(async () => {
    try {
      await api.post('/auth/logout')
    } finally {
      setUser(null)
      setCartCount(0)
      setFavorites({ service: new Set(), package: new Set(), vendor: new Set() })
    }
  }, [])

  const toggleFavorite = useCallback(async (type, id) => {
    const { data } = await api.post('/me/favorites/toggle', { type, id })
    setFavorites((prev) => {
      const next = { service: new Set(prev.service), package: new Set(prev.package), vendor: new Set(prev.vendor) }
      data.data.favorited ? next[type].add(id) : next[type].delete(id)
      return next
    })
    return data.data.favorited
  }, [])

  const value = useMemo(
    () => ({
      user, ready, cartCount, setCartCount, favorites,
      favoritesCount: favorites.service.size + favorites.package.size + favorites.vendor.size,
      isFavorite: (type, id) => favorites[type].has(id),
      refresh, login, register, logout, toggleFavorite,
    }),
    [user, ready, cartCount, favorites, refresh, login, register, logout, toggleFavorite],
  )

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>
}

export function useSession() {
  return useContext(SessionContext)
}
