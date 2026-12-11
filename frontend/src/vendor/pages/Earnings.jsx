import { Link, useSearchParams } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { formatDate } from '../../lib/format.js'
import { Empty, LoadGate, Metric, PageHead, Pagination, Panel, useMoney, useVendorApi } from '../vendorUi.jsx'

const STATUSES = ['pending', 'available', 'paid', 'failed'] // paid = Fiesta recorded the transfer (2026-12-11)

/*
 * Earnings from Fiesta's ledger (vendor_earning rows, one per paid booking) and the payouts an
 * admin recorded. "Available" is what Fiesta owes after completed bookings; it is transferred
 * outside the site, so it is never shown as a balance to withdraw.
 */
export default function Earnings() {
  const { t, lang } = useI18n()
  const money = useMoney()
  const [params, setParams] = useSearchParams()
  const status = STATUSES.includes(params.get('status')) ? params.get('status') : ''
  const page = Number(params.get('page')) || 1
  const state = useVendorApi('/vendor/earnings', { per_page: 15, page, ...(status && { status }) })
  const update = (changes) => {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    setParams(next, { replace: true })
  }

  return (
    <>
      <PageHead title={t('vendor.earnings.title')} lead={t('vendor.earnings.lead')} />
      <LoadGate state={state} rows={5}>
        {({ data, meta }) => (
          <div className="vx-stack">
            <div className="vx-metrics vx-metrics--3">
              <Metric label={t('vendor.earnings.pending')} value={money(data.totals.pending)} hint={t('vendor.earnings.pendingHint')} tone="butter" />
              <Metric label={t('vendor.earnings.available')} value={money(data.totals.available)} hint={t('vendor.earnings.availableHint')} tone="sage" />
              <Metric label={t('vendor.earnings.paidOut')} value={money(data.totals.paid_out)}
                hint={Number(data.totals.payouts_pending) > 0 ? t('vendor.earnings.payoutsPending', { amount: money(data.totals.payouts_pending) }) : t('vendor.earnings.paidOutHint')} tone="lavender" />
            </div>

            <Panel title={t('vendor.earnings.ledger')} id="vx-ledger" action={(
              <div className="vx-inline">
                <label htmlFor="vx-ledger-status" className="vx-sub">{t('vendor.earnings.filter')}</label>
                <select id="vx-ledger-status" className="fx-input vx-select-sm" value={status} onChange={(e) => update({ status: e.target.value || null, page: null })}>
                  <option value="">{t('vendor.earnings.all')}</option>
                  {STATUSES.map((s) => <option key={s} value={s}>{t(`vendor.earnings.statuses.${s}`)}</option>)}
                </select>
              </div>
            )}>
              {data.ledger.length === 0 ? <Empty title={t('vendor.earnings.empty')} /> : (
                <>
                  <table className={`vx-table${state.loading ? ' is-refreshing' : ''}`}>
                    <thead>
                      <tr>
                        <th scope="col">{t('vendor.earnings.columns.booking')}</th>
                        <th scope="col">{t('vendor.earnings.columns.event')}</th>
                        <th scope="col">{t('vendor.earnings.columns.status')}</th>
                        <th scope="col" className="vx-num">{t('vendor.earnings.columns.amount')}</th>
                      </tr>
                    </thead>
                    <tbody>
                      {data.ledger.map((row) => (
                        <tr key={row.id}>
                          <td data-label={t('vendor.earnings.columns.booking')}>
                            {row.booking ? <Link to={`/vendor/bookings/${row.booking.id}`} className="vx-table__link">{row.booking.service}</Link> : '—'}
                            {row.booking && <span className="vx-sub vx-ref" dir="ltr">{row.booking.reference}</span>}
                          </td>
                          <td data-label={t('vendor.earnings.columns.event')}>{row.booking?.event_date ? formatDate(row.booking.event_date, lang, { day: 'numeric', month: 'short', year: 'numeric' }) : '—'}</td>
                          <td data-label={t('vendor.earnings.columns.status')}><span className={`vx-pill vx-pill--${row.status}`}>{t(`vendor.earnings.statuses.${row.status}`)}</span></td>
                          <td data-label={t('vendor.earnings.columns.amount')} className={`vx-num${row.status === 'failed' ? ' vx-struck' : ''}`}>{money(row.amount)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                  <Pagination meta={meta} onPage={(p) => update({ page: p > 1 ? String(p) : null })} />
                </>
              )}
            </Panel>

            <Panel title={t('vendor.earnings.payouts')} id="vx-payouts">
              {data.payouts.length === 0 ? <p className="vx-muted">{t('vendor.earnings.payoutsEmpty')}</p> : (
                <table className="vx-table">
                  <thead>
                    <tr>
                      <th scope="col">{t('vendor.earnings.date')}</th>
                      <th scope="col">{t('vendor.earnings.reference')}</th>
                      <th scope="col">{t('vendor.earnings.columns.status')}</th>
                      <th scope="col" className="vx-num">{t('vendor.earnings.columns.amount')}</th>
                    </tr>
                  </thead>
                  <tbody>
                    {data.payouts.map((p) => (
                      <tr key={p.id}>
                        <td data-label={t('vendor.earnings.date')}>{formatDate(p.paid_at ?? p.created_at, lang, { day: 'numeric', month: 'short', year: 'numeric' })}</td>
                        <td data-label={t('vendor.earnings.reference')}><span dir="ltr">{p.reference ?? '—'}</span>{p.method && <span className="vx-sub">{p.method}</span>}</td>
                        <td data-label={t('vendor.earnings.columns.status')}>{t(`vendor.earnings.payoutStatus.${p.status}`)}</td>
                        <td data-label={t('vendor.earnings.columns.amount')} className="vx-num">{money(p.amount)}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </Panel>
          </div>
        )}
      </LoadGate>
    </>
  )
}
