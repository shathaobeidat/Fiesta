import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { api, readError } from '../../lib/api.js'
import { formatDate, formatTime, isoDate } from '../../lib/format.js'
import { Button } from '../../components/ds/Button.jsx'
import { useToast } from '../../components/ds/Toast.jsx'
import { Modal } from '../../components/ds/Modal.jsx'
import { ConfirmDialog, Empty, LoadGate, PageHead, Panel, fieldErrors, useVendorApi, useVendorData } from '../vendorUi.jsx'

const DAYS = ['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri']

/** Every change is checked first (preview=true); paid bookings it affects are shown before saving. */
function useGuardedSave() {
  const { refresh } = useVendorData()
  const [pending, setPending] = useState(null) // { impact, run }
  const [busy, setBusy] = useState(false)

  const save = async (method, url, payload, onDone, onError) => {
    setBusy(true)
    try {
      const check = await api({ method, url, data: { ...payload, preview: true } })
      const run = async () => {
        setBusy(true)
        try {
          const res = await api({ method, url, data: { ...payload, preview: false } })
          setPending(null)
          refresh()
          onDone?.(res.data)
        } catch (e) {
          setPending(null)
          onError?.(e)
        } finally {
          setBusy(false)
        }
      }
      if (check.data.impact?.length) {
        setPending({ impact: check.data.impact, run })
        setBusy(false)
      } else {
        await run()
      }
    } catch (e) {
      setBusy(false)
      onError?.(e)
    }
  }
  return { save, pending, busy, cancel: () => setPending(null) }
}

function ImpactDialog({ guard }) {
  const { t, lang } = useI18n()
  const p = guard.pending
  return (
    <ConfirmDialog open={Boolean(p)} title={t('vendor.availability.impactTitle')} confirmLabel={t('vendor.availability.confirmSave')}
      cancelLabel={t('vendor.availability.cancelChange')} onConfirm={() => p?.run()} onClose={guard.cancel} busy={guard.busy}>
      <p className="vx-muted">{t('vendor.availability.impactText')}</p>
      <ul className="vx-impact">
        {p?.impact.map((row, i) => (
          <li key={`${row.booking_id}-${row.type}-${i}`}>
            <strong>{row.service}</strong> <span className="vx-ref" dir="ltr">{row.reference}</span>
            <span className="vx-sub">{formatDate(row.date, lang, { weekday: 'short', day: 'numeric', month: 'short' })} · {formatTime(row.start_time, lang)} · {t(`vendor.availability.impactTypes.${row.type}`)}</span>
          </li>
        ))}
      </ul>
    </ConfirmDialog>
  )
}

