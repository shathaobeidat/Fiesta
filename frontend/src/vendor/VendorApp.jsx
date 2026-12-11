import { useEffect, useState } from 'react'
import { Link, Navigate, NavLink, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { Button } from '../components/ds/Button.jsx'
import { StateBlock } from '../components/ds/Display.jsx'
import { ArrowIcon, GlobeIcon, MenuIcon } from '../components/Icons.jsx'
import { Logo } from '../components/ds/Logo.jsx'
import { VendorDataProvider } from './vendorUi.jsx'
import Overview from './pages/Overview.jsx'
import Bookings from './pages/Bookings.jsx'
import BookingDetail from './pages/BookingDetail.jsx'
import Services from './pages/Services.jsx'
import ServiceEditor from './pages/ServiceEditor.jsx'
import Availability from './pages/Availability.jsx'
import Earnings from './pages/Earnings.jsx'
import Profile from './pages/Profile.jsx'
import Account from './pages/Account.jsx'
import './vendor.css'

/*
 * Provider workspace (2026-12-08): approved providers manage bookings, services, availability,
 * earnings and their public business profile. Every number and action comes from /api/vendor/*,
 * which only ever reads the signed-in provider's own records.
 * Like the admin, it has its own layout (no site header or footer); the sidebar links back to
 * the public website and holds the language switch and sign-out.
 */
const NAV = [
  { to: '/vendor', key: 'overview', end: true },
  { to: '/vendor/bookings', key: 'bookings' },
  { to: '/vendor/services', key: 'services' },
  { to: '/vendor/availability', key: 'availability' },
  { to: '/vendor/earnings', key: 'earnings' },
  { to: '/vendor/profile', key: 'profile' },
]

function Shell() {
  const { t, toggle } = useI18n()
  const { user, logout } = useSession()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const [menuOpen, setMenuOpen] = useState(false)
  useEffect(() => {
    setMenuOpen(false)
    window.scrollTo({ top: 0, behavior: 'instant' }) // each page opens at its top
  }, [pathname])

  const signOut = async () => {
    await logout()
    navigate('/login', { replace: true })
  }
  const initials = user?.name?.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase()

  return (
    <div className="vx">
      <a href="#vx-main" className="skip-link">{t('vendor.nav.skip')}</a>
      <aside className="vx-side">
        <div className="vx-side__top">
          <Logo variant="header" to="/vendor" label={t('vendor.nav.overview')} />
          <p className="vx-side__brand">{t('vendor.brand')}</p>
        </div>
        <button
          type="button"
          className="vx-side__toggle"
          aria-expanded={menuOpen}
          aria-controls="vx-nav"
          onClick={() => setMenuOpen((o) => !o)}
        >
          <MenuIcon size={20} /> {t('vendor.nav.menu')}
        </button>
        <nav id="vx-nav" className={`vx-nav${menuOpen ? ' is-open' : ''}`} aria-label={t('vendor.nav.label')}>
          {NAV.map((item) => (
            <NavLink key={item.key} to={item.to} end={item.end} className="vx-nav__link">
              {t(`vendor.nav.${item.key}`)}
            </NavLink>
          ))}
          <div className="vx-side__foot">
            <Link to="/" className="vx-nav__link vx-nav__link--site">
              {t('vendor.nav.site')} <span className="vx-flip" aria-hidden="true"><ArrowIcon size={16} /></span>
            </Link>
            <button type="button" className="vx-nav__link vx-nav__btn" onClick={toggle} lang={t('nav.languageCode')}>
              <GlobeIcon /> {t('vendor.nav.language')}
            </button>
            {/* The name and picture open the provider's personal profile (not the business one). */}
            <NavLink to="/vendor/account" className="vx-account" aria-label={t('vendor.account.open', { name: user?.name ?? '' })}>
              <span className="vx-account__avatar" aria-hidden="true">
                {user?.avatar_url ? <img src={user.avatar_url} alt="" /> : initials}
              </span>
              <span className="vx-account__name">{user?.name}</span>
            </NavLink>
            <button type="button" className="vx-nav__link vx-nav__btn" onClick={signOut}>{t('vendor.nav.logout')}</button>
          </div>
        </nav>
      </aside>
      <main id="vx-main" className="vx-main" tabIndex={-1}>
        <Routes>
          <Route index element={<Overview />} />
          <Route path="bookings" element={<Bookings />} />
          <Route path="bookings/:id" element={<BookingDetail />} />
          <Route path="services" element={<Services />} />
          <Route path="services/new" element={<ServiceEditor />} />
          <Route path="services/:id" element={<ServiceEditor />} />
          <Route path="availability" element={<Availability />} />
          <Route path="earnings" element={<Earnings />} />
          <Route path="profile" element={<Profile />} />
          <Route path="account" element={<Account />} />
          <Route path="*" element={<Navigate to="/vendor" replace />} />
        </Routes>
      </main>
    </div>
  )
}

export default function VendorApp() {
  const { t } = useI18n()
  const { user, ready } = useSession()
  const location = useLocation()

  // Wait for the session before asking for private data.
  if (!ready) return <div className="vx-wait" aria-busy="true" />
  if (!user) return <Navigate to="/login" replace state={{ from: location.pathname + location.search }} />
  if (user.role !== 'vendor') {
    return (
      <div className="fx-container vx-gate">
        <StateBlock icon="!" title={t('vendor.gate.title')} text={t('vendor.gate.text')} action={<Button to="/" variant="ghost">{t('vendor.gate.home')}</Button>} />
      </div>
    )
  }

  return (
    <VendorDataProvider>
      <Shell />
    </VendorDataProvider>
  )
}
