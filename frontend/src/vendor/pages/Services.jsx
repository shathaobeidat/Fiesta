import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { api, readError } from '../../lib/api.js'
import { Button } from '../../components/ds/Button.jsx'
import { useToast } from '../../components/ds/Toast.jsx'
import { Empty, LoadGate, PageHead, thumb, useMoney, useVendorApi, useVendorData } from '../vendorUi.jsx'

/* The provider's services with price, category and visibility, and why a service is hidden. */
export default function Services() {
  const { t, pick } = useI18n()
  const money = useMoney()
  const toast = useToast()
  const { refresh } = useVendorData()
  const state = useVendorApi('/vendor/services')
  const [busyId, setBusyId] = useState(null)

  const toggle = async (service) => {
    setBusyId(service.id)
    try {
      await api.patch(`/vendor/services/${service.id}`, { is_active: !service.is_active })
      toast?.show(service.is_active ? t('vendor.services.hiddenDone') : t('vendor.services.shown'))
      refresh()
    } catch (e) {
      toast?.error(readError(e, t('common.error')).message)
    } finally {
      setBusyId(null)
    }
  }

  return (
    <>
      <PageHead title={t('vendor.services.title')} lead={t('vendor.services.lead')}
        action={<Button to="/vendor/services/new">{t('vendor.services.add')}</Button>} />
      <LoadGate state={state} rows={4}>
        {({ data }) => data.length === 0 ? (
          <Empty title={t('vendor.services.empty')} action={<Button to="/vendor/services/new">{t('vendor.services.add')}</Button>} />
        ) : (
          <ul className="vx-services">
            {data.map((s) => {
              const unit = t(`common.per.${s.pricing_method}`)
              return (
                <li key={s.id} className="vx-service">
                  <div className="vx-service__media">{s.image ? <img src={thumb(s.image)} alt="" loading="lazy" /> : null}</div>
                  <div className="vx-service__main">
                    <h2 className="vx-service__name"><Link to={`/vendor/services/${s.id}`} className="vx-table__link">{pick(s)}</Link></h2>
                    <p className="vx-sub">
                      {s.category && pick(s.category)} · {money(s.price)} {unit && <span dir="auto">{unit}</span>}
                    </p>
                    <p className={`vx-visibility${s.visibility.public ? ' is-public' : ''}`}>
                      <span className="vx-dot" aria-hidden="true" />
                      {s.visibility.public ? t('vendor.services.public') : t('vendor.services.hidden')}
                      {s.visibility.hidden_reason && <span className="vx-sub"> · {t(`vendor.services.hiddenReason.${s.visibility.hidden_reason}`)}</span>}
                    </p>
                    {s.visibility.warnings.length > 0 && (
                      <ul className="vx-warnings">
                        {s.visibility.warnings.map((w) => <li key={w}>{t(`vendor.services.warnings.${w}`)}</li>)}
                      </ul>
                    )}
                  </div>
                  <div className="vx-service__actions">
                    <Button size="sm" variant="ghost" to={`/vendor/services/${s.id}`}>{t('vendor.services.edit')}</Button>
                    <Button size="sm" variant="quiet" loading={busyId === s.id} onClick={() => toggle(s)}>
                      {s.is_active ? t('vendor.services.hide') : t('vendor.services.show')}
                    </Button>
                    {s.visibility.public && <a href={`/services/${s.id}`} target="_blank" rel="noreferrer" className="vx-link">{t('vendor.services.preview')}</a>}
                  </div>
                </li>
              )
            })}
          </ul>
        )}
      </LoadGate>
    </>
  )
}