function monthShift(month, delta) {
  const [y, m] = month.split('-').map(Number)
  const d = new Date(y, m - 1 + delta, 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}

export default function Availability() {
  const { t, lang, pick } = useI18n()
  const [params, setParams] = useSearchParams()
  const month = /^\d{4}-\d{2}$/.test(params.get('month') ?? '') ? params.get('month') : isoDate(new Date()).slice(0, 7)
  const serviceParam = params.get('service') ?? ''
  const state = useVendorApi('/vendor/availability', { month, ...(serviceParam && { service_id: serviceParam }) })
  const setParam = (k, v) => {
    const next = new URLSearchParams(params)
    v ? next.set(k, v) : next.delete(k)
    setParams(next, { replace: true })
  }

  // Choose the first service automatically so the calendar shows what customers see.
  const firstService = state.data?.data.services[0]?.id
  useEffect(() => {
    if (!serviceParam && firstService) setParam('service', String(firstService))
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [serviceParam, firstService])

  return (
    <>
      <PageHead title={t('vendor.availability.title')} lead={state.data ? t('vendor.availability.lead', { open: formatTime(state.data.data.hours.open, lang), close: formatTime(state.data.data.hours.close, lang) }) : ' '} />
      <LoadGate state={state} rows={6}>
        {({ data }) => {
          const service = data.services.find((s) => String(s.id) === serviceParam)
          if (data.services.length === 0) return <Empty title={t('vendor.availability.noServices')} action={<Button to="/vendor/services/new">{t('vendor.services.add')}</Button>} />
          return (
            <div className="vx-stack">
              <div className="vx-toolbar">
                <div className="fx-field vx-toolbar__service">
                  <label className="fx-field__label" htmlFor="vx-av-service">{t('vendor.availability.service')}</label>
                  <select id="vx-av-service" className="fx-input" value={serviceParam} onChange={(e) => setParam('service', e.target.value)}>
                    {data.services.map((s) => <option key={s.id} value={s.id}>{pick(s)}</option>)}
                  </select>
                </div>
                <div className="vx-month" role="group" aria-label={t('vendor.availability.calendar')}>
                  <Button size="sm" variant="ghost" onClick={() => setParam('month', monthShift(month, -1))} aria-label={t('vendor.availability.prevMonth')}><span className="vx-flip" aria-hidden="true">‹</span></Button>
                  <strong aria-live="polite">{formatDate(`${month}-01`, lang, { month: 'long', year: 'numeric' })}</strong>
                  <Button size="sm" variant="ghost" onClick={() => setParam('month', monthShift(month, 1))} aria-label={t('vendor.availability.nextMonth')}><span className="vx-flip" aria-hidden="true">›</span></Button>
                </div>
              </div>

              <div className="vx-availability">
                <Panel title={t('vendor.availability.calendar')} id="vx-cal">
                  <MonthGrid data={data} month={month} service={service} />
                </Panel>
                <BlocksPanel data={data} />
              </div>

              <RulesSection data={data} />
            </div>
          )
        }}
      </LoadGate>
    </>
  )
}

function MonthGrid({ data, month, service }) {
  const { t, lang, pick } = useI18n()
  const [y, m] = month.split('-').map(Number)
  const first = new Date(y, m - 1, 1)
  const daysInMonth = new Date(y, m, 0).getDate()
  const lead = (first.getDay() + 1) % 7 // Saturday first
  const calendar = Object.fromEntries((data.calendar ?? []).map((d) => [d.date, d]))
  const cells = []
  for (let i = 0; i < lead; i++) cells.push(null)
  for (let d = 1; d <= daysInMonth; d++) cells.push(`${month}-${String(d).padStart(2, '0')}`)

  return (
    <>
      {service && <p className="vx-muted">{t('vendor.availability.calendarHint', { service: pick(service) })}</p>}
      <ul className="vx-legend" aria-hidden="true">
        <li><span className="vx-mark vx-mark--booking" />{t('vendor.availability.legend.booking')}</li>
        <li><span className="vx-mark vx-mark--all" />{t('vendor.availability.legend.blockedAll')}</li>
        <li><span className="vx-mark vx-mark--service" />{t('vendor.availability.legend.blockedService')}</li>
      </ul>
      <div className="vx-cal" role="grid" aria-label={formatDate(`${month}-01`, lang, { month: 'long', year: 'numeric' })}>
        <div className="vx-cal__row vx-cal__head" role="row">
          {DAYS.map((d) => <span key={d} role="columnheader" className="vx-cal__dow">{t(`vendor.availability.days.${d}`).slice(0, lang === 'ar' ? 6 : 3)}</span>)}
        </div>
        <div className="vx-cal__body">
          {cells.map((date, i) => {
            if (!date) return <span key={`b${i}`} className="vx-cal__cell is-blank" aria-hidden="true" />
            const bookings = data.bookings.filter((b) => b.date === date)
            const dayBlocks = data.blocks.filter((b) => b.date === date && (b.scope === 'provider' || (service && b.service_id === service.id)))
            const blockAll = dayBlocks.some((b) => b.scope === 'provider')
            const blockService = dayBlocks.some((b) => b.scope === 'service')
            const monthly = dayBlocks.some((b) => b.repeat_monthly)
            const day = calendar[date]
            const status = day ? (day.bookable ? t('vendor.availability.open') : t(`vendor.availability.reasons.${day.reason}`)) : ''
            const label = [formatDate(date, lang, { weekday: 'long', day: 'numeric', month: 'long' }), status,
              bookings.length ? t('vendor.availability.bookingsOn', { n: bookings.length }) : '',
              blockAll ? t('vendor.availability.legend.blockedAll') : '', blockService ? t('vendor.availability.legend.blockedService') : '',
              monthly ? t('vendor.availability.badgeMonthly') : ''].filter(Boolean).join('. ')
            return (
              <span key={date} role="gridcell" aria-label={label} title={label}
                className={`vx-cal__cell${day ? (day.bookable ? ' is-open' : ` is-${day.reason}`) : ''}`}>
                <span className="vx-cal__num">{Number(date.slice(8))}</span>
                <span className="vx-cal__marks" aria-hidden="true">
                  {bookings.length > 0 && <span className="vx-mark vx-mark--booking">{bookings.length}</span>}
                  {blockAll && <span className={`vx-mark vx-mark--all${monthly ? ' is-monthly' : ''}`} />}
                  {blockService && <span className={`vx-mark vx-mark--service${monthly ? ' is-monthly' : ''}`} />}
                </span>
              </span>
            )
          })}
        </div>
      </div>
    </>
  )
}

/*
 * Blocked dates (2026-12-11): once, or the same day of every month ("Block for all months").
 * Monthly rules are listed apart from this month's one-time dates; removing either is confirmed.
 * Paid bookings on blocked days are never cancelled: they are listed before saving.
 */
function BlocksPanel({ data }) {
  const { t, lang, pick } = useI18n()
  const toast = useToast()
  const guard = useGuardedSave()
  const { refresh } = useVendorData()
  const empty = { date: '', scope: 'provider', reason: '', repeat_monthly: false }
  const [form, setForm] = useState(empty)
  const [errors, setErrors] = useState({})
  const [removing, setRemoving] = useState(null) // the block to confirm
  const [busy, setBusy] = useState(false)
  const day = form.date ? Number(form.date.slice(8)) : null
  const oneTime = data.blocks.filter((b) => !b.repeat_monthly)
  const scopeLabel = (b) => (b.scope === 'provider' ? t('vendor.availability.scopeProvider') : t('vendor.availability.scopeService', { service: pick(b.service) }))

  const add = (e) => {
    e.preventDefault()
    setErrors({})
    guard.save('post', '/vendor/availability/blocks', {
      date: form.date, repeat_monthly: form.repeat_monthly,
      service_id: form.scope === 'provider' ? null : Number(form.scope), reason: form.reason.trim() || null,
    }, () => {
      toast?.show(form.repeat_monthly ? t('vendor.availability.blockedMonthly') : t('vendor.availability.blocked'))
      setForm(empty)
    }, (err) => setErrors(err.response?.status === 422 ? fieldErrors(err) : { date: readError(err, t('vendor.state.saveFailed')).message }))
  }

  const remove = async () => {
    setBusy(true)
    try {
      await api.delete(`/vendor/availability/blocks/${removing.id}`)
      toast?.show(t('vendor.availability.removed'))
      setRemoving(null)
      refresh()
    } catch (err) {
      toast?.error(readError(err, t('common.error')).message)
    } finally {
      setBusy(false)
    }
  }

  const row = (b, title, sub) => (
    <li key={`${b.id}-${b.date}`}>
      <span>
        <strong>{title}</strong>
        <span className={`vx-pill${b.repeat_monthly ? ' vx-pill--monthly' : ''}`}>{b.repeat_monthly ? t('vendor.availability.badgeMonthly') : t('vendor.availability.badgeOnce')}</span>
        <span className="vx-sub">{sub}{b.reason && ` · ${b.reason}`}</span>
      </span>
      <Button size="sm" variant="quiet" onClick={() => setRemoving(b)}>{t('vendor.availability.remove')}</Button>
    </li>
  )

  return (
    <Panel title={t('vendor.availability.blocks')} id="vx-blocks">
      <h3 className="vx-subtitle">{t('vendor.availability.recurring')}</h3>
      {data.recurring.length === 0 ? <p className="vx-muted">{t('vendor.availability.noRecurring')}</p> : (
        <ul className="vx-blocks">
          {data.recurring.map((b) => row(b, t('vendor.availability.everyMonth', { day: b.day }),
            `${scopeLabel(b)} · ${t('vendor.availability.since', { date: formatDate(b.since, lang, { day: 'numeric', month: 'short', year: 'numeric' }) })}`))}
        </ul>
      )}

      <h3 className="vx-subtitle">{t('vendor.availability.oneTime')}</h3>
      {oneTime.length === 0 ? <p className="vx-muted">{t('vendor.availability.noBlocks')}</p> : (
        <ul className="vx-blocks">
          {oneTime.map((b) => row(b, formatDate(b.date, lang, { weekday: 'short', day: 'numeric', month: 'short' }), scopeLabel(b)))}
        </ul>
      )}

      <form className="vx-blockform" onSubmit={add} noValidate>
        <h3 className="vx-subtitle">{t('vendor.availability.addBlock')}</h3>
        <div className="fx-field">
          <label className="fx-field__label" htmlFor="vx-block-date">{t('vendor.availability.date')}</label>
          <input id="vx-block-date" type="date" className="fx-input" required value={form.date} min={data.today}
            aria-invalid={errors.date ? true : undefined} aria-describedby={errors.date ? 'vx-block-date-msg' : undefined}
            onChange={(e) => setForm({ ...form, date: e.target.value })} />
          {errors.date && <span id="vx-block-date-msg" className="fx-field__error" role="alert">{errors.date}</span>}
        </div>
        <div className="fx-field">
          <label className="vx-check" htmlFor="vx-block-monthly">
            <input id="vx-block-monthly" type="checkbox" checked={form.repeat_monthly} aria-describedby="vx-block-monthly-hint"
              onChange={(e) => setForm({ ...form, repeat_monthly: e.target.checked })} />
            {t('vendor.availability.monthly')}
          </label>
          <span id="vx-block-monthly-hint" className="fx-field__hint">
            {day ? t('vendor.availability.monthlyHint', { day }) : t('vendor.availability.monthlyHintEmpty')}
            {form.repeat_monthly && day > 28 && ` ${t('vendor.availability.monthlySkip', { day })}`}
          </span>
        </div>
        <div className="fx-field">
          <label className="fx-field__label" htmlFor="vx-block-scope">{t('vendor.availability.scope')}</label>
          <select id="vx-block-scope" className="fx-input" value={form.scope} onChange={(e) => setForm({ ...form, scope: e.target.value })}>
            <option value="provider">{t('vendor.availability.scopeProvider')}</option>
            {data.services.map((s) => <option key={s.id} value={s.id}>{t('vendor.availability.scopeService', { service: pick(s) })}</option>)}
          </select>
        </div>
        <div className="fx-field">
          <label className="fx-field__label" htmlFor="vx-block-reason">{t('vendor.availability.reason')}</label>
          <input id="vx-block-reason" className="fx-input" maxLength={500} value={form.reason} onChange={(e) => setForm({ ...form, reason: e.target.value })} />
        </div>
        <Button type="submit" loading={guard.busy && !guard.pending} disabled={!form.date}>{t('vendor.availability.addBlock')}</Button>
      </form>
      <ImpactDialog guard={guard} />
      <ConfirmDialog open={Boolean(removing)} busy={busy} danger onConfirm={remove} onClose={() => setRemoving(null)}
        title={removing?.repeat_monthly ? t('vendor.availability.removeRuleTitle') : t('vendor.availability.removeTitle')}
        confirmLabel={t('vendor.availability.remove')} cancelLabel={t('vendor.availability.keep')}>
        {removing && (
          <p className="vx-muted">
            {removing.repeat_monthly
              ? t('vendor.availability.removeRuleText', { day: removing.day })
              : t('vendor.availability.removeText', { date: formatDate(removing.date, lang, { weekday: 'long', day: 'numeric', month: 'long' }) })}
            {' '}({scopeLabel(removing)})
          </p>
        )}
      </ConfirmDialog>
    </Panel>
  )
}

/*
 * Booking rules (2026-12-11): one section with "Add rule". A rule targets one service (its advance
 * notice and its own daily/weekly limits) or All services (an advance notice for every service,
 * and daily/weekly limits that count all services together). Rules are listed, can be edited or
 * removed, and every save shows the paid bookings it affects first.
 */
const hasServiceRule = (r) => r && ((r.advance_notice_days ?? 0) > 0 || r.daily_limit != null || r.weekly_limit != null)
const hasAllRule = (l) => l.max_daily_bookings != null || l.max_weekly_bookings != null || (l.advance_notice_days ?? 0) > 0

function RulesSection({ data }) {
  const { t, pick } = useI18n()
  const toast = useToast()
  const guard = useGuardedSave()
  const { refresh } = useVendorData()
  const [editing, setEditing] = useState(null) // { target: 'all' | service id, isNew }
  const [removing, setRemoving] = useState(null)
  const [busy, setBusy] = useState(false)

  const rules = [
    ...(hasAllRule(data.limits) ? [{ target: 'all', notice: data.limits.advance_notice_days, daily: data.limits.max_daily_bookings, weekly: data.limits.max_weekly_bookings }] : []),
    ...data.services.filter((s) => hasServiceRule(s.rule)).map((s) => ({ target: s.id, service: s, notice: s.rule.advance_notice_days, daily: s.rule.daily_limit, weekly: s.rule.weekly_limit })),
  ]
  const taken = new Set(rules.map((r) => String(r.target)))
  const free = [...(taken.has('all') ? [] : ['all']), ...data.services.filter((s) => !taken.has(String(s.id))).map((s) => String(s.id))]
  const name = (target) => (target === 'all' ? t('vendor.rules.all') : pick(data.services.find((s) => s.id === target) ?? {}))
  const value = (n, key) => (key === 'notice' && !n ? t('vendor.rules.noNotice') : n == null ? t('vendor.rules.none') : t(`vendor.rules.${key}N`, { n }))

  const save = (form, onError) => {
    const num = (v) => (v === '' || v == null ? null : Number(v))
    const done = () => { toast?.show(t('vendor.rules.saved')); setEditing(null) }
    if (form.target === 'all') {
      guard.save('patch', '/vendor/availability/limits', {
        advance_notice_days: num(form.notice), max_daily_bookings: num(form.daily), max_weekly_bookings: num(form.weekly),
      }, done, onError)
    } else {
      guard.save('patch', `/vendor/services/${form.target}/availability`, {
        advance_notice_days: num(form.notice) ?? 0, daily_limit: num(form.daily), weekly_limit: num(form.weekly),
      }, done, onError)
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      if (removing.target === 'all') {
        await api.patch('/vendor/availability/limits', { advance_notice_days: null, max_daily_bookings: null, max_weekly_bookings: null })
      } else {
        await api.patch(`/vendor/services/${removing.target}/availability`, { advance_notice_days: 0, daily_limit: null, weekly_limit: null })
      }
      toast?.show(t('vendor.rules.removed'))
      setRemoving(null)
      refresh()
    } catch (err) {
      toast?.error(readError(err, t('common.error')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <Panel title={t('vendor.rules.title')} id="vx-rules"
      action={free.length > 0 && <Button size="sm" onClick={() => setEditing({ target: free[0], isNew: true })}>{t('vendor.rules.add')}</Button>}>
      <p className="vx-muted">{t('vendor.rules.lead')}</p>
      {rules.length === 0 ? <Empty title={t('vendor.rules.empty')} /> : (
        <ul className="vx-rules">
          {rules.map((r) => (
            <li key={r.target} className="vx-rule">
              <div className="vx-rule__head">
                <strong>{name(r.target)}</strong>
                {r.target === 'all' && <span className="vx-pill">{t('vendor.rules.combined')}</span>}
              </div>
              <dl className="vx-rule__facts">
                <div><dt>{t('vendor.rules.notice')}</dt><dd>{value(r.notice, 'notice')}</dd></div>
                <div><dt>{r.target === 'all' ? t('vendor.rules.dailyAll') : t('vendor.rules.daily')}</dt><dd>{value(r.daily, 'daily')}</dd></div>
                <div><dt>{r.target === 'all' ? t('vendor.rules.weeklyAll') : t('vendor.rules.weekly')}</dt><dd>{value(r.weekly, 'weekly')}</dd></div>
              </dl>
              <div className="vx-rule__actions">
                <Button size="sm" variant="ghost" onClick={() => setEditing({ target: r.target, isNew: false })}>{t('vendor.rules.edit')}</Button>
                <Button size="sm" variant="quiet" onClick={() => setRemoving(r)}>{t('vendor.availability.remove')}</Button>
              </div>
            </li>
          ))}
        </ul>
      )}

      {editing && (
        <RuleForm key={`${editing.target}-${editing.isNew}`} editing={editing} data={data} free={free} name={name}
          rule={rules.find((r) => r.target === editing.target)} busy={guard.busy && !guard.pending}
          hidden={Boolean(guard.pending)} onSave={save} onClose={() => setEditing(null)} />
      )}
      <ImpactDialog guard={guard} />
      <ConfirmDialog open={Boolean(removing)} busy={busy} danger onConfirm={remove} onClose={() => setRemoving(null)}
        title={t('vendor.rules.removeTitle')} confirmLabel={t('vendor.availability.remove')} cancelLabel={t('vendor.availability.keep')}>
        {removing && <p className="vx-muted">{t(removing.target === 'all' ? 'vendor.rules.removeAll' : 'vendor.rules.removeText', { name: name(removing.target) })}</p>}
      </ConfirmDialog>
    </Panel>
  )
}

/* Add or edit one rule: choose the service (or All services) and its limits. */
function RuleForm({ editing, data, free, name, rule, busy, hidden, onSave, onClose }) {
  const { t } = useI18n()
  const toFields = (r) => ({ notice: r?.notice ?? '', daily: r?.daily ?? '', weekly: r?.weekly ?? '' })
  const [form, setForm] = useState({ target: editing.target, ...toFields(rule) })
  const [errors, setErrors] = useState({})
  const all = String(form.target) === 'all'
  const target = all ? 'all' : Number(form.target)

  const submit = (e) => {
    e.preventDefault()
    setErrors({})
    onSave({ ...form, target }, (err) => {
      const f = fieldErrors(err)
      setErrors({
        notice: f.advance_notice_days, daily: f.daily_limit ?? f.max_daily_bookings, weekly: f.weekly_limit ?? f.max_weekly_bookings,
        form: Object.keys(f).length ? null : readError(err, t('vendor.state.saveFailed')).message,
      })
    })
  }

  return (
    <Modal open={!hidden} onClose={busy ? () => {} : onClose} title={editing.isNew ? t('vendor.rules.addTitle') : t('vendor.rules.editTitle', { name: name(editing.target) })} closeLabel={t('nav.close')}>
      <form className="vx-stack vx-stack--tight" onSubmit={submit} noValidate>
        {errors.form && <p className="vx-notice vx-notice--error" role="alert">{errors.form}</p>}
        {editing.isNew && (
          <div className="fx-field">
            <label className="fx-field__label" htmlFor="vx-rule-target">{t('vendor.rules.appliesTo')}</label>
            <select id="vx-rule-target" className="fx-input" value={form.target} onChange={(e) => setForm({ ...form, target: e.target.value })}>
              {free.map((f) => <option key={f} value={f}>{f === 'all' ? t('vendor.rules.all') : name(Number(f))}</option>)}
            </select>
            <span className="fx-field__hint">{all ? t('vendor.rules.allHint') : t('vendor.rules.serviceHint')}</span>
          </div>
        )}
        {!editing.isNew && <p className="vx-muted">{all ? t('vendor.rules.allHint') : t('vendor.rules.serviceHint')}</p>}
        <NumberField id="vx-rule-notice" label={t('vendor.rules.notice')} hint={t('vendor.rules.noticeHint')} value={form.notice} onChange={(v) => setForm({ ...form, notice: v })} min={0} max={365} error={errors.notice} />
        <NumberField id="vx-rule-daily" label={all ? t('vendor.rules.dailyAll') : t('vendor.rules.daily')} hint={t('vendor.availability.noLimit')} value={form.daily} onChange={(v) => setForm({ ...form, daily: v })} min={1} error={errors.daily} />
        <NumberField id="vx-rule-weekly" label={all ? t('vendor.rules.weeklyAll') : t('vendor.rules.weekly')} hint={t('vendor.availability.noLimit')} value={form.weekly} onChange={(v) => setForm({ ...form, weekly: v })} min={1} error={errors.weekly} />
        <div className="vx-confirm__actions">
          <Button variant="ghost" onClick={onClose} disabled={busy}>{t('vendor.availability.cancelChange')}</Button>
          <Button type="submit" loading={busy}>{editing.isNew ? t('vendor.rules.add') : t('vendor.rules.save')}</Button>
        </div>
      </form>
    </Modal>
  )
}

function NumberField({ id, label, hint, value, onChange, min, max, error }) {
  return (
    <div className="fx-field">
      <label className="fx-field__label" htmlFor={id}>{label}</label>
      <input id={id} type="number" className="fx-input" dir="ltr" min={min} max={max} value={value}
        aria-invalid={error ? true : undefined} aria-describedby={`${id}-msg`} onChange={(e) => onChange(e.target.value)} />
      {error ? <span id={`${id}-msg`} className="fx-field__error" role="alert">{error}</span> : hint && <span id={`${id}-msg`} className="fx-field__hint">{hint}</span>}
    </div>
  )
}
