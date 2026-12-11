import { useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { api } from '../../lib/api.js'
import { useApi } from '../../lib/useApi.js'
import {
  DateRangeField, DetailPage, Icon, ListTable, Money, SearchField, SelectField, Stage, StatCard, TX_TYPES, ToolbarEnd,
  chips, fmt, isoDate, useAdmin, useFilters, useFormErrors, useList, useOpenRecord, useToast,
} from '../ui.jsx'

/*
 * Orders, Payments (new) and Finance — same markup and behaviour as the previous admin
 * (orders.js, order-drawer.js, finance.js). Paid orders are read-only, as before.
 * Orders and payout records open on their own pages (2026-12-11), not in drawers or dialogs.
 */

/** /admin/orders/:id — one booking (one order = one service from one vendor). */
export function OrderPage() {
  const { id } = useParams()
  const res = useApi(`/admin/orders/${id}`)
  const { currency } = useAdmin()
  const open = useOpenRecord()
  const data = res.data?.data
  const sub = data?.suborders ?? []
  const subTotal = sub.reduce((s, x) => s + Number(x.total_amount), 0)
  const consistent = data ? Math.abs(subTotal - Number(data.order.total_amount)) < 0.01 : true

  return (
    <DetailPage
      section="Orders" sectionTo="/admin/orders"
      eyebrow={data ? `Booking · ${sub.length} vendor${sub.length === 1 ? '' : 's'}` : 'Booking'}
      title={data?.order.reference}
      chipsEl={data && <>{chips.payment(data.order.payment_status)} {data.order.fulfillment_status && <Stage status={data.order.fulfillment_status} />}</>}
      error={res.error} onRetry={res.reload} loading={!data}
    >
        {data && (
          <>
            <div className="order-summary">
              <div><span>Placed</span><strong>{fmt.dateTime(data.order.created_at)}</strong></div>
              <div><span>Paid</span><strong>{data.order.paid_at ? fmt.dateTime(data.order.paid_at) : 'Not paid'}</strong></div>
              <div><span>Booking total</span><strong><Money value={data.order.total_amount} /></strong></div>
            </div>
            <div className="detail-grid" style={{ marginTop: 28 }}>
            <section className="detail-section">
              <h3>Customer</h3>
              <dl className="dl">
                <dt>Name</dt><dd>{data.customer.name || '—'}</dd>
                <dt>Email</dt><dd>{data.customer.email || '—'}</dd>
                <dt>Phone</dt><dd>{data.customer.phone || '—'}</dd>
              </dl>
            </section>
            <section className="detail-section">
              <h3>Event</h3>
              <dl className="dl">
                <dt>Area</dt><dd>{data.event.area || '—'}</dd>
                <dt>Address</dt><dd>{data.event.address || '—'}</dd>
                <dt>Event ends</dt><dd>{data.event.end_time || '—'}</dd>
                <dt>Location</dt><dd>{data.event.map_url ? <a href={data.event.map_url} target="_blank" rel="noreferrer">Open in Google Maps</a> : 'Not pinned'}</dd>
              </dl>
            </section>
            </div>
            <section className="detail-section">
              <h3>Customer payment</h3>
              <div className="suborder">
                {data.payments.length ? data.payments.map((p) => (
                  <div className="line-item" key={p.id}>
                    <div>
                      <div className="title">{fmt.label(p.method || 'Payment')}</div>
                      <div className="meta"><span className="ref">{p.reference || 'No reference'}</span><span>{fmt.dateTime(p.paid_at)}</span></div>
                    </div>
                    <div className="right"><Money value={p.amount} /><div style={{ marginTop: 4 }}>{chips.transaction(p.status)}</div></div>
                  </div>
                )) : <div className="line-item"><div className="meta">No customer payment has been recorded for this booking.</div></div>}
              </div>
            </section>
            <section className="detail-section">
              <h3>Vendor breakdown</h3>
              {sub.length ? sub.map((s, i) => (
                <article className="suborder" key={s.id}>
                  <header className="suborder-head">
                    <div className="who">
                      <strong>{s.vendor.business_name || s.vendor.name || 'Vendor'}</strong>
                      <span>Booking {i + 1} of {sub.length} · <span className="ref">{s.reference}</span></span>
                    </div>
                    <Stage status={s.status} />
                    <span><Money value={s.total_amount} /></span>
                  </header>
                  {s.items.map((item) => (
                    <div className="line-item" key={item.id}>
                      <div>
                        <div className="title">{item.service_name}</div>
                        <div className="meta">
                          {item.category && <span>{item.category}</span>}
                          <span>{item.pricing_method === 'duration' ? 'Hours' : 'Qty'} <strong className="tabular">{fmt.integer(item.quantity)}</strong> × {fmt.moneyText(item.unit_price, currency)}</span>
                          <span>Event {fmt.date(item.event_date)}</span>
                        </div>
                      </div>
                      <div className="right"><Money value={item.total_price} /><div style={{ marginTop: 4 }}><Stage status={item.status} /></div></div>
                    </div>
                  ))}
                </article>
              )) : <div className="note"><Icon name="info" /><span>This booking has no vendor part.</span></div>}
              <div className="order-total">
                <span className="muted">Customer paid once for this booking</span>
                <strong><Money value={data.order.total_amount} /></strong>
              </div>
              {!consistent && <div className="note warning" style={{ marginTop: 12 }}><Icon name="alert" /><span>Vendor parts add up to {fmt.moneyText(subTotal, currency)}, which differs from the booking total.</span></div>}
            </section>
            {data.same_checkout.length > 0 && (
              <section className="detail-section">
                <h3>Paid in the same checkout</h3>
                <div className="suborder">
                  {data.same_checkout.map((o) => (
                    <button type="button" className="line-item" key={o.id} onClick={() => open(`orders/${o.id}`)} style={{ width: '100%', background: 'none', border: 0, borderBottom: '1px solid var(--line)', textAlign: 'left', cursor: 'pointer', font: 'inherit' }}>
                      <div><div className="title">{o.service_name}</div><div className="meta"><span>{o.vendor}</span><span className="ref">{o.reference}</span></div></div>
                      <div className="right"><Money value={o.total_amount} /></div>
                    </button>
                  ))}
                </div>
              </section>
            )}
            <div className="note" style={{ marginTop: 22 }}><Icon name="lock" /><span>Paid orders cannot be edited or cancelled here. Each vendor updates the fulfillment status of their own booking, and only the vendor can cancel it (with a full refund).</span></div>
          </>
        )}
    </DetailPage>
  )
}

const PAYMENT_OPTIONS = [['', 'Any payment status'], ['paid', 'Paid'], ['refunded', 'Refunded']]
const STAGE_OPTIONS = [['', 'Any fulfillment status'], ['active', 'Pending to prepare'], ['prepare', 'Preparing'], ['ready', 'Ready'], ['delivered', 'Delivered']]

export function Orders() {
  const [f, set] = useFilters()
  const { order, ...query } = f
  const list = useList('/orders', query)
  const open = useOpenRecord()
  const filtered = ['search', 'payment_status', 'fulfillment_status', 'date_from', 'date_to'].some((k) => f[k])
  // Older links: /admin/orders?order=123 now opens that order's page.
  if (order && /^\d+$/.test(order)) return <Navigate to={`/admin/orders/${order}`} replace />

  return (
    <>
      <section className="panel">
        <form className="toolbar" role="search" aria-label="Filter orders" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search orders" placeholder="Search by reference, customer, vendor or service" value={f.search} onChange={(search) => set({ search })} />
          <SelectField id="f-payment" label="Payment status" value={f.payment_status} onChange={(v) => set({ payment_status: v })} options={PAYMENT_OPTIONS} />
          <SelectField id="f-fulfillment" label="Fulfillment status" value={f.fulfillment_status} onChange={(v) => set({ fulfillment_status: v })} options={STAGE_OPTIONS} />
          <DateRangeField id="f" label="Order date" fromTitle="Placed from" toTitle="Placed to" from={f.date_from} to={f.date_to} onChange={set} />
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', payment_status: '', fulfillment_status: '', date_from: '', date_to: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Bookings"
          columns={6}
          head={<tr><th scope="col">Booking</th><th scope="col">Customer</th><th scope="col" className="hide-sm">Placed</th><th scope="col" className="num">Amount</th><th scope="col">Payment</th><th scope="col" className="hide-sm">Fulfillment</th></tr>}
          renderRow={(o) => (
            <>
              <td><span className="ref">{o.reference}</span><div className="cell-sub">{o.service_name}{o.vendor && ` · ${o.vendor}`}</div></td>
              <td><div className="cell-main">{o.customer?.name || '—'}</div><div className="cell-sub hide-sm">{o.customer?.email || ''}</div></td>
              <td className="hide-sm nowrap"><div>{fmt.date(o.created_at)}</div><div className="cell-sub">{fmt.time(o.created_at)}</div></td>
              <td className="num"><Money value={o.total_amount} /></td>
              <td>{chips.payment(o.payment_status)}</td>
              <td className="hide-sm">{o.fulfillment_status ? <Stage status={o.fulfillment_status} /> : <span className="stage-none">—</span>}</td>
            </>
          )}
          onRowClick={(o) => open(`orders/${o.id}`)}
          rowLabel={(o) => `Open order ${o.reference}`}
          empty={{ title: 'No orders yet', text: 'Bookings will appear here as soon as customers place orders.' }}
          noResults={{ title: 'No orders match', text: 'Try another reference or customer name, or widen the date range.' }}
          filtered={filtered}
          onClear={() => set({ search: '', payment_status: '', fulfillment_status: '', date_from: '', date_to: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      <p className="hint" style={{ marginTop: 12 }}>Each row is one booking: one service from one vendor. Bookings the customer paid for together share a checkout, shown inside each booking.</p>
    </>
  )
}

/** New page, in the same style as Finance: Stripe card payments and refunds. */
export function Payments() {
  const { currency } = useAdmin()
  // Paid by default, so the totals are money actually collected (pending = a Stripe page opened but not paid).
  const [f, set] = useFilters({ type: 'customer_payment', status: 'paid' })
  const list = useList('/transactions', f)
  const open = useOpenRecord()
  const openOrder = (o) => open(`orders/${o.checkout_id ?? o.id}`)
  const totals = list.response?.totals ?? {}
  const filtered = ['search', 'date_from', 'date_to'].some((k) => f[k])

  return (
    <>
      {/* Independent totals (2026-12-07). They follow the filters below; select one to switch type. */}
      <section className="stat-grid" aria-label="Totals for these filters">
        <StatCard icon="payments" tone="rose" label="Customer payments" loading={!list.response} pressed={f.type === 'customer_payment'} onClick={() => set({ type: 'customer_payment' })}
          value={fmt.moneyText(totals.customer_payment, currency)} meta={f.status ? `Status: ${fmt.label(f.status)}` : 'All statuses except failed (includes unpaid checkouts)'} />
        <StatCard icon="refund" tone="lavender" label="Refunds" loading={!list.response} pressed={f.type === 'refund'} onClick={() => set({ type: 'refund' })}
          value={fmt.moneyText(totals.refund, currency)} meta="Returned to the customer's card" />
        <StatCard icon="coins" tone="sage" label="Net collected" loading={!list.response}
          value={fmt.moneyText(Number(totals.customer_payment || 0) - Number(totals.refund || 0), currency)} meta="Customer payments minus refunds, same filters" />
      </section>
      <section className="panel">
        <form className="toolbar" role="search" aria-label="Filter payments" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search payments" placeholder="Search reference, order or vendor" value={f.search} onChange={(search) => set({ search })} />
          <SelectField id="f-status" label="Status" value={f.status} onChange={(status) => set({ status })} options={[['', 'Any status'], ['paid', 'Paid'], ['pending', 'Pending'], ['failed', 'Failed']]} />
          <DateRangeField id="f" label="Payment date" from={f.date_from} to={f.date_to} onChange={set} />
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', date_from: '', date_to: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Payments"
          columns={7}
          head={<tr><th scope="col">Booking</th><th scope="col">Customer</th><th scope="col" className="hide-sm">Vendor</th><th scope="col" className="num">Amount</th><th scope="col">Status</th><th scope="col" className="hide-sm">Method &amp; reference</th><th scope="col" className="hide-sm">Date</th></tr>}
          renderRow={(t) => (
            <>
              <td>{t.order ? <><button className="btn btn-sm btn-ghost ref" type="button" onClick={(e) => { e.stopPropagation(); openOrder(t.order) }} style={{ padding: '0 6px', marginLeft: -6 }}>{t.order.reference}</button><div className="cell-sub">{t.order.service}</div></> : <span className="muted">—</span>}</td>
              <td><div className="cell-main">{t.order?.customer || '—'}</div></td>
              <td className="hide-sm">{t.vendor ? (t.vendor.business_name || t.vendor.name) : <span className="muted">—</span>}</td>
              <td className="num"><Money value={t.amount} /></td>
              <td>{chips.transaction(t.status)}</td>
              <td className="hide-sm"><div>{fmt.label(t.payment_method || '—')}</div>{t.reference && <div className="cell-sub ref" style={{ fontWeight: 500 }}>{t.reference}</div>}</td>
              <td className="hide-sm nowrap"><div>{fmt.date(t.paid_at || t.created_at)}</div><div className="cell-sub">{t.paid_at ? 'Paid' : 'Created'}</div></td>
            </>
          )}
          onRowClick={(t) => t.order && openOrder(t.order)}
          empty={{ title: f.type === 'refund' ? 'No refunds recorded' : 'No payments recorded', text: f.type === 'refund' ? 'Refunds appear here when a vendor cancels a paid booking or a slot was taken before payment.' : 'Card payments appear here once customers pay through Stripe.' }}
          noResults={{ title: 'No payments match', text: 'Try another reference, status or date range.' }}
          filtered={filtered}
          onClear={() => set({ search: '', date_from: '', date_to: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      <div className="note" style={{ marginTop: 16, maxWidth: 820 }}><Icon name="info" /><span>Payments are created by Stripe Checkout and confirmed by Stripe&apos;s webhook; they cannot be edited here. Refunds are issued automatically when a vendor cancels a paid booking.</span></div>
    </>
  )
}

/** /admin/finance/payouts/:id — record a completed (or failed) vendor payout (was a dialog). */
export function PayoutPage() {
  const { id } = useParams()
  const { currency } = useAdmin()
  const toast = useToast()
  const navigate = useNavigate()
  const res = useApi(`/admin/transactions/${id}`)
  const tx = res.data?.data
  const { submit, fieldError, invalid } = useFormErrors()
  const [busy, setBusy] = useState(false)
  const [v, setV] = useState({ status: 'paid', payment_method: 'Bank transfer', paid_at: isoDate(new Date()), transaction_reference: '', confirm_transfer_completed: false })
  const vendor = tx?.vendor?.business_name || tx?.vendor?.name || 'vendor'
  // An available vendor earning is paid out by recording its completed transfer (2026-12-11);
  // an older pending payout record can still be marked paid or failed.
  const isEarning = tx?.type === 'vendor_earning'
  const recordable = tx && (isEarning ? tx.status === 'available' : tx.type === 'vendor_payout' && ['pending', 'available'].includes(tx.status))
  const save = async (e) => {
    e.preventDefault()
    setBusy(true)
    const { status, ...transfer } = v
    const r = isEarning
      ? await submit(() => api.post(`/admin/transactions/${id}/pay-out`, transfer))
      : await submit(() => api.patch(`/admin/transactions/${id}/payout`, status === 'paid' ? v : { status: 'failed' }))
    setBusy(false)
    if (r) { toast(r.data.message); navigate('/admin/finance?type=vendor_payout') }
  }
  return (
    <DetailPage
      section="Finance" sectionTo="/admin/finance" eyebrow="Vendor payout" title={tx ? `Record transfer to ${vendor}` : undefined}
      chipsEl={tx && chips.transaction(tx.status)} error={res.error} onRetry={res.reload} loading={!tx}
    >
      {tx && (
        <>
          <div className="stat-row">
            <div><span>Amount</span><strong>{fmt.moneyText(tx.amount, currency)}</strong></div>
            <div><span>Vendor</span><strong style={{ fontSize: 18 }}>{vendor}</strong></div>
            <div><span>Order</span><strong className="ref" style={{ fontSize: 18 }}>{tx.order?.reference ?? '—'}</strong></div>
          </div>
          {!recordable ? (
            <div className="note" style={{ marginTop: 24 }}><Icon name="lock" /><span>
              {isEarning
                ? (tx.status === 'pending' ? 'This earning becomes available once the booking is delivered; it can be paid out then.' : `This earning is ${fmt.label(tx.status)} and cannot be paid out.`)
                : `This transaction is ${fmt.label(tx.status)}; only a pending or available vendor payout can be recorded.`}
            </span></div>
          ) : (
            <form className="record-form" style={{ marginTop: 28 }} noValidate onSubmit={save}>
              <p className="muted" style={{ marginTop: 0 }}>
                Record this only after the money has actually been transferred.
                {isEarning && ' Saving creates the vendor payout record and marks this earning as paid.'}
              </p>
              {isEarning && fieldError('status')}
              {!isEarning && <fieldset className="field" style={{ border: 0, padding: 0, margin: 0 }}>
                <legend className="label" style={{ marginBottom: 6 }}>Outcome</legend>
                <div className="choice">
                  {[['paid', 'Transfer completed'], ['failed', 'Transfer failed']].map(([val, text]) => (
                    <label key={val}><input className="sr-only" type="radio" name="status" value={val} checked={v.status === val} onChange={() => setV({ ...v, status: val })} /><span>{text}</span></label>
                  ))}
                </div>
                {fieldError('status')}
              </fieldset>}
              {v.status === 'paid' && (
                <div>
                  <div className="field-row" style={{ marginTop: 16 }}>
                    <div className="field">
                      <label className="label" htmlFor="p-method">Payout method</label>
                      <input className="input" id="p-method" maxLength={100} placeholder="e.g. Bank transfer" value={v.payment_method} onChange={(e) => setV({ ...v, payment_method: e.target.value })} {...invalid('payment_method')} />
                      {fieldError('payment_method')}
                    </div>
                    <div className="field">
                      <label className="label" htmlFor="p-date">Date completed</label>
                      <input className="input" id="p-date" type="date" max={isoDate(new Date())} value={v.paid_at} onChange={(e) => setV({ ...v, paid_at: e.target.value })} {...invalid('paid_at')} />
                      {fieldError('paid_at')}
                    </div>
                  </div>
                  <div className="field">
                    <label className="label" htmlFor="p-ref">Transfer reference</label>
                    <input className="input" id="p-ref" maxLength={255} placeholder="Reference from the bank statement" autoComplete="off" value={v.transaction_reference} onChange={(e) => setV({ ...v, transaction_reference: e.target.value })} {...invalid('transaction_reference')} />
                    {fieldError('transaction_reference')}
                  </div>
                  <div className="field">
                    <label className="checkbox"><input type="checkbox" checked={v.confirm_transfer_completed} onChange={(e) => setV({ ...v, confirm_transfer_completed: e.target.checked })} /> I confirm this transfer has been completed and the reference is correct.</label>
                    {fieldError('confirm_transfer_completed')}
                  </div>
                </div>
              )}
              <div className="form-actions">
                <button className="btn btn-secondary" type="button" onClick={() => navigate(-1)}>Cancel</button>
                <button className={`btn btn-dark${busy ? ' is-loading' : ''}`} type="submit" disabled={busy}>Save record</button>
              </div>
            </form>
          )}
        </>
      )}
    </DetailPage>
  )
}

const FIN_ICONS = { customer_payment: ['payments', 'rose'], platform_commission: ['percent', 'lavender'], vendor_earning: ['vendors', 'sage'], vendor_payout: ['send', 'gold'] }
/* What each total contains when no status filter is set (failed transactions are left out). */
const FIN_META = {
  customer_payment: 'Money customers paid for their bookings (refunds are listed separately)',
  platform_commission: 'Pending until the booking is completed, then available',
  vendor_earning: 'Owed to vendors: pending, then available after completion',
  vendor_payout: 'Recorded payouts, pending and paid',
}

export function Finance() {
  const { currency } = useAdmin()
  const [f, set] = useFilters()
  const list = useList('/transactions', f)
  const vendors = useApi('/admin/vendors/options')
  const open = useOpenRecord()
  const totals = list.response?.totals ?? {}
  const filtered = ['search', 'type', 'status', 'vendor_id', 'date_from', 'date_to'].some((k) => f[k])
  const CELLS = [['customer_payment', 'Customer payments'], ['platform_commission', 'Platform commission'], ['vendor_earning', 'Vendor earnings'], ['vendor_payout', 'Vendor payouts']]

  return (
    <>
      {/* Independent financial totals (2026-12-07): same totals as before; select one to filter by its type. */}
      <section className="stat-grid stat-grid--4" aria-label="Totals by transaction type (select to filter)">
        {CELLS.map(([type, text]) => (
          <StatCard key={type} icon={FIN_ICONS[type][0]} tone={FIN_ICONS[type][1]} label={text} loading={!list.response}
            pressed={f.type === type} onClick={() => set({ type: f.type === type ? '' : type })}
            value={fmt.moneyText(totals[type], currency)}
            meta={f.status ? `Status: ${fmt.label(f.status)}` : FIN_META[type]} />
        ))}
      </section>
      <p className="hint fin-hint">Totals follow the filters below and leave out failed transactions unless you filter by status. Select a total to show only that type.</p>
      <section className="panel">
        <form className="toolbar" role="search" aria-label="Filter transactions" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search transactions" placeholder="Search reference, order or vendor" value={f.search} onChange={(search) => set({ search })} />
          <SelectField id="f-type" label="Type" value={f.type} onChange={(type) => set({ type })} options={[['', 'All types'], ...CELLS, ['refund', 'Refunds']]} />
          <SelectField id="f-status" label="Status" value={f.status} onChange={(status) => set({ status })} options={[['', 'Any status'], ['pending', 'Pending'], ['available', 'Available'], ['paid', 'Paid'], ['failed', 'Failed']]} />
          <SelectField id="f-vendor" label="Vendor" value={f.vendor_id} onChange={(vendor_id) => set({ vendor_id })} options={[['', 'All vendors'], ...(vendors.data?.data ?? []).map((x) => [String(x.id), x.label])]} />
          <DateRangeField id="f" label="Transaction date" from={f.date_from} to={f.date_to} onChange={set} />
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', type: '', status: '', vendor_id: '', date_from: '', date_to: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Financial transactions"
          columns={8}
          head={<tr><th scope="col">Type</th><th scope="col">Order</th><th scope="col" className="hide-sm">Vendor</th><th scope="col" className="num">Amount</th><th scope="col">Status</th><th scope="col" className="hide-sm">Method &amp; reference</th><th scope="col" className="hide-sm">Date</th><th scope="col" className="actions"><span className="sr-only">Actions</span></th></tr>}
          renderRow={(t) => (
            <>
              <td className="nowrap"><div className="cell-main">{TX_TYPES[t.type] || t.type}</div></td>
              <td>{t.order ? <button className="btn btn-sm btn-ghost ref" type="button" onClick={() => open(`orders/${t.order.checkout_id}`)} style={{ padding: '0 6px', marginLeft: -6 }}>{t.order.reference}</button> : <span className="muted">—</span>}</td>
              <td className="hide-sm">{t.vendor ? (t.vendor.business_name || t.vendor.name) : <span className="muted">—</span>}</td>
              <td className="num"><Money value={t.amount} /></td>
              <td>{chips.transaction(t.status)}</td>
              <td className="hide-sm"><div>{t.payment_method || '—'}</div>{t.reference && <div className="cell-sub ref" style={{ fontWeight: 500 }}>{t.reference}</div>}</td>
              <td className="hide-sm nowrap"><div>{fmt.date(t.paid_at || t.created_at)}</div><div className="cell-sub">{t.paid_at ? 'Paid' : 'Created'}</div></td>
              <td className="actions">
                {/* Available earnings are paid out here; older pending payout records can still be closed. */}
                {((t.type === 'vendor_earning' && t.status === 'available') || (t.type === 'vendor_payout' && ['pending', 'available'].includes(t.status)))
                  && <button className="btn btn-sm btn-secondary" type="button" onClick={() => open(`finance/payouts/${t.id}`)}>Record transfer</button>}
              </td>
            </>
          )}
          empty={{ title: 'No transactions recorded', text: 'Payments, commission, earnings and payouts will appear here once orders are paid.' }}
          noResults={{ title: 'No transactions match', text: 'Try another type, status, vendor or date range.' }}
          filtered={filtered}
          onClear={() => set({ search: '', type: '', status: '', vendor_id: '', date_from: '', date_to: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      <div className="note" style={{ marginTop: 16, maxWidth: 820 }}><Icon name="info" /><span>Customer payments are taken through Stripe; vendor payouts are not automated. A vendor earning becomes available once its booking is delivered: transfer it outside Fiesta, then use “Record transfer” on that earning with the transfer reference. This creates the vendor payout and marks the earning as paid.</span></div>
    </>
  )
}
