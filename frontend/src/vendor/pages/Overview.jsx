import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { formatDate, formatTime, isoDate } from '../../lib/format.js'
import { Button } from '../../components/ds/Button.jsx'
import { Empty, LoadGate, Metric, PageHead, Panel, VendorStatus, useMoney, useStepAction, useVendorApi } from '../vendorUi.jsx'

/*
 * Provider overview (2026-12-11), following the admin dashboard:
 *  - date range: Today / 7 days / 30 days (default) / 90 days / Custom, kept in the address
 *  - four statistics for the bookings paid in that period: Pending to prepare, Active bookings,
 *    Ready, Total sales
 *  - bookings over time and open bookings by stage, for the same period
 *  - priority bookings: what is being prepared now (current work, not filtered)
 */
const RANGES = ['today', '7d', '30d', '90d', 'custom']

export default function Overview() {
  const { t } = useI18n()
  const { user } = useSession()
  const [params, setParams] = useSearchParams()
  const range = RANGES.includes(params.get('range')) ? params.get('range') : '30d'
  const from = params.get('date_from') ?? ''
  const to = params.get('date_to') ?? ''
  const ready = range !== 'custom' || (from && to)
  const state = useVendorApi(ready ? '/vendor/overview' : null, range === 'custom' ? { range, date_from: from, date_to: to } : { range })
  const name = user?.name?.split(' ')[0] ?? ''

  return (
    <>
      <PageHead title={t('vendor.overview.title')} lead={t('vendor.overview.lead', { name })} />
      <RangeFilter range={range} from={from} to={to} period={state.data?.data.period} setParams={setParams} />
      {ready && (
        <LoadGate state={state} rows={5}>
          {({ data }) => (
            <div className={`vx-stack${state.loading ? ' is-refreshing' : ''}`}>
              <Cards metrics={data.metrics} />
              <div className="vx-overview">
                <TrendPanel trend={data.trend} />
                <StagesPanel stages={data.stages} />
              </div>
              <PriorityPanel rows={data.priority} />
            </div>
          )}
        </LoadGate>
      )}
    </>
  )
}

/* The admin dashboard's date range control, in the provider workspace. */
function RangeFilter({ range, from, to, period, setParams }) {
  const { t, lang } = useI18n()
  const today = isoDate(new Date())
  const [draft, setDraft] = useState({ date_from: from, date_to: to })
  const [error, setError] = useState(null)

  const pick = (r) => {
    setError(null)
    if (r === 'custom') {
      const start = draft.date_from || isoDate(new Date(Date.now() - 13 * 864e5))
      const end = draft.date_to || today
      setDraft({ date_from: start, date_to: end })
      setParams({ range: 'custom', date_from: start, date_to: end }, { replace: true })
      return
    }
    setParams(r === '30d' ? {} : { range: r }, { replace: true })
  }
  const apply = (e) => {
    e.preventDefault()
    if (!draft.date_from || !draft.date_to || draft.date_from > draft.date_to) {
      setError(t('vendor.overview.range.invalid'))
      return
    }
    setError(null)
    setParams({ range: 'custom', ...draft }, { replace: true })
  }
  const label = period && (period.from === period.to
    ? formatDate(period.from, lang, { day: 'numeric', month: 'long', year: 'numeric' })
    : `${formatDate(period.from, lang, { day: 'numeric', month: 'short' })} – ${formatDate(period.to, lang, { day: 'numeric', month: 'short', year: 'numeric' })}`)

  return (
    <div className="vx-range">
      <p className="vx-range__period" aria-live="polite">{label ? t('vendor.overview.range.showing', { period: label }) : ' '}</p>
      <div className="vx-range__controls">
        <div className="vx-seg" role="group" aria-label={t('vendor.overview.range.label')}>
          {RANGES.map((r) => (
            <button key={r} type="button" aria-pressed={range === r} onClick={() => pick(r)}>{t(`vendor.overview.range.${r}`)}</button>
          ))}
        </div>
        {range === 'custom' && (
          <form className="vx-range__custom" onSubmit={apply} noValidate>
            <label className="fx-visually-hidden" htmlFor="vx-range-from">{t('vendor.overview.range.from')}</label>
            <input id="vx-range-from" type="date" className="fx-input" max={today} value={draft.date_from} onChange={(e) => setDraft({ ...draft, date_from: e.target.value })} />
            <span>{t('vendor.overview.range.to')}</span>
            <label className="fx-visually-hidden" htmlFor="vx-range-to">{t('vendor.overview.range.to')}</label>
            <input id="vx-range-to" type="date" className="fx-input" max={today} value={draft.date_to} onChange={(e) => setDraft({ ...draft, date_to: e.target.value })} />
            <Button type="submit" size="sm" variant="secondary">{t('vendor.overview.range.apply')}</Button>
          </form>
        )}
      </div>
      {error && <p className="fx-field__error" role="alert">{error}</p>}
    </div>
  )
}

function Cards({ metrics: m }) {
  const { t } = useI18n()
  const money = useMoney()
  const card = (key, value, to, tone) => <Metric key={key} label={t(`vendor.overview.metrics.${key}`)} value={value} hint={t(`vendor.overview.hints.${key}`)} to={to} tone={tone} />
  return (
    <div className="vx-metrics">
      {card('pending', m.pending_to_prepare, '/vendor/bookings?view=active&status=active', 'butter')}
      {card('active', m.active_bookings, '/vendor/bookings?view=active&status=prepare', 'blush')}
      {card('ready', m.ready, '/vendor/bookings?view=active&status=ready', 'lavender')}
      {card('sales', money(m.total_sales), '/vendor/earnings', 'sage')}
    </div>
  )
}

