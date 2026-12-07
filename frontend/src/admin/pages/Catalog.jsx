import { useState } from 'react'
import { api } from '../../lib/api.js'
import { useApi } from '../../lib/useApi.js'
import {
  ActionMenu, Drawer, Icon, ListTable, Modal, Money, SearchField, SelectField, Stars, STATUS_BUTTON, ToolbarEnd,
  chips, fmt, useConfirm, useFilters, useFormErrors, useList, useToast,
} from '../ui.jsx'

/* Categories & event types (as before) and the new Services page in the same style. */

const SECTIONS = {
  categories: { endpoint: '/categories', singular: 'category', plural: 'categories', title: 'Category', prefix: 'c_', countLabel: 'Services' },
  'event-types': { endpoint: '/event-types', singular: 'event type', plural: 'event types', title: 'Event type', prefix: 'e_', countLabel: 'Linked services' },
}

function Editor({ cfg, record, onClose, onSaved }) {
  const toast = useToast()
  const { submit, fieldError, invalid, setErrors } = useFormErrors()
  const [busy, setBusy] = useState(false)
  const [v, setV] = useState({ name: record?.name ?? '', description: record?.description ?? '' })
  const save = async (e) => {
    e.preventDefault()
    if (!v.name.trim()) return setErrors({ name: 'Enter a name.' })
    setBusy(true)
    const body = { name: v.name.trim(), description: v.description.trim() || null }
    const res = await submit(() => (record ? api.put(`/admin${cfg.endpoint}/${record.id}`, body) : api.post(`/admin${cfg.endpoint}`, body)))
    setBusy(false)
    if (res) { toast(res.data.message); onSaved() }
  }
  return (
    <Modal
      title={record ? `Edit ${cfg.singular}` : `New ${cfg.singular}`}
      onClose={onClose}
      foot={<><button className="btn btn-secondary" type="button" onClick={onClose}>Cancel</button><button className={`btn btn-primary${busy ? ' is-loading' : ''}`} type="submit" form="taxonomy-form" disabled={busy}>{record ? 'Save changes' : `Create ${cfg.singular}`}</button></>}
    >
      <form id="taxonomy-form" noValidate onSubmit={save}>
        <div className="field">
          <label className="label" htmlFor="t-name">Name</label>
          <input className="input" id="t-name" maxLength={150} required autoFocus value={v.name} onChange={(e) => setV({ ...v, name: e.target.value })} {...invalid('name')} />
          {fieldError('name')}
        </div>
        <div className="field">
          <label className="label" htmlFor="t-description">Description <span className="optional">(optional)</span></label>
          <textarea className="textarea" id="t-description" maxLength={1000} rows={3} value={v.description} onChange={(e) => setV({ ...v, description: e.target.value })} {...invalid('description')} />
          {fieldError('description')}
          <span className="hint">Shown to vendors when they choose a {cfg.singular}.</span>
        </div>
      </form>
    </Modal>
  )
}

