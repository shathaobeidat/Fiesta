import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { formatDate } from '../lib/format.js'
import { PageHero } from '../components/ui.jsx'
import PersonalProfile from '../components/account/PersonalProfile.jsx'

/* The customer's profile. The page body is shared with the provider's personal profile. */
export default function Profile() {
  const { t, lang } = useI18n()
  const { user } = useSession()

  return (
    <>
      <PageHero title={t('profile.title')} lead={`${user.email} · ${t('profile.memberSince', { date: formatDate(user.created_at, lang, { month: 'long', year: 'numeric' }) })}`} />
      <PersonalProfile base="/me" />
    </>
  )
}
