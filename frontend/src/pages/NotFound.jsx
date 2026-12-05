import { Link } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { BowMark } from '../components/Icons.jsx'

export default function NotFound() {
  const { t } = useI18n()
  return (
    <section className="container section" style={{ textAlign: 'center', display: 'grid', gap: 'var(--s4)', justifyItems: 'center' }}>
      <span style={{ color: 'var(--blush-deep)' }}><BowMark size={56} /></span>
      <h1>{t('notFound.title')}</h1>
      <p className="lead">{t('notFound.text')}</p>
      <Link to="/" className="btn btn--primary">{t('notFound.home')}</Link>
    </section>
  )
}
