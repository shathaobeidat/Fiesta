import { useEffect, useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { formatDate, formatTime } from '../../lib/format.js'
import { Button } from '../../components/ds/Button.jsx'
import { SearchIcon } from '../../components/Icons.jsx'
import { Empty, LoadGate, PageHead, Pagination, VendorStatus, useMoney, useStepAction, useVendorApi } from '../vendorUi.jsx'

const VIEWS = ['active', 'delivered', 'cancelled']

/*
 * Bookings: Active / Completed / Cancelled with counts, server-side search and event-date filters,
 * 15 per page. Everything lives in the address (?view=&search=&date_from=&date_to=&page=), so a
 * link from the overview opens the right list and the back button works.
 */
export default function Bookings() {
  const { t, lang } = useI18n()
  const money = useMoney()
  const step = useStepAction()
  const [params, setParams] = useSearchParams()
  const view = VIEWS.includes(params.get('view')) ? params.get('view') : 'active'
  const search = params.get('search') ?? ''
  const stage = params.get('status') ?? '' // one stage, e.g. confirmed (from the overview cards)
  const dateFrom = params.get('date_from') ?? ''
  const dateTo = params.get('date_to') ?? ''
  const page = Number(params.get('page')) || 1
  const [q, setQ] = useState(search)

  const update = (changes, resetPage = true) => {
    const next = new URLSearchParams(params)
    Object.entries(changes).forEach(([k, v]) => (v ? next.set(k, v) : next.delete(k)))
    if (resetPage) next.delete('page')
    setParams(next, { replace: true })
  }

  // Search after a short pause in typing.
  useEffect(() => {
    if (q.trim() === search) return undefined
    const id = setTimeout(() => update({ search: q.trim() || null }), 350)
    return () => clearTimeout(id)
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q])
  useEffect(() => setQ(search), [search])

  const state = useVendorApi('/vendor/bookings', {
    view, page, per_page: 15, ...(stage && { status: stage }),
    ...(search && { search }), ...(dateFrom && { date_from: dateFrom }), ...(dateTo && { date_to: dateTo }),
  })
  const counts = state.data?.meta?.counts
  const filtered = Boolean(search || dateFrom || dateTo || stage)

  return (
    <>
      <PageHead title={t('vendor.bookings.title')} lead={t('vendor.bookings.lead')} />

      <div className="vx-tabs" role="group" aria-label={t('vendor.bookings.title')}>
        {VIEWS.map((v) => (
          <button key={v} type="button" className="vx-tab" aria-pressed={view === v} onClick={() => update({ view: v === 'active' ? null : v, status: null })}>
            {t(`vendor.bookings.views.${v}`)}
            {counts && <span className="vx-tab__count">{counts[v]}</span>}
          </button>
        ))}
      </div>

      <form className="vx-filters" role="search" onSubmit={(e) => e.preventDefault()}>
        <label className="vx-search">
          <SearchIcon size={18} />
          <span className="fx-visually-hidden">{t('vendor.bookings.search')}</span>
          <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('vendor.bookings.search')} />
        </label>
        <label className="vx-date">
          <span>{t('vendor.bookings.from')}</span>
          <input type="date" className="fx-input" value={dateFrom} max={dateTo || undefined} onChange={(e) => update({ date_from: e.target.value || null })} />
        </label>
        <label className="vx-date">
          <span>{t('vendor.bookings.to')}</span>
          <input type="date" className="fx-input" value={dateTo} min={dateFrom || undefined} onChange={(e) => update({ date_to: e.target.value || null })} />
        </label>
        {stage && (
          <span className="vx-chipnote">
            {t('vendor.bookings.stage', { stage: t(`vendor.status.${stage}`) })}
            <button type="button" className="vx-link" onClick={() => update({ status: null })}>{t('vendor.bookings.clearStage')}</button>
          </span>
        )}
        {filtered && <button type="button" className="vx-link" onClick={() => { setQ(''); update({ search: null, date_from: null, date_to: null, status: null }) }}>{t('vendor.bookings.clear')}</button>}
        {state.data && <span className="vx-count" aria-live="polite">{t('vendor.bookings.results', { n: state.data.meta.total })}</span>}
      </form>

      <LoadGate state={state} rows={5}>
        {({ data, meta }) => data.length === 0 ? (
          <Empty title={filtered ? t('vendor.bookings.emptyFiltered') : t(`vendor.bookings.empty.${view}`)} />
        ) : (
          <>
            <table className={`vx-table${state.loading ? ' is-refreshing' : ''}`}>
              <thead>
                <tr>
                  <th scope="col">{t('vendor.bookings.columns.when')}</th>
                  <th scope="col">{t('vendor.bookings.columns.booking')}</th>
                  <th scope="col">{t('vendor.bookings.columns.status')}</th>
                  <th scope="col">{t('vendor.bookings.columns.next')}</th>
                  <th scope="col" className="vx-num">{t('vendor.bookings.columns.earning')}</th>
                </tr>
              </thead>
              <tbody>
                {data.map((b) => (
                  <tr key={b.id}>
                    <td data-label={t('vendor.bookings.columns.when')}>
                      <strong>{formatDate(b.event_date, lang, { weekday: 'short', day: 'numeric', month: 'short' })}</strong>
                      <span className="vx-sub">{formatTime(b.start_time, lang)}{b.end_time && ` – ${formatTime(b.end_time, lang)}`}</span>
                    </td>
                    <td data-label={t('vendor.bookings.columns.booking')}>
                      <Link to={`/vendor/bookings/${b.id}`} className="vx-table__link">{b.service}</Link>
                      <span className="vx-sub vx-ref" dir="ltr">{b.reference}</span>
                    </td>
                    <td data-label={t('vendor.bookings.columns.status')}>
                      <VendorStatus status={b.status} />
                      {b.refund_status === 'pending' && <span className="vx-sub vx-warn">{t('vendor.bookings.refundPending')}</span>}
                    </td>
                    <td data-label={t('vendor.bookings.columns.next')}>
                      {b.next_action ? (
                        <>
                          <Button size="sm" variant={b.next_action.status === 'prepare' ? 'primary' : 'ghost'} disabled={!b.next_action.available} onClick={() => step.ask(b)}>
                            {t(`vendor.to.${b.next_action.status}`)}
                          </Button>
                          {!b.next_action.available && <span className="vx-sub">{t('vendor.detail.nextOn', { date: formatDate(b.next_action.available_from, lang, { day: 'numeric', month: 'short' }) })}</span>}
                        </>
                      ) : <span className="vx-sub">—</span>}
                    </td>
                    <td data-label={t('vendor.bookings.columns.earning')} className="vx-num">{b.earning ? money(b.earning) : '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            <Pagination meta={meta} onPage={(p) => update({ page: p > 1 ? String(p) : null }, false)} />
            {step.dialog}
          </>
        )}
      </LoadGate>
    </>
  )
}
