import { useParams } from 'react-router-dom'
import { useState } from 'react'
import { api } from '../../lib/api.js'
import { useApi } from '../../lib/useApi.js'
import {
  ActionMenu, DateRangeField, DetailPage, ListTable, Money, SearchField, SelectField, Stage, StatusButton, STATUS_BUTTON, ToolbarEnd,
  chips, fmt, useAdmin, useConfirm, useFilters, useList, useOpenRecord, useToast,
} from '../ui.jsx'

/* Customers and Vendors: tables with confirmations; each record opens on its own page (2026-12-11). */

export function Customers() {
  const toast = useToast()
  const [confirm, confirmEl] = useConfirm()
  const [f, set] = useFilters()
  const list = useList('/customers', f)
  const open = useOpenRecord()
  const filtered = ['search', 'status', 'date_from', 'date_to'].some((k) => f[k])

  const toggleStatus = (c) => {
    const disabling = c.is_active
    confirm({
      title: disabling ? `Disable ${c.name}?` : `Activate ${c.name}?`,
      text: disabling ? 'They will no longer be able to sign in or place orders. Their order history and reviews are kept.' : 'They will be able to sign in and place orders again.',
      confirmLabel: disabling ? 'Disable account' : 'Activate account',
      tone: disabling ? 'danger' : 'success',
      buttonClass: disabling ? STATUS_BUTTON.off : STATUS_BUTTON.on,
      action: async () => {
        const res = await api.patch(`/admin/customers/${c.id}/status`, { is_active: !disabling })
        toast(res.data.message)
        list.reload()
      },
    })
  }

  return (
    <>
      <section className="panel">
        <form className="toolbar" role="search" aria-label="Filter customers" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search customers" placeholder="Search by name, email or phone" value={f.search} onChange={(search) => set({ search })} />
          <SelectField id="f-status" label="Account status" value={f.status} onChange={(status) => set({ status })} options={[['', 'All statuses'], ['active', 'Active'], ['disabled', 'Disabled']]} />
          <DateRangeField id="f" label="Registration date" fromTitle="Registered from" toTitle="Registered to" from={f.date_from} to={f.date_to} onChange={set} />
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', status: '', date_from: '', date_to: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Customers"
          columns={7}
          head={<tr><th scope="col">Name</th><th scope="col" className="hide-sm">Email</th><th scope="col" className="hide-sm">Phone</th><th scope="col" className="hide-sm">Registered</th><th scope="col" className="num hide-sm">Bookings</th><th scope="col">Status</th><th scope="col" className="actions"><span className="sr-only">Actions</span></th></tr>}
          rowClass={(c) => (c.is_active ? '' : 'is-muted')}
          renderRow={(c) => (
            <>
              <td>
                <div className="cell-person">
                  <span className="avatar" aria-hidden="true">{fmt.initials(c.name)}</span>
                  <div style={{ minWidth: 0 }}><div className="cell-main">{c.name}</div><div className="cell-sub show-sm">{c.email}</div></div>
                </div>
              </td>
              <td className="hide-sm"><span className="cell-truncate" title={c.email}>{c.email}</span></td>
              <td className="hide-sm tabular">{c.phone || '—'}</td>
              <td className="hide-sm nowrap">{fmt.date(c.registered_at)}</td>
              <td className="num hide-sm">{fmt.integer(c.checkouts_count)}</td>
              <td>{chips.account(c.is_active)}</td>
              <td className="actions">
                <ActionMenu label={`Actions for ${c.name}`} items={[
                  { label: 'View details', icon: 'eye', onClick: () => open(`customers/${c.id}`) },
                  c.is_active
                    ? { label: 'Disable account', icon: 'ban', danger: true, onClick: () => toggleStatus(c) }
                    : { label: 'Activate account', icon: 'check', onClick: () => toggleStatus(c) },
                ]} />
              </td>
            </>
          )}
          onRowClick={(c) => open(`customers/${c.id}`)}
          empty={{ title: 'No customers yet', text: 'Customer accounts appear here once people sign up on Fiesta.' }}
          noResults={{ title: 'No customers match', text: 'Try a different name, email or phone, or clear the filters.' }}
          filtered={filtered}
          onClear={() => set({ search: '', status: '', date_from: '', date_to: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      {confirmEl}
    </>
  )
}

function VendorLogo({ v, size = '' }) {
  const [broken, setBroken] = useState(false)
  const url = /^(https:\/\/|\/storage\/)/i.test(v.business_logo_url || '') ? v.business_logo_url : null // uploaded (/storage/…) or an older link
  return (
    <span className={`vendor-logo ${size}`} aria-hidden="true">
      {fmt.initials(v.business_name || v.account_holder)}
      {url && !broken && <img src={url} alt="" loading="lazy" onError={() => setBroken(true)} />}
    </span>
  )
}

export function Vendors() {
  const toast = useToast()
  const { refresh } = useAdmin()
  const [confirm, confirmEl] = useConfirm()
  const [f, set] = useFilters()
  const tab = f.tab === 'vendors' || ['approved', 'rejected'].includes(f.approval) ? 'vendors' : 'applications'
  const query = tab === 'applications'
    ? { search: f.search, approval: 'pending', page: f.page }
    : { search: f.search, approval: f.approval || 'approved', status: f.status, page: f.page }
  const list = useList('/vendors', query)
  const pending = useList('/vendors', { approval: 'pending' }, { perPage: 5 })
  const count = pending.response ? pending.meta.total : '·'
  const open = useOpenRecord()
  const filtered = Boolean(f.search || (tab === 'vendors' && f.status))

  const select = (name) => set(name === 'vendors' ? { tab: 'vendors', approval: f.approval || 'approved' } : { tab: '', approval: '', status: '' })

  const run = (name, v) => {
    const cfg = VENDOR_ACTIONS[name](v)
    confirm({
      ...cfg,
      action: async () => {
        const res = await cfg.request()
        toast(res.data.message)
        if (name === 'approve' || name === 'reject') { pending.reload(); refresh() }
        list.reload()
      },
    })
  }
  return (
    <>
      <div className="tabs" role="tablist" aria-label="Vendor lists" onKeyDown={(e) => { if (['ArrowLeft', 'ArrowRight'].includes(e.key)) select(tab === 'applications' ? 'vendors' : 'applications') }}>
        <button className="tab" role="tab" aria-selected={tab === 'applications'} tabIndex={tab === 'applications' ? 0 : -1} onClick={() => select('applications')}>
          Applications <span className="tab-count">{count}</span>
        </button>
        <button className="tab" role="tab" aria-selected={tab === 'vendors'} tabIndex={tab === 'vendors' ? 0 : -1} onClick={() => select('vendors')}>Vendors</button>
      </div>
      <section className="panel" role="tabpanel">
        <form className="toolbar" role="search" aria-label="Filter vendors" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search vendors" placeholder="Search business, owner, email or city" value={f.search} onChange={(search) => set({ search })} />
          {tab === 'vendors' && (
            <>
              <SelectField id="f-approval" label="Approval status" value={f.approval || 'approved'} onChange={(approval) => set({ approval })} options={[['approved', 'Approved vendors'], ['rejected', 'Rejected applications']]} />
              <SelectField id="f-status" label="Account status" value={f.status} onChange={(status) => set({ status })} options={[['', 'Any account status'], ['active', 'Active'], ['disabled', 'Disabled']]} />
            </>
          )}
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', status: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Vendors"
          columns={7}
          head={<tr><th scope="col">Business</th><th scope="col" className="hide-sm">Account holder</th><th scope="col" className="hide-sm">City</th><th scope="col" className="hide-sm">Applied</th><th scope="col">Approval</th><th scope="col" className="hide-sm">Account</th><th scope="col" className="actions"><span className="sr-only">Actions</span></th></tr>}
          rowClass={(v) => (v.is_active ? '' : 'is-muted')}
          renderRow={(v) => (
            <>
              <td>
                <div className="cell-person">
                  <VendorLogo v={v} size="sm" />
                  <div style={{ minWidth: 0 }}><div className="cell-main">{v.business_name || 'Unnamed business'}</div><div className="cell-sub">{v.email}</div></div>
                </div>
              </td>
              <td className="hide-sm">{v.account_holder}</td>
              <td className="hide-sm">{v.business_city || '—'}</td>
              <td className="hide-sm nowrap">{fmt.date(v.applied_at)}</td>
              <td>{chips.approval(v.approval_status)}</td>
              <td className="hide-sm">{chips.account(v.is_active)}</td>
              <td className="actions">
                <ActionMenu label={`Actions for ${v.business_name || v.account_holder}`} items={[
                  { label: 'View details', icon: 'eye', onClick: () => open(`vendors/${v.id}`) },
                  v.approval_status !== 'approved' && { label: v.approval_status === 'rejected' ? 'Approve instead' : 'Approve', icon: 'check', onClick: () => run('approve', v) },
                  v.approval_status === 'pending' && { label: 'Reject application', icon: 'ban', danger: true, onClick: () => run('reject', v) },
                  v.approval_status === 'approved' && (v.is_active
                    ? { label: 'Disable vendor', icon: 'ban', danger: true, onClick: () => run('disable', v) }
                    : { label: 'Reactivate vendor', icon: 'check', onClick: () => run('reactivate', v) }),
                ]} />
              </td>
            </>
          )}
          onRowClick={(v) => open(`vendors/${v.id}`)}
          empty={{ title: 'Nothing here yet', text: 'No vendor accounts in this list.' }}
          noResults={{ title: 'No vendors match', text: 'Try another search term or adjust the filters.' }}
          filtered={filtered}
          onClear={() => set({ search: '', status: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      {confirmEl}
    </>
  )
}

/** /admin/customers/:id — the customer's full page (was a side drawer). */
export function CustomerPage() {
  const { id } = useParams()
  const toast = useToast()
  const open = useOpenRecord()
  const [confirm, confirmEl] = useConfirm()
  const res = useApi(`/admin/customers/${id}`)
  const d = res.data
  const c = d?.data

  const toggle = () => {
    const disabling = c.is_active
    confirm({
      title: disabling ? `Disable ${c.name}?` : `Activate ${c.name}?`,
      text: disabling ? 'They will no longer be able to sign in or place orders. Their order history and reviews are kept.' : 'They will be able to sign in and place orders again.',
      confirmLabel: disabling ? 'Disable account' : 'Activate account',
      tone: disabling ? 'danger' : 'success',
      buttonClass: disabling ? STATUS_BUTTON.off : STATUS_BUTTON.on,
      action: async () => {
        const r = await api.patch(`/admin/customers/${c.id}/status`, { is_active: !disabling })
        toast(r.data.message)
        res.reload()
      },
    })
  }

  return (
    <DetailPage
      section="Customers" sectionTo="/admin/customers" eyebrow="Customer" title={c?.name}
      chipsEl={c && chips.account(c.is_active)}
      actions={c && <StatusButton active={c.is_active} small={false} offLabel="Disable account" onLabel="Activate account" onClick={toggle} />}
      error={res.error} onRetry={res.reload} loading={!c}
    >
      {c && (
        <>
          <div className="stat-row">
            <div><span>Bookings</span><strong>{fmt.integer(d.summary.total_checkouts)}</strong></div>
            <div><span>Paid</span><strong>{fmt.integer(d.summary.paid_checkouts)}</strong></div>
            <div><span>Total paid</span><strong>{fmt.moneyText(d.summary.total_paid)}</strong></div>
            <div><span>Reviews</span><strong>{fmt.integer(d.summary.reviews_count)}</strong></div>
          </div>
          <div className="record-cols">
            <section className="detail-section">
              <h3>Profile</h3>
              <dl className="dl">
                <dt>Email</dt><dd>{c.email}</dd>
                <dt>Phone</dt><dd>{c.phone || '—'}</dd>
                <dt>Registered</dt><dd>{fmt.date(c.registered_at)}</dd>
                <dt>Last order</dt><dd>{d.summary.last_order_at ? fmt.date(d.summary.last_order_at) : 'No orders yet'}</dd>
                <dt>Role</dt><dd>Customer <span className="muted">· roles cannot be changed here</span></dd>
              </dl>
            </section>
            <section className="detail-section">
              <h3>Recent orders</h3>
              {d.recent_orders.length ? (
                <div className="suborder">
                  {d.recent_orders.map((o) => (
                    <button type="button" className="line-item" key={o.id} onClick={() => open(`orders/${o.id}`)} style={{ width: '100%', background: 'none', border: 0, borderBottom: '1px solid var(--line)', textAlign: 'left', cursor: 'pointer', font: 'inherit' }}>
                      <div><div className="title ref">{o.reference}</div><div className="meta"><span>{fmt.date(o.created_at)}</span>{chips.payment(o.payment_status)}</div></div>
                      <div className="right"><Money value={o.total_amount} /><div style={{ marginTop: 4 }}>{o.fulfillment_status && <Stage status={o.fulfillment_status} />}</div></div>
                    </button>
                  ))}
                </div>
              ) : <p className="muted">This customer has not placed any orders.</p>}
            </section>
          </div>
        </>
      )}
      {confirmEl}
    </DetailPage>
  )
}

/** Approve / reject / disable / reactivate, each confirmed first (shared by the list and the page). */
const VENDOR_ACTIONS = {
  approve: (v) => ({ title: `Approve ${v.business_name || v.account_holder}?`, text: 'The vendor will be able to publish services and receive orders on Fiesta.', confirmLabel: 'Approve vendor', tone: 'success', buttonClass: 'btn-success', request: () => api.patch(`/admin/vendors/${v.id}/approval`, { approval_status: 'approved' }) }),
  reject: (v) => ({ title: `Reject ${v.business_name || v.account_holder}?`, text: 'The application will move to Rejected applications. You can still approve it later if needed.', confirmLabel: 'Reject application', tone: 'danger', buttonClass: 'btn-danger', request: () => api.patch(`/admin/vendors/${v.id}/approval`, { approval_status: 'rejected' }) }),
  disable: (v) => ({ title: `Disable ${v.business_name || v.account_holder}?`, text: 'The vendor will not be able to sign in or receive new orders. Existing orders, earnings and reviews are kept.', confirmLabel: 'Disable vendor', tone: 'danger', buttonClass: STATUS_BUTTON.off, request: () => api.patch(`/admin/vendors/${v.id}/status`, { is_active: false }) }),
  reactivate: (v) => ({ title: `Reactivate ${v.business_name || v.account_holder}?`, text: 'The vendor will be able to sign in and receive orders again.', confirmLabel: 'Reactivate vendor', tone: 'success', buttonClass: STATUS_BUTTON.on, request: () => api.patch(`/admin/vendors/${v.id}/status`, { is_active: true }) }),
}

/** The buttons for a vendor's current state. run(name, vendor) confirms and performs one action. */
function vendorButtons(v, run, small = true) {
  const sm = small ? 'btn-sm' : ''
  const label = (text) => <>{text}<span className="sr-only"> {v.business_name || v.account_holder}</span></>
  if (v.approval_status === 'pending') {
    return (
      <>
        <button className={`btn ${sm} btn-ghost`} type="button" onClick={() => run('reject', v)}>{label('Reject')}</button>
        <button className={`btn ${sm} btn-success`} type="button" onClick={() => run('approve', v)}>{label('Approve')}</button>
      </>
    )
  }
  if (v.approval_status === 'rejected') return <button className={`btn ${sm} btn-secondary`} type="button" onClick={() => run('approve', v)}>{label('Approve instead')}</button>
  return <StatusButton active={v.is_active} small={small} onLabel="Reactivate" name={v.business_name || v.account_holder} onClick={() => run(v.is_active ? 'disable' : 'reactivate', v)} />
}

/** /admin/vendors/:id — the vendor's (or application's) full page. */
export function VendorPage() {
  const { id } = useParams()
  const toast = useToast()
  const { refresh } = useAdmin()
  const [confirm, confirmEl] = useConfirm()
  const res = useApi(`/admin/vendors/${id}`)
  const v = res.data?.data
  const summary = res.data?.summary

  const run = (name, vendor) => {
    const cfg = VENDOR_ACTIONS[name](vendor)
    confirm({
      ...cfg,
      action: async () => {
        const r = await cfg.request()
        toast(r.data.message)
        if (name === 'approve' || name === 'reject') refresh()
        res.reload()
      },
    })
  }

  return (
    <DetailPage
      section="Vendors" sectionTo="/admin/vendors"
      eyebrow={v?.approval_status === 'pending' ? 'Vendor application' : 'Vendor'}
      title={v ? v.business_name || v.account_holder : undefined}
      chipsEl={v && <>{chips.approval(v.approval_status)} {chips.account(v.is_active)}</>}
      actions={v && vendorButtons(v, run, false)}
      error={res.error} onRetry={res.reload} loading={!v}
    >
      {v && (
        <>
          <div className="vendor-hero">
            <VendorLogo v={v} />
            <div>
              <div className="cell-main" style={{ fontSize: 15 }}>{v.business_name || 'Unnamed business'}</div>
              <div className="cell-sub">{[v.business_city, `Applied ${fmt.date(v.applied_at)}`].filter(Boolean).join(' · ')}</div>
            </div>
          </div>
          {v.approval_status === 'approved' && (
            <div className="stat-row" style={{ marginTop: 20 }}>
              <div><span>Active services</span><strong>{fmt.integer(summary.active_services)}</strong></div>
              <div><span>Bookings</span><strong>{fmt.integer(summary.suborders)}</strong></div>
              <div><span>Completed</span><strong>{fmt.integer(summary.completed_suborders)}</strong></div>
              <div><span>Earnings</span><strong>{fmt.moneyText(summary.earnings_total)}</strong></div>
            </div>
          )}
          <div className="record-cols">
            <section className="detail-section">
              <h3>Business profile</h3>
              <dl className="dl">
                <dt>Business name</dt><dd>{v.business_name || '—'}</dd>
                <dt>City</dt><dd>{v.business_city || '—'}</dd>
                <dt>Address</dt><dd>{v.business_address || '—'}</dd>
              </dl>
              <p className="prose" style={{ marginTop: 14 }}>{v.business_description || 'No description provided.'}</p>
            </section>
            <section className="detail-section">
              <h3>Account holder</h3>
              <dl className="dl">
                <dt>Name</dt><dd>{v.account_holder}</dd>
                <dt>Email</dt><dd>{v.email}</dd>
                <dt>Phone</dt><dd>{v.phone || '—'}</dd>
                <dt>Account</dt><dd>{v.is_active ? 'Active' : 'Disabled'}</dd>
              </dl>
            </section>
          </div>
        </>
      )}
      {confirmEl}
    </DetailPage>
  )
}
