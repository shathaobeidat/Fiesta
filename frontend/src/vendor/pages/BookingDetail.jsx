import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { api, readError } from '../../lib/api.js'
import { formatDate, formatTime } from '../../lib/format.js'
import { Timeline } from '../../components/BookingBits.jsx'
import { Button } from '../../components/ds/Button.jsx'
import { useToast } from '../../components/ds/Toast.jsx'
import { BackLink, ConfirmDialog, LoadGate, PageHead, Panel, VendorStatus, useMoney, useStepAction, useVendorApi, useVendorData } from '../vendorUi.jsx'

/*
 * One booking. The page offers a single primary action: the next stage, when the server says it
 * is available (next_action.available). Start/complete wait for the event day (Amman time).
 * Cancellation needs a reason and a confirmation, and starts a full refund to the customer.
 */
export default function BookingDetail() {
  const { id } = useParams()
  const { t, lang, pick } = useI18n()
  const money = useMoney()
  const toast = useToast()
  const { refresh } = useVendorData()
  const state = useVendorApi(`/vendor/bookings/${id}`)
  const step = useStepAction()
  const [busy, setBusy] = useState(false)
  const [cancelOpen, setCancelOpen] = useState(false)
  const [reason, setReason] = useState('')
  const [reasonError, setReasonError] = useState(null)

  const cancel = async () => {
    const text = reason.trim()
    if (!text) {
      setReasonError(t('vendor.cancel.reason'))
      return
    }
    setBusy(true)
    setReasonError(null)
    try {
      const { data } = await api.post(`/vendor/bookings/${id}/cancel`, { reason: text })
      setCancelOpen(false)
      setReason('')
      toast?.show(data.data.refund_status === 'pending' ? t('vendor.cancel.donePending') : t('vendor.cancel.done'))
      refresh()
    } catch (e) {
      setReasonError(readError(e, t('common.error')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <LoadGate state={state} rows={5}>
      {({ data: b }) => (
        <>
          <PageHead
            back={<BackLink to="/vendor/bookings">{t('vendor.detail.back')}</BackLink>}
            title={b.service}
            lead={<span className="vx-ref" dir="ltr">{b.reference}</span>}
            action={<VendorStatus status={b.status} />}
          />

          {b.refund_status && (
            <p className={`vx-notice${b.refund_status === 'pending' ? ' vx-notice--warn' : ''}`} role="status">
              {t(`vendor.detail.refund.${b.refund_status}`)}
            </p>
          )}

          <div className="vx-detail">
            <div className="vx-stack">
              <Panel title={t('vendor.detail.when')} id="vx-when">
                <dl className="vx-facts">
                  <div><dt>{t('vendor.detail.when')}</dt><dd>{formatDate(b.event_date, lang, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' })}, {formatTime(b.start_time, lang)}{b.end_time && ` – ${formatTime(b.end_time, lang)}`}</dd></div>
                  {b.event_end_time && <div><dt>&nbsp;</dt><dd>{t('vendor.detail.eventEnds', { time: formatTime(b.event_end_time, lang) })}</dd></div>}
                  {b.guest_count ? <div><dt>{t('vendor.detail.guests')}</dt><dd>{b.guest_count}</dd></div> : null}
                  {b.quantity && b.pricing_method !== 'per_person' ? <div><dt>{b.pricing_method === 'duration' ? t('vendor.detail.hours') : t('vendor.detail.quantity')}</dt><dd>{b.quantity}</dd></div> : null}
                  {b.option_lines.length > 0 && <div><dt>{t('vendor.detail.options')}</dt><dd>{b.option_lines.map((o) => pick(o)).join(' · ')}</dd></div>}
                  {b.delivery_area && <div><dt>{t('vendor.detail.area')}</dt><dd>{b.delivery_area}</dd></div>}
                  {b.event_address && <div><dt>{t('vendor.detail.address')}</dt><dd>{b.event_address}{b.map_url && <> · <a href={b.map_url} target="_blank" rel="noreferrer" className="vx-link">{t('vendor.detail.map')}</a></>}</dd></div>}
                  {b.notes && <div><dt>{t('vendor.detail.notes')}</dt><dd>{b.notes}</dd></div>}
                  {b.cancellation_reason && <div><dt>{t('vendor.detail.reason')}</dt><dd>{b.cancellation_reason}</dd></div>}
                </dl>
              </Panel>

              <Panel title={t('vendor.detail.customer')} id="vx-customer">
                <p className="vx-strong">{b.customer.name}</p>
                {b.customer.phone
                  ? <a href={`tel:${b.customer.phone}`} className="vx-link" dir="ltr">{b.customer.phone}</a>
                  : <p className="vx-muted">{t('vendor.detail.phoneHidden')}</p>}
              </Panel>

              <Panel title={t('vendor.detail.progress')} id="vx-progress">
                <Timeline steps={b.timeline} />
              </Panel>
            </div>

            <div className="vx-stack">
              <Panel title={t('vendor.detail.status')} id="vx-action" className="vx-action">
                {b.next_action ? (
                  <>
                    <Button block size="lg" loading={step.busyId === b.id} disabled={!b.next_action.available || busy} onClick={() => step.ask(b)}>
                      {t(`vendor.to.${b.next_action.status}`)}
                    </Button>
                    {!b.next_action.available && (
                      <p className="vx-muted">{t('vendor.detail.nextOn', { date: formatDate(b.next_action.available_from, lang, { weekday: 'long', day: 'numeric', month: 'long' }) })}</p>
                    )}
                  </>
                ) : <p className="vx-muted">{t('vendor.detail.noNext')}</p>}
                {b.can_cancel && (
                  <button type="button" className="vx-link vx-link--danger" onClick={() => setCancelOpen(true)} disabled={busy}>
                    {t('vendor.cancel.action')}
                  </button>
                )}
              </Panel>

              <Panel title={t('vendor.detail.money')} id="vx-money">
                <dl className="vx-facts vx-facts--money">
                  <div><dt>{t('vendor.detail.earning')}</dt><dd><strong>{b.earning ? money(b.earning) : '—'}</strong>{b.earning_status && <span className="vx-sub">{t(`vendor.detail.earningStatus.${b.earning_status}`)}</span>}</dd></div>
                  <div><dt>{t('vendor.detail.total')}</dt><dd>{money(b.total)}</dd></div>
                  {Number(b.delivery_fee) > 0 && <div><dt>{t('vendor.detail.deliveryFee')}</dt><dd>{money(b.delivery_fee)}</dd></div>}
                </dl>
              </Panel>
            </div>
          </div>

          {step.dialog}
          <ConfirmDialog
            open={cancelOpen}
            title={t('vendor.cancel.title')}
            confirmLabel={t('vendor.cancel.confirm')}
            cancelLabel={t('vendor.cancel.keep')}
            onConfirm={cancel}
            onClose={() => { setCancelOpen(false); setReasonError(null) }}
            busy={busy}
            danger
          >
            <p className="vx-muted">{t('vendor.cancel.note')}</p>
            <div className="fx-field">
              <label className="fx-field__label" htmlFor="vx-cancel-reason">{t('vendor.cancel.reason')}</label>
              <textarea id="vx-cancel-reason" className="fx-input" rows={3} maxLength={500} value={reason}
                aria-invalid={reasonError ? true : undefined} aria-describedby="vx-cancel-hint"
                onChange={(e) => setReason(e.target.value)} />
              {reasonError
                ? <span id="vx-cancel-hint" className="fx-field__error" role="alert">{reasonError}</span>
                : <span id="vx-cancel-hint" className="fx-field__hint">{t('vendor.cancel.reasonHint')} ({reason.length}/500)</span>}
            </div>
          </ConfirmDialog>
        </>
      )}
    </LoadGate>
  )
}
