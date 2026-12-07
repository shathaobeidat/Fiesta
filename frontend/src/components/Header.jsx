import { useEffect, useState } from 'react'
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { BagIcon, ChevronIcon, GlobeIcon, HeartIcon, MenuIcon, SparkleIcon, UserIcon } from './Icons.jsx'
import { IconButton } from './ds/Button.jsx'
import { Dropdown, MenuItem, MenuSeparator } from './ds/Dropdown.jsx'
import { Logo } from './ds/Logo.jsx'
import { Modal } from './ds/Modal.jsx'
import './Header.css'

/*
 * Customer header (approved spec). Same layout before and after login:
 *   left: logo · center: Home, Services, Packages, AI Planner
 *   right: favorites, bag, language, then Login menu (Login, Create Account)
 *          or Profile menu (My Profile, My Purchases, Account Settings, Logout).
 * No notifications. On small screens the navigation moves into a side drawer.
 */
export default function Header() {
  const { t, toggle } = useI18n()
  const { user, cartCount, favoritesCount, logout } = useSession()
  const isVendor = user?.role === 'vendor' // providers: no favorites or bag, a link to their dashboard
  const [menuOpen, setMenuOpen] = useState(false)
  const [scrolled, setScrolled] = useState(false)
  const location = useLocation()
  const navigate = useNavigate()

  useEffect(() => setMenuOpen(false), [location.pathname])

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 8)
    onScroll()
    window.addEventListener('scroll', onScroll, { passive: true })
    return () => window.removeEventListener('scroll', onScroll)
  }, [])

  const links = [
    { to: '/', label: t('nav.home'), end: true },
    { to: '/services', label: t('nav.services') },
    { to: '/packages', label: t('nav.packages') },
    { to: '/planner', label: t('nav.planner'), icon: <SparkleIcon size={15} /> },
  ]

  const onLogout = async () => {
    await logout()
    navigate('/')
  }

  const firstName = user?.name?.split(' ')[0]
  const initials = user?.name?.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase()

  const navLinks = (className) => links.map((l) => (
    <NavLink key={l.to} to={l.to} end={l.end} className={className}>{l.icon && <span className="fx-header__spark">{l.icon}</span>}{l.label}</NavLink>
  ))

  return (
    <header className={`fx-header${scrolled ? ' is-scrolled' : ''}`}>
      <div className="fx-container fx-header__inner">
        <div className="fx-header__start">
          <Logo variant="header" label={t('nav.homeLink')} />
        </div>

        <nav className="fx-header__nav" aria-label={t('nav.main')}>
          {navLinks('fx-header__link')}
        </nav>

        <div className="fx-header__actions">
          {!isVendor && <IconButton to="/favorites" label={t('nav.favorites')} count={user ? favoritesCount : 0}>
            <HeartIcon size={24} />
          </IconButton>}
          {!isVendor && <IconButton to="/bag" label={t('nav.bag')} count={user ? cartCount : 0}>
            <BagIcon size={24} />
          </IconButton>}
          <button type="button" className="fx-icon-btn fx-header__lang" onClick={toggle} aria-label={t('nav.languageLabel')}>
            <GlobeIcon />
            <span className="fx-header__lang-text" lang={t('nav.languageCode')}>{t('nav.language')}</span>
          </button>

          {user ? (
            <Dropdown
              label={t('nav.profileMenu')}
              triggerClassName="fx-header__account fx-header__account--user"
              trigger={(
                <>
                  <span className="fx-header__avatar" aria-hidden="true">{initials}</span>
                  <span className="fx-header__account-text">{firstName}</span>
                  <ChevronIcon size={16} />
                </>
              )}
              header={<><strong>{user.name}</strong><span>{user.email}</span></>}
            >
              {isVendor ? (
                <MenuItem as={Link} to="/vendor">{t('nav.vendor')}</MenuItem>
              ) : (
                <>
                  <MenuItem as={Link} to="/profile">{t('nav.profile')}</MenuItem>
                  <MenuItem as={Link} to="/purchases">{t('nav.purchases')}</MenuItem>
                  <MenuItem as={Link} to="/settings">{t('nav.settings')}</MenuItem>
                </>
              )}
              <MenuSeparator />
              <MenuItem danger onClick={onLogout}>{t('nav.logout')}</MenuItem>
            </Dropdown>
          ) : (
            <Dropdown
              label={t('nav.loginMenu')}
              triggerClassName="fx-header__account"
              trigger={(
                <>
                  <UserIcon />
                  <span className="fx-header__account-text">{t('nav.login')}</span>
                  <ChevronIcon size={16} />
                </>
              )}
            >
              <MenuItem as={Link} to="/login" state={{ from: location.pathname }}>{t('nav.login')}</MenuItem>
              <MenuItem as={Link} to="/register">{t('nav.register')}</MenuItem>
            </Dropdown>
          )}

          <button
            type="button"
            className="fx-icon-btn fx-header__menu-btn"
            aria-label={t('nav.menu')}
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen(true)}
          >
            <MenuIcon />
          </button>
        </div>
      </div>

      <Modal open={menuOpen} onClose={() => setMenuOpen(false)} title={t('nav.menu')} placement="drawer" closeLabel={t('nav.close')}>
        <nav className="fx-header__drawer-nav" aria-label={t('nav.main')}>
          {navLinks('fx-header__drawer-link')}
        </nav>
      </Modal>
    </header>
  )
}