function TrendPanel({ trend }) {
  const { t, lang } = useI18n()
  const hourLabel = (hh) => new Date(2000, 0, 1, Number(hh.slice(0, 2))).toLocaleTimeString(lang === 'ar' ? 'ar-JO-u-nu-latn' : 'en-US', { hour: 'numeric' })
  const tick = (b) => (trend.unit === 'hour' ? hourLabel(b.key) : formatDate(b.key, lang, { day: 'numeric', month: 'short' }))
  const max = Math.max(1, ...trend.buckets.map((b) => b.count))
  const summary = trend.buckets.filter((b) => b.count > 0).map((b) => `${tick(b)} ${b.count}`).join(lang === 'ar' ? '، ' : ', ')
  const every = Math.max(1, Math.ceil(trend.buckets.length / 8)) // about eight labels, whatever the period

  return (
    <Panel title={t('vendor.overview.trend.title')} id="vx-trend" action={<strong className="vx-sub">{t('vendor.overview.trend.total', { n: trend.total })}</strong>}>
      <p className="fx-visually-hidden">{trend.total ? t('vendor.overview.trend.summary', { label: '', list: summary }) : t('vendor.overview.trend.none')}</p>
      <div className="vx-chart" aria-hidden="true">
        <div className="vx-chart__bars">
          {trend.buckets.map((b) => (
            <div key={b.key} className="vx-chart__col" title={`${tick(b)}: ${b.count}`}>
              {b.count > 0 && trend.buckets.length <= 31 && <span className="vx-chart__value">{b.count}</span>}
              <span className="vx-chart__bar" style={{ blockSize: `${(b.count / max) * 100}%` }} />
            </div>
          ))}
        </div>
        <div className="vx-chart__axis">
          {trend.buckets.map((b, i) => <span key={b.key}>{i % every === 0 ? tick(b) : ''}</span>)}
        </div>
      </div>
      {trend.total === 0 && <p className="vx-muted">{t('vendor.overview.trend.none')}</p>}
    </Panel>
  )
}

function StagesPanel({ stages }) {
  const { t, lang } = useI18n()
  const total = stages.reduce((sum, s) => sum + s.count, 0)
  const max = Math.max(1, ...stages.map((s) => s.count))
  const list = stages.map((s) => `${t(`vendor.status.${s.status}`)} ${s.count}`).join(lang === 'ar' ? '، ' : ', ')
  return (
    <Panel title={t('vendor.overview.stages')} id="vx-stages" action={<span className="vx-sub">{t('vendor.overview.stagesTotal', { n: total })}</span>}>
      <p className="fx-visually-hidden">{t('vendor.overview.stagesSummary', { list })}</p>
      <ul className="vx-bars" aria-hidden="true">
        {stages.map((s) => (
          <li key={s.status}>
            <span className="vx-bars__label">{t(`vendor.status.${s.status}`)}</span>
            <span className="vx-bars__track"><span className={`vx-bars__fill vx-bars__fill--${s.status}`} style={{ inlineSize: `${(s.count / max) * 100}%` }} /></span>
            <span className="vx-bars__count">{s.count}</span>
          </li>
        ))}
      </ul>
      {total === 0 && <p className="vx-muted">{t('vendor.overview.stagesEmpty')}</p>}
    </Panel>
  )
}

function PriorityPanel({ rows }) {
  const { t, lang } = useI18n()
  const step = useStepAction()

  return (
    <Panel title={t('vendor.overview.priority.title')} id="vx-priority">
      <p className="vx-muted">{t('vendor.overview.priority.lead')}</p>
      {rows.length === 0 ? <Empty title={t('vendor.overview.priority.empty')} /> : (
        <table className="vx-table">
          <thead>
            <tr>
              <th scope="col">{t('vendor.overview.priority.columns.reference')}</th>
              <th scope="col">{t('vendor.overview.priority.columns.service')}</th>
              <th scope="col">{t('vendor.overview.priority.columns.customer')}</th>
              <th scope="col">{t('vendor.overview.priority.columns.when')}</th>
              <th scope="col">{t('vendor.overview.priority.columns.status')}</th>
              <th scope="col">{t('vendor.overview.priority.columns.action')}</th>
            </tr>
          </thead>
          <tbody>
            {rows.map((b) => (
              <tr key={b.id}>
                <td data-label={t('vendor.overview.priority.columns.reference')}><span className="vx-ref" dir="ltr">{b.reference}</span></td>
                <td data-label={t('vendor.overview.priority.columns.service')}><strong>{b.service}</strong></td>
                <td data-label={t('vendor.overview.priority.columns.customer')}>{b.customer.name}</td>
                <td data-label={t('vendor.overview.priority.columns.when')}>
                  {b.event_date
                    ? <>{formatDate(b.event_date, lang, { weekday: 'short', day: 'numeric', month: 'short' })}<span className="vx-sub">{formatTime(b.start_time, lang)}{b.end_time && ` – ${formatTime(b.end_time, lang)}`}</span></>
                    : t('vendor.overview.priority.noSchedule')}
                </td>
                <td data-label={t('vendor.overview.priority.columns.status')}><VendorStatus status={b.status} /></td>
                <td data-label={t('vendor.overview.priority.columns.action')}>
                  <div className="vx-inline">
                    {b.next_action?.status === 'ready' && (
                      <Button size="sm" loading={step.busyId === b.id} onClick={() => step.ask(b)}>{t('vendor.to.ready')}</Button>
                    )}
                    <Link to={`/vendor/bookings/${b.id}`} className="vx-link">{t('vendor.overview.priority.details')}</Link>
                  </div>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {step.dialog}
    </Panel>
  )
}
