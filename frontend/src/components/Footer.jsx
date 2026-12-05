import { Link } from 'react-router-dom'
import { Logo } from './ds/Logo.jsx'
import { useI18n } from '../i18n/I18nContext.jsx'
import './Footer.css'

/*
 * Footer (redesign 2026-12-04): a wide blush-pink footer in four columns —
 * brand, Explore Fiesta, My account, Follow us — with the copyright line below.
 * Decisions: no support pages yet (the account column stays), social icons are shown without
 * links until Fiesta has real accounts, and there is no newsletter for now.
 */

const SOCIAL = [
  {
    name: 'Instagram',
    icon: <><rect x="3.5" y="3.5" width="17" height="17" rx="5" /><circle cx="12" cy="12" r="4" /><circle cx="17.3" cy="6.7" r="1" fill="currentColor" stroke="none" /></>,
  },
  {
    name: 'Facebook',
    icon: <path d="M14.5 8.5H16V5.6c-.3 0-1.2-.1-2.3-.1-2.3 0-3.8 1.4-3.8 3.9V12H7.4v3.2h2.5V21h3.1v-5.8h2.5l.4-3.2H13v-2.2c0-.9.3-1.3 1.5-1.3Z" />,
  },
  {
    name: 'TikTok',
    icon: <path d="M15.6 3.5c.4 2.2 1.7 3.6 3.9 3.8v3a7 7 0 0 1-3.9-1.2v6.1a5.6 5.6 0 1 1-5.6-5.6c.3 0 .6 0 .9.1v3.1a2.6 2.6 0 1 0 1.7 2.4V3.5h3Z" />,
  },
]

export default function Footer() {
  const { t } = useI18n()
  const year = new Date().getFullYear()

  return (
    <footer className="site-footer">
      <div className="container footer-grid">
        <div className="footer-brand">
          <Logo variant="header" label="Fiesta — Events & Celebrations" />
          <p>{t('footer.about')}</p>
        </div>

        <nav className="footer-col" aria-labelledby="footer-explore">
          <h2 id="footer-explore" className="footer-title">{t('footer.explore')}</h2>
          <Link to="/">{t('nav.home')}</Link>
          <Link to="/services">{t('nav.services')}</Link>
          <Link to="/packages">{t('nav.packages')}</Link>
          <Link to="/planner">{t('nav.planner')}</Link>
        </nav>

        <nav className="footer-col" aria-labelledby="footer-account">
          <h2 id="footer-account" className="footer-title">{t('footer.account')}</h2>
          <Link to="/purchases">{t('nav.purchases')}</Link>
          <Link to="/favorites">{t('nav.myFavorites')}</Link>
          <Link to="/profile">{t('nav.profile')}</Link>
        </nav>

        <div className="footer-col">
          <h2 className="footer-title">{t('footer.follow')}</h2>
          {/* Display only until Fiesta has real accounts (approved): no links yet. */}
          <ul className="footer-social">
            {SOCIAL.map((s) => (
              <li key={s.name}>
                <span className="footer-social__icon" role="img" aria-label={s.name} title={t('footer.socialSoon')}>
                  <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinejoin="round">{s.icon}</svg>
                </span>
              </li>
            ))}
          </ul>
          <p className="footer-note">{t('footer.socialSoon')}</p>
        </div>
      </div>

      <div className="container footer-bottom">
        <span>© {year} Fiesta. {t('footer.rights')}</span>
        <span>{t('footer.payments')}</span>
      </div>
    </footer>
  )
}
