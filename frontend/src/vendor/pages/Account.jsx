import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { formatDate } from '../../lib/format.js'
import PersonalProfile from '../../components/account/PersonalProfile.jsx'
import { PageHead } from '../vendorUi.jsx'

/*
 * The provider's personal profile (2026-12-11): their own account, opened from the name and
 * picture in the sidebar. The same page as the customer profile (picture, name, phone, email,
 * password), saved through /api/vendor/me/*. Business details live on Business profile.
 */
export default function Account() {
  const { t, lang } = useI18n()
  const { user } = useSession()

  return (
    <div className="vx-account-page">
      <PageHead title={t('vendor.account.title')}
        lead={`${user.email} · ${t('profile.memberSince', { date: formatDate(user.created_at, lang, { month: 'long', year: 'numeric' }) })}`} />
      <PersonalProfile base="/vendor/me" />
    </div>
  )
}