function TaxonomyPanel({ id, cfg, hidden }) {
  const toast = useToast()
  const [confirm, confirmEl] = useConfirm()
  const [f, set] = useFilters({}, cfg.prefix)
  const list = useList(cfg.endpoint, f, { perPage: 20, enabled: !hidden })
  const [editing, setEditing] = useState(null)
  const filtered = Boolean(f.search || f.status)

  const toggle = (row) => {
    const deactivating = row.is_active
    const used = row.services_count
    confirm({
      title: `${deactivating ? 'Deactivate' : 'Activate'} “${row.name}”?`,
      text: deactivating
        ? `It will no longer be offered for new services.${used ? ` ${used} existing service${used === 1 ? '' : 's'} keep their link, and order history is not affected.` : ''}`
        : 'It will be available again when vendors set up services.',
      confirmLabel: deactivating ? 'Deactivate' : 'Activate',
      tone: deactivating ? 'danger' : 'success',
      buttonClass: deactivating ? STATUS_BUTTON.off : STATUS_BUTTON.on,
      action: async () => {
        const res = await api.patch(`/admin${cfg.endpoint}/${row.id}/status`, { is_active: !deactivating })
        toast(res.data.message)
        list.reload()
      },
    })
  }

  return (
    <section className="panel" id={id} role="tabpanel" hidden={hidden}>
      <form className="toolbar" role="search" aria-label={`Filter ${cfg.plural}`} onSubmit={(e) => e.preventDefault()}>
        <SearchField id={`${cfg.prefix}search`} label={`Search ${cfg.plural}`} placeholder={`Search ${cfg.plural}`} value={f.search} onChange={(search) => set({ search })} />
        <SelectField id={`${cfg.prefix}status`} label="Status" value={f.status} onChange={(status) => set({ status })} options={[['', 'All statuses'], ['active', 'Active'], ['inactive', 'Inactive']]} />
        <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', status: '' })}>
          <button className="btn btn-primary" type="button" onClick={() => setEditing('new')}><Icon name="plus" />New {cfg.singular}</button>
        </ToolbarEnd>
      </form>
      {!hidden && (
        <ListTable
          list={list}
          caption={cfg.title}
          columns={5}
          head={<tr><th scope="col">{cfg.title}</th><th scope="col" className="num">{cfg.countLabel}</th><th scope="col">Status</th><th scope="col" className="hide-sm">Last updated</th><th scope="col" className="actions"><span className="sr-only">Actions</span></th></tr>}
          rowClass={(r) => (r.is_active ? '' : 'is-muted')}
          renderRow={(r) => (
            <>
              <td><div className="cell-main">{r.name}</div>{r.description && <div className="cell-sub clamp-2">{r.description}</div>}</td>
              <td className="num">{fmt.integer(r.services_count)}</td>
              <td>{chips.activeFlag(r.is_active)}</td>
              <td className="hide-sm nowrap">{fmt.date(r.updated_at)}</td>
              <td className="actions">
                <ActionMenu label={`Actions for ${r.name}`} items={[
                  { label: 'Edit', icon: 'edit', onClick: () => setEditing(r) },
                  r.is_active
                    ? { label: 'Deactivate', icon: 'ban', danger: true, onClick: () => toggle(r) }
                    : { label: 'Activate', icon: 'check', onClick: () => toggle(r) },
                ]} />
              </td>
            </>
          )}
          empty={{ title: `No ${cfg.plural} yet`, text: `Create the first ${cfg.singular} so vendors can describe their services.` }}
          noResults={{ title: 'Nothing matches', text: 'Try another search or clear the status filter.' }}
          filtered={filtered}
          onClear={() => set({ search: '', status: '' })}
          onPage={(page) => set({ page })}
        />
      )}
      {editing && <Editor cfg={cfg} record={editing === 'new' ? null : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); list.reload() }} />}
      {confirmEl}
    </section>
  )
}

export function Catalog() {
  const [f, set] = useFilters()
  const tab = f.tab === 'event-types' ? 'event-types' : 'categories'
  const select = (key) => set({ tab: key === 'categories' ? '' : key, page: f.page })
  return (
    <>
      <div className="tabs" role="tablist" aria-label="Catalog lists" onKeyDown={(e) => { if (['ArrowLeft', 'ArrowRight'].includes(e.key)) select(tab === 'categories' ? 'event-types' : 'categories') }}>
        <button className="tab" role="tab" aria-selected={tab === 'categories'} tabIndex={tab === 'categories' ? 0 : -1} aria-controls="panel-categories" onClick={() => select('categories')}>Categories</button>
        <button className="tab" role="tab" aria-selected={tab === 'event-types'} tabIndex={tab === 'event-types' ? 0 : -1} aria-controls="panel-event-types" onClick={() => select('event-types')}>Event types</button>
      </div>
      <TaxonomyPanel id="panel-categories" cfg={SECTIONS.categories} hidden={tab !== 'categories'} />
      <TaxonomyPanel id="panel-event-types" cfg={SECTIONS['event-types']} hidden={tab !== 'event-types'} />
      <div className="note" style={{ marginTop: 16, maxWidth: 760 }}>
        <Icon name="info" />
        <span>Categories and event types are never deleted, because services and past orders refer to them. Deactivate one to stop it being offered for new services. Services link to event types many-to-many; vendors manage their own services (see Services).</span>
      </div>
    </>
  )
}

