import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import '../vendor/chart.umd.js' // Chart.js 4.4.7, the same copy the previous admin used (sets window.Chart)
import { api } from '../../lib/api.js'
import { ErrorState, EmptyState, Icon, Money, Skeleton, STAGES, STAGE_LABELS, Stage, chips, errorMessage, fmt, isoDate, useAdmin, useFilters } from '../ui.jsx'
import { OrderDrawer } from './Money.jsx'

/* Dashboard — same KPIs, charts, date ranges and recent orders as the previous admin (dashboard.js). */

const FONT = 'Manrope'
function baseOptions(color) {
  return {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 450 },
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: color('--ink'), titleColor: '#fff', bodyColor: '#F1E4DC', padding: 10, cornerRadius: 6,
        titleFont: { family: FONT, weight: '600', size: 12.5 }, bodyFont: { family: FONT, size: 12.5 }, displayColors: false,
      },
    },
  }
}

function useChart(canvasRef, build, deps) {
  const chart = useRef(null)
  useEffect(() => {
    if (!canvasRef.current || !build) return undefined
    const config = build()
    if (chart.current) {
      chart.current.data = config.data
      chart.current.options = config.options
      chart.current.update()
    } else {
      chart.current = new window.Chart(canvasRef.current, config)
    }
    return undefined
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, deps)
  useEffect(() => () => chart.current?.destroy(), [])
}

export default function Dashboard() {
  const { currency } = useAdmin()
  const [f, set] = useFilters({ range: '30d' })
  const range = f.range
  const [customDraft, setCustomDraft] = useState({ date_from: f.date_from || '', date_to: f.date_to || '' })
  const [state, setState] = useState({ loading: true, error: null, data: null })
  const [tick, setTick] = useState(0)
  const [open, setOpen] = useState(null)
  const rootRef = useRef(null)
  const salesRef = useRef(null)
  const stagesRef = useRef(null)
  const today = isoDate(new Date())

  const query = range === 'custom' ? { range, date_from: f.date_from, date_to: f.date_to } : { range }
  const ready = range !== 'custom' || (f.date_from && f.date_to)
  useEffect(() => {
    if (!ready) return undefined
    let cancelled = false
    setState((s) => ({ ...s, loading: true, error: null }))
    api.get('/admin/dashboard', { params: query })
      .then(({ data }) => !cancelled && setState({ loading: false, error: null, data: data.data }))
      .catch((error) => !cancelled && setState({ loading: false, error, data: null }))
    return () => { cancelled = true }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [range, f.date_from, f.date_to, tick])

  const d = state.data
  const color = (name) => getComputedStyle(rootRef.current?.closest('.fa') ?? document.documentElement).getPropertyValue(name).trim()

  // ---- Paid sales over time (line)
  const series = d?.sales_series ?? []
  const hourly = d?.period.granularity === 'hour'
  const salesEmpty = d && series.every((p) => p.amount === 0)
  useChart(salesRef, d && (() => {
    const labels = series.map((p) => p.bucket)
    const values = series.map((p) => p.amount)
    const counts = series.map((p) => p.checkouts)
    const formatBucket = (b) => (hourly ? b.slice(11, 16) : new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short' }).format(new Date(`${b}T00:00:00`)))
    const ctx = salesRef.current.getContext('2d')
    const gradient = ctx.createLinearGradient(0, 0, 0, 280)
    gradient.addColorStop(0, 'rgba(164, 90, 107, 0.18)')
    gradient.addColorStop(1, 'rgba(164, 90, 107, 0)')
    const options = baseOptions(color)
    options.scales = {
      x: { grid: { display: false }, border: { color: color('--line') }, ticks: { color: color('--ink-3'), font: { family: FONT, size: 11.5 }, maxRotation: 0, autoSkipPadding: 18, callback: (v, i) => formatBucket(labels[i]) } },
      y: { beginAtZero: true, grid: { color: color('--line') }, border: { display: false }, ticks: { color: color('--ink-3'), font: { family: FONT, size: 11.5 }, maxTicksLimit: 5, callback: (v) => fmt.compact(v) }, title: { display: true, text: currency, color: color('--ink-3'), font: { family: FONT, size: 11 } } },
    }
    options.plugins.tooltip.callbacks = {
      title: (items) => { const b = labels[items[0].dataIndex]; return hourly ? `${fmt.date(b.slice(0, 10))}, ${b.slice(11, 16)}` : fmt.date(b) },
      label: (item) => `Paid sales: ${fmt.moneyText(item.raw, currency)}`,
      afterLabel: (item) => `${counts[item.dataIndex]} paid checkout${counts[item.dataIndex] === 1 ? '' : 's'}`,
    }
    return {
      type: 'line',
      data: { labels, datasets: [{ data: values, borderColor: color('--accent'), backgroundColor: gradient, fill: true, cubicInterpolationMode: 'monotone', borderWidth: 2, pointRadius: values.length > 40 ? 0 : 2.5, pointBackgroundColor: color('--accent'), pointHoverRadius: 5, pointHoverBackgroundColor: '#fff', pointHoverBorderWidth: 2 }] },
      options,
    }
  }), [d])

  // ---- Fulfillment status (horizontal bars)
  const rows = d?.fulfillment ?? []
  const total = rows.reduce((s, r) => s + r.count, 0)
  useChart(stagesRef, d && (() => {
    const options = baseOptions(color)
    options.indexAxis = 'y'
    options.interaction = { mode: 'nearest', intersect: true, axis: 'y' }
    options.scales = {
      x: { beginAtZero: true, grid: { color: color('--line') }, border: { display: false }, ticks: { precision: 0, color: color('--ink-3'), font: { family: FONT, size: 11.5 } }, title: { display: true, text: 'Bookings', color: color('--ink-3'), font: { family: FONT, size: 11 } } },
      y: { grid: { display: false }, border: { color: color('--line') }, ticks: { color: color('--ink-2'), font: { family: FONT, size: 12.5, weight: '500' } } },
    }
    options.plugins.tooltip.callbacks = { label: (item) => `${item.raw} booking${item.raw === 1 ? '' : 's'} (${total ? Math.round((item.raw / total) * 100) : 0}%)` }
    return {
      type: 'bar',
      data: { labels: rows.map((r) => STAGE_LABELS[r.status]), datasets: [{ data: rows.map((r) => r.count), backgroundColor: STAGES.map((_, i) => color(`--stage-${i + 1}`)), borderRadius: 3, barThickness: 22 }] },
      options,
    }
  }), [d])

  // ---- KPIs
  const sales = d?.cards.paid_sales
  let delta = null
  if (sales) {
    const current = Number(sales.amount)
    const previous = Number(sales.previous_amount)
    if (previous > 0) {
      const change = ((current - previous) / previous) * 100
      const cls = Math.abs(change) < 0.5 ? 'flat' : change > 0 ? 'up' : 'down'
      delta = <><span className={`delta ${cls}`} title="Compared with the previous period of the same length">{cls === 'up' ? '↑' : cls === 'down' ? '↓' : '→'} {Math.abs(change).toFixed(1)}%</span> vs previous period</>
    } else if (current > 0) delta = 'No sales in the previous period'
  }
  const tip = (text) => <span className="info-tip" title={text}><Icon name="info" /><span className="sr-only">{text}</span></span>
  const periodLabel = d && (d.period.from === d.period.to ? fmt.date(d.period.from) : `${fmt.date(d.period.from)} – ${fmt.date(d.period.to)}`)

  const pickRange = (r) => {
    if (r === 'custom') {
      const draft = customDraft.date_from ? customDraft : { date_from: isoDate(Date.now() - 13 * 864e5), date_to: today }
      setCustomDraft(draft)
      set({ range: 'custom' })
      return
    }
    set({ range: r, date_from: '', date_to: '' })
  }
  const applyCustom = (e) => {
    e.preventDefault()
    const to = e.currentTarget.elements.namedItem('date_to')
    if (!customDraft.date_from || !customDraft.date_to || customDraft.date_from > customDraft.date_to) {
      to.setCustomValidity('The end date must be on or after the start date.')
      to.reportValidity()
      to.setCustomValidity('')
      return
    }
    set({ range: 'custom', ...customDraft })
  }

  return (
    <div ref={rootRef}>
      <div className="dash-head">
        <p className="period" aria-live="polite">{periodLabel ? <>Showing <strong>{periodLabel}</strong></> : ' '}</p>
        <div className="dash-controls">
          <div className="segmented" role="group" aria-label="Date range">
            {[['today', 'Today'], ['7d', '7 days'], ['30d', '30 days'], ['90d', '90 days'], ['custom', 'Custom']].map(([r, text]) => (
              <button key={r} type="button" aria-pressed={range === r} onClick={() => pickRange(r)}>{text}</button>
            ))}
          </div>
          {range === 'custom' && (
            <form className="date-range" onSubmit={applyCustom}>
              <label className="sr-only" htmlFor="range-from">From</label>
              <input className="input" type="date" id="range-from" name="date_from" style={{ width: 148, height: 34 }} required max={today} value={customDraft.date_from} onChange={(e) => setCustomDraft({ ...customDraft, date_from: e.target.value })} />
              <span>to</span>
              <label className="sr-only" htmlFor="range-to">To</label>
              <input className="input" type="date" id="range-to" name="date_to" style={{ width: 148, height: 34 }} required max={today} value={customDraft.date_to} onChange={(e) => setCustomDraft({ ...customDraft, date_to: e.target.value })} />
              <button className="btn btn-dark btn-sm" type="submit">Apply</button>
            </form>
          )}
        </div>
      </div>

      <section className="kpis" aria-label="Key metrics" aria-busy={state.loading}>
        {state.error ? <div style={{ gridColumn: '1/-1' }}><ErrorState message={errorMessage(state.error)} onRetry={() => setTick((t) => t + 1)} /></div> : !d ? (
          ['Paid sales', 'Bookings needing follow-up', 'Vendor applications'].map((label, i) => (
            <div className="kpi" key={label}><span className="kpi-label">{label}</span><Skeleton w={i ? 'w-40' : 'w-60'} style={{ height: 30, margin: '6px 0' }} /><Skeleton w="w-80" /></div>
          ))
        ) : (
          <>
            <div className="kpi">
              <span className="kpi-label">Paid sales {tip('Sum of paid booking totals in the selected period. Each payment is counted once.')}</span>
              <span className="kpi-value"><span className="cur">{currency}</span>{fmt.number(sales.amount)}</span>
              <span className="kpi-meta">{fmt.integer(sales.checkouts)} paid checkout{sales.checkouts === 1 ? '' : 's'}{delta && <> · {delta}</>}</span>
            </div>
            <div className="kpi">
              <span className="kpi-label">Bookings needing follow-up {tip('Paid bookings that are not completed yet (not started, preparing, ready or in progress). Current total, not limited to the selected period.')}</span>
              <span className="kpi-value">{fmt.integer(d.cards.orders_needing_follow_up)}</span>
              <span className="kpi-meta">Paid bookings in progress</span>
              <Link className="kpi-link" to="/admin/orders?payment_status=paid">Monitor orders <Icon name="arrowRight" /></Link>
            </div>
            <div className="kpi">
              <span className="kpi-label">Vendor applications {tip('Vendor accounts waiting for approval.')}</span>
              <span className="kpi-value">{fmt.integer(d.cards.pending_vendor_applications)}</span>
              <span className="kpi-meta">{d.cards.pending_vendor_applications ? 'Awaiting your review' : 'No applications waiting'}</span>
              <Link className="kpi-link" to="/admin/vendors">Review applications <Icon name="arrowRight" /></Link>
            </div>
          </>
        )}
      </section>

      <div className="dash-grid">
        <section className="panel" aria-labelledby="sales-title">
          <div className="panel-head">
            <div>
              <h2 id="sales-title">Paid sales over time</h2>
              <p>Payments received {hourly ? 'per hour' : 'per day'}, counted once per checkout</p>
            </div>
            <div className="chart-legend"><span><i style={{ background: 'var(--accent)' }} /><span>Paid sales, {currency}</span></span></div>
          </div>
          <div className="panel-body">
            <div className="chart-box">
              <canvas ref={salesRef} role="img" aria-label="Line chart of paid sales over the selected period" />
              <div className="chart-empty" hidden={!salesEmpty}>No paid sales in this period yet.</div>
            </div>
          </div>
        </section>
        <section className="panel" aria-labelledby="fulfillment-title">
          <div className="panel-head">
            <div>
              <h2 id="fulfillment-title">Fulfillment status</h2>
              <p>Paid bookings from this period, by stage</p>
            </div>
          </div>
          <div className="panel-body">
            <div className="chart-box" style={{ height: 232 }}>
              <canvas ref={stagesRef} role="img" aria-label="Bar chart of bookings by fulfillment status" />
              <div className="chart-empty" hidden={!d || total > 0}>No paid bookings in this period.</div>
            </div>
            <div className="pipeline-total"><span>Total bookings</span><strong>{d ? fmt.integer(total) : '—'}</strong></div>
          </div>
        </section>
      </div>

      <section className="section" aria-labelledby="recent-title">
        <div className="section-head">
          <div>
            <h2 id="recent-title">Recent orders</h2>
            <p>Latest bookings. Select one to see its details.</p>
          </div>
          <Link className="btn btn-secondary btn-sm" to="/admin/orders">View all orders</Link>
        </div>
        <div className="panel">
          {d && d.recent_orders.length === 0 ? (
            <div className="list-state"><EmptyState title="No orders yet" text="Orders will appear here as soon as customers check out." /></div>
          ) : (
            <div className="table-wrap">
              <table className="table">
                <thead><tr><th scope="col">Reference</th><th scope="col">Customer</th><th scope="col" className="hide-sm">Date</th><th scope="col" className="num">Amount</th><th scope="col">Payment</th><th scope="col" className="hide-sm">Fulfillment</th></tr></thead>
                <tbody>
                  {!d ? Array.from({ length: 5 }, (_, r) => <tr key={r}>{Array.from({ length: 6 }, (__, i) => <td key={i}><Skeleton w={['w-80', 'w-60', 'w-40', 'w-60', 'w-25'][i % 5]} /></td>)}</tr>) : d.recent_orders.map((o) => (
                    <tr key={o.id} className="is-clickable" tabIndex={0} aria-label={`Open order ${o.reference}`} onClick={() => setOpen(o)} onKeyDown={(e) => { if (e.key === 'Enter') setOpen(o) }}>
                      <td><span className="ref">{o.reference}</span></td>
                      <td><div className="cell-main">{o.customer?.name || '—'}</div><div className="cell-sub">{o.service_name}{o.vendor && ` · ${o.vendor}`}</div></td>
                      <td className="hide-sm nowrap"><div>{fmt.date(o.created_at)}</div><div className="cell-sub">{fmt.time(o.created_at)}</div></td>
                      <td className="num"><Money value={o.total_amount} /></td>
                      <td>{chips.payment(o.payment_status)}</td>
                      <td className="hide-sm">{o.fulfillment_status ? <Stage status={o.fulfillment_status} /> : <span className="stage-none">—</span>}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>
      </section>
      {open && <OrderDrawer id={open.id} reference={open.reference} onClose={() => setOpen(null)} />}
    </div>
  )
}