/** New page: every vendor's services (read-only monitoring, same table and drawer style). */
export function Services() {
  const [f, set] = useFilters()
  const list = useList('/services', f)
  const categories = useApi('/admin/categories', { per_page: 100 })
  const vendors = useApi('/admin/vendors/options')
  const [open, setOpen] = useState(null)
  const filtered = ['search', 'category_id', 'vendor_id', 'status'].some((k) => f[k])

  return (
    <>
      <section className="panel">
        <form className="toolbar" role="search" aria-label="Filter services" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search services" placeholder="Search by service or vendor name" value={f.search} onChange={(search) => set({ search })} />
          <SelectField id="f-category" label="Category" value={f.category_id} onChange={(category_id) => set({ category_id })} options={[['', 'All categories'], ...(categories.data?.data ?? []).map((c) => [String(c.id), c.name])]} />
          <SelectField id="f-vendor" label="Vendor" value={f.vendor_id} onChange={(vendor_id) => set({ vendor_id })} options={[['', 'All vendors'], ...(vendors.data?.data ?? []).map((v) => [String(v.id), v.label])]} />
          <SelectField id="f-status" label="Status" value={f.status} onChange={(status) => set({ status })} options={[['', 'All statuses'], ['bookable', 'Bookable'], ['active', 'Active'], ['inactive', 'Inactive']]} />
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', category_id: '', vendor_id: '', status: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Services"
          columns={7}
          head={<tr><th scope="col">Service</th><th scope="col" className="hide-sm">Vendor</th><th scope="col" className="hide-sm">Category</th><th scope="col" className="num">Price</th><th scope="col" className="num hide-sm">Bookings</th><th scope="col" className="hide-sm">Rating</th><th scope="col">Status</th></tr>}
          rowClass={(s) => (s.is_active ? '' : 'is-muted')}
          renderRow={(s) => (
            <>
              <td>
                <div className="cell-person">
                  <span className="vendor-logo sm" aria-hidden="true">{fmt.initials(s.name)}{s.image && <img src={s.image} alt="" loading="lazy" />}</span>
                  <div style={{ minWidth: 0 }}><div className="cell-main">{s.name}</div><div className="cell-sub show-sm">{s.vendor?.name}</div></div>
                </div>
              </td>
              <td className="hide-sm">{s.vendor?.name || '—'}</td>
              <td className="hide-sm">{s.category?.name || '—'}{s.category && !s.category.is_active && <div className="cell-sub">Category inactive</div>}</td>
              <td className="num"><Money value={s.price} /><div className="cell-sub">{s.pricing_unit || fmt.label(s.pricing_method)}</div></td>
              <td className="num hide-sm">{fmt.integer(s.bookings_count)}</td>
              <td className="hide-sm">{s.rating ? <><Stars rating={Math.round(s.rating)} /><div className="cell-sub">{s.rating} · {s.reviews_count} review{s.reviews_count === 1 ? '' : 's'}</div></> : <span className="muted">No reviews</span>}</td>
              <td>{chips.bookable(s)}</td>
            </>
          )}
          onRowClick={(s) => setOpen(s)}
          empty={{ title: 'No services yet', text: 'Services appear here once vendors publish them.' }}
          noResults={{ title: 'No services match', text: 'Try another name, category, vendor or status.' }}
          filtered={filtered}
          onClear={() => set({ search: '', category_id: '', vendor_id: '', status: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      <div className="note" style={{ marginTop: 16, maxWidth: 820 }}>
        <Icon name="info" />
        <span>Vendors manage their own services; this page is read-only. “Bookable” means the service, its category and its vendor are all active and approved. To stop a service from being booked, deactivate its category or disable the vendor.</span>
      </div>
      {open && (
        <Drawer onClose={() => setOpen(null)} eyebrow="Service" title={open.name} chipsEl={chips.bookable(open)}>
          {open.image && <img src={open.image} alt="" style={{ width: '100%', aspectRatio: '16 / 9', objectFit: 'cover', borderRadius: 'var(--radius-lg)', marginBottom: 20 }} />}
          <div className="stat-row">
            <div><span>Price</span><strong>{fmt.moneyText(open.price)}</strong></div>
            <div><span>Bookings</span><strong>{fmt.integer(open.bookings_count)}</strong></div>
            <div><span>Reviews</span><strong>{fmt.integer(open.reviews_count)}</strong></div>
            <div><span>Rating</span><strong>{open.rating ?? '—'}</strong></div>
          </div>
          <section className="detail-section" style={{ marginTop: 24 }}>
            <h3>Details</h3>
            <dl className="dl">
              <dt>Name</dt><dd>{open.name}</dd>
              {open.name_ar && <><dt>Arabic name</dt><dd dir="rtl">{open.name_ar}</dd></>}
              <dt>Vendor</dt><dd>{open.vendor?.name || '—'}</dd>
              <dt>Category</dt><dd>{open.category?.name || '—'}{open.category && !open.category.is_active && <span className="muted"> · inactive</span>}</dd>
              <dt>Pricing</dt><dd>{open.pricing_unit || fmt.label(open.pricing_method)}</dd>
              <dt>Service</dt><dd>{open.is_active ? 'Active' : 'Inactive'}</dd>
              <dt>Added</dt><dd>{fmt.date(open.created_at)}</dd>
            </dl>
          </section>
          <div className="note" style={{ marginTop: 22 }}><Icon name="lock" /><span>Services are managed by their vendor. Admin actions on a single service are not available in the API yet.</span></div>
        </Drawer>
      )}
    </>
  )
}
