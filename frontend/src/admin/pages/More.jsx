import { useState } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router-dom'
import { useApi } from '../../lib/useApi.js'
import { api } from '../../lib/api.js'
import {
  ActionMenu, DateRangeField, DetailPage, Icon, ListTable, SearchField, SelectField, Stars, ToolbarEnd,
  chips, fmt, useAdmin, useConfirm, useFilters, useFormErrors, useList, useOpenRecord, useToast,
} from '../ui.jsx'

/* Reviews and Profile. A review opens on its own page (2026-12-11). */

/** Hide or restore a review, confirmed first. */
function reviewAction(confirm, toast, r, after) {
  const hiding = !r.is_hidden
  confirm({
    title: hiding ? 'Hide this review?' : 'Restore this review?',
    text: hiding ? `The review by ${r.customer.name} will no longer be shown on Fiesta. The record is kept and can be restored.` : 'The review will be visible on Fiesta again.',
    confirmLabel: hiding ? 'Hide review' : 'Restore review',
    tone: hiding ? 'danger' : 'success',
    buttonClass: hiding ? 'btn-danger' : 'btn-success',
    action: async () => {
      const res = hiding ? await api.delete(`/admin/reviews/${r.id}`) : await api.patch(`/admin/reviews/${r.id}/restore`)
      toast(res.data.message)
      after?.()
    },
  })
}

export function Reviews() {
  const toast = useToast()
  const [confirm, confirmEl] = useConfirm()
  const [f, set] = useFilters({ visibility: 'visible' })
  const list = useList('/reviews', f)
  const open = useOpenRecord()
  const filtered = ['search', 'rating', 'date_from', 'date_to'].some((k) => f[k])
  const act = (r) => reviewAction(confirm, toast, r, list.reload)

  return (
    <>
      <section className="panel">
        <form className="toolbar" role="search" aria-label="Filter reviews" onSubmit={(e) => e.preventDefault()}>
          <SearchField id="f-search" label="Search reviews" placeholder="Search by customer or service" value={f.search} onChange={(search) => set({ search })} />
          <SelectField id="f-rating" label="Rating" value={f.rating} onChange={(rating) => set({ rating })} options={[['', 'Any rating'], ['5', '5 stars'], ['4', '4 stars'], ['3', '3 stars'], ['2', '2 stars'], ['1', '1 star']]} />
          <SelectField id="f-visibility" label="Visibility" value={f.visibility} onChange={(visibility) => set({ visibility })} options={[['visible', 'Visible reviews'], ['hidden', 'Hidden reviews'], ['all', 'All reviews']]} />
          <DateRangeField id="f" label="Review date" from={f.date_from} to={f.date_to} onChange={set} />
          <ToolbarEnd list={list} filtered={filtered} onClear={() => set({ search: '', rating: '', date_from: '', date_to: '' })} />
        </form>
        <ListTable
          list={list}
          caption="Reviews"
          columns={6}
          head={<tr><th scope="col">Customer</th><th scope="col">Service</th><th scope="col">Rating</th><th scope="col" className="hide-sm">Review</th><th scope="col" className="hide-sm">Date</th><th scope="col" className="actions"><span className="sr-only">Actions</span></th></tr>}
          rowClass={(r) => (r.is_hidden ? 'is-muted' : '')}
          renderRow={(r) => (
            <>
              <td><div className="cell-main">{r.customer.name || '—'}</div>{r.is_hidden && <div style={{ marginTop: 4 }}>{chips.visibility(true)}</div>}</td>
              <td><div>{r.service.name || '—'}</div><div className="cell-sub">{r.service.vendor || ''}</div></td>
              <td><Stars rating={r.rating} /></td>
              <td className="hide-sm"><div className="clamp-2">{r.comment || <span className="muted">No written review</span>}</div></td>
              <td className="hide-sm nowrap">{fmt.date(r.created_at)}</td>
              <td className="actions">
                <ActionMenu label={`Actions for the review by ${r.customer.name}`} items={[
                  { label: 'View review', icon: 'eye', onClick: () => open(`reviews/${r.id}`) },
                  r.is_hidden
                    ? { label: 'Restore review', icon: 'eye', onClick: () => act(r) }
                    : { label: 'Hide review', icon: 'eyeOff', danger: true, onClick: () => act(r) },
                ]} />
              </td>
            </>
          )}
          onRowClick={(r) => open(`reviews/${r.id}`)}
          empty={{ title: 'No reviews here', text: 'Reviews appear after customers rate services they have received.' }}
          noResults={{ title: 'No reviews match', text: 'Try another customer, service, rating or date range.' }}
          filtered={filtered}
          onClear={() => set({ search: '', rating: '', date_from: '', date_to: '' })}
          onPage={(page) => set({ page })}
        />
      </section>
      <p className="hint" style={{ marginTop: 12 }}>Reviews can only be written by the customer who bought the service, after that booking is completed (checked on the server). Hiding a review keeps the record and can be undone.</p>
      {confirmEl}
    </>
  )
}

/** /admin/reviews/:id — one review (hidden ones included), with Hide / Restore. */
export function ReviewPage() {
  const { id } = useParams()
  const toast = useToast()
  const [confirm, confirmEl] = useConfirm()
  const res = useApi(`/admin/reviews/${id}`)
  const r = res.data?.data
  return (
    <DetailPage
      section="Reviews" sectionTo="/admin/reviews" eyebrow="Review" title={r ? (r.service.name || 'Review') : undefined}
      chipsEl={r && <><Stars rating={r.rating} /> {chips.visibility(r.is_hidden)}</>}
      actions={r && (r.is_hidden
        ? <button className="btn btn-secondary" type="button" onClick={() => reviewAction(confirm, toast, r, res.reload)}><Icon name="eye" />Restore</button>
        : <button className="btn btn-ghost" type="button" onClick={() => reviewAction(confirm, toast, r, res.reload)}><Icon name="eyeOff" />Hide</button>)}
      error={res.error} onRetry={res.reload} loading={!r}
    >
      {r && (
        <div className="record-cols" style={{ marginTop: -34 }}>
          <section className="detail-section">
            <h3>Review</h3>
            <blockquote style={{ margin: 0, padding: '16px 18px', background: 'var(--surface-2)', border: '1px solid var(--line)', borderRadius: 'var(--radius)', fontSize: 15, lineHeight: 1.6 }}>
              {r.comment || <span className="muted">The customer left a rating without a written review.</span>}
            </blockquote>
          </section>
          <section className="detail-section">
            <h3>Details</h3>
            <dl className="dl">
              <dt>Customer</dt><dd>{r.customer.name || '—'}</dd>
              <dt>Service</dt><dd>{r.service.name || '—'}</dd>
              <dt>Vendor</dt><dd>{r.service.vendor || '—'}</dd>
              <dt>Order</dt><dd><span className="ref">{r.order_reference || '—'}</span></dd>
              <dt>Rating</dt><dd>{r.rating} out of 5</dd>
              <dt>Written</dt><dd>{fmt.dateTime(r.created_at)}</dd>
              {r.is_hidden && <><dt>Hidden</dt><dd>{fmt.dateTime(r.hidden_at)}</dd></>}
            </dl>
          </section>
        </div>
      )}
      {confirmEl}
    </DetailPage>
  )
}

const METER_COLORS = ['#E8DDD3', 'var(--danger)', 'var(--warning)', '#8FA889', 'var(--success)']

export function Settings() {
  const { admin, setAdmin } = useAdmin()
  const toast = useToast()
  const location = useLocation()
  const navigate = useNavigate()
  const section = location.hash === '#security' ? 'security' : 'profile'
  const show = (name) => navigate({ hash: name === 'profile' ? '' : name }, { replace: true })

  const profile = useFormErrors()
  const [p, setP] = useState({ name: admin.name || '', email: admin.email || '', phone: admin.phone || '' })
  const [pBusy, setPBusy] = useState(false)
  const saveProfile = async (e) => {
    e.preventDefault()
    setPBusy(true)
    const res = await profile.submit(() => api.put('/admin/profile', { name: p.name.trim(), email: p.email.trim(), phone: p.phone.trim() || null }))
    setPBusy(false)
    if (res) { setAdmin(res.data.data); toast(res.data.message) }
  }

  const password = useFormErrors()
  const empty = { current_password: '', password: '', password_confirmation: '' }
  const [w, setW] = useState(empty)
  const [wBusy, setWBusy] = useState(false)
  const score = [w.password.length >= 8, /[a-z]/.test(w.password) && /[A-Z]/.test(w.password), /\d/.test(w.password), w.password.length >= 12 || /[^A-Za-z0-9]/.test(w.password)].filter(Boolean).length
  const savePassword = async (e) => {
    e.preventDefault()
    setWBusy(true)
    const res = await password.submit(() => api.put('/admin/profile/password', w))
    setWBusy(false)
    if (res) { setW(empty); toast(res.data.message) }
  }
  const onTabsKey = (e) => {
    if (!['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight'].includes(e.key)) return
    e.preventDefault()
    show(section === 'profile' ? 'security' : 'profile')
  }

  return (
    <div className="settings-layout">
      <div className="settings-nav" role="tablist" aria-label="Settings sections" aria-orientation="vertical" onKeyDown={onTabsKey}>
        <button role="tab" aria-selected={section === 'profile'} tabIndex={section === 'profile' ? 0 : -1} onClick={() => show('profile')}><Icon name="user" />Admin profile</button>
        <button role="tab" aria-selected={section === 'security'} tabIndex={section === 'security' ? 0 : -1} onClick={() => show('security')}><Icon name="lock" />Password</button>
      </div>
      <div>
        <section className="panel settings-card" role="tabpanel" hidden={section !== 'profile'}>
          <div className="panel-head profile-head">
            <span className="profile-avatar" aria-hidden="true">{fmt.initials(admin.name)}</span>
            <div><h2>Admin profile</h2><p>Your name and contact details as shown to other admins.</p></div>
          </div>
          <div className="panel-body">
            <form noValidate onSubmit={saveProfile} onReset={(e) => { e.preventDefault(); setP({ name: admin.name || '', email: admin.email || '', phone: admin.phone || '' }) }}>
              <div className="field-row">
                <div className="field">
                  <label className="label" htmlFor="p-name">Full name</label>
                  <input className="input" id="p-name" autoComplete="name" maxLength={255} required value={p.name} onChange={(e) => setP({ ...p, name: e.target.value })} {...profile.invalid('name')} />
                  {profile.fieldError('name')}
                </div>
                <div className="field">
                  <label className="label" htmlFor="p-phone">Phone <span className="optional">(optional)</span></label>
                  <input className="input" id="p-phone" type="tel" autoComplete="tel" maxLength={30} value={p.phone} onChange={(e) => setP({ ...p, phone: e.target.value })} {...profile.invalid('phone')} />
                  {profile.fieldError('phone')}
                </div>
              </div>
              <div className="field">
                <label className="label" htmlFor="p-email">Email address</label>
                <input className="input" id="p-email" type="email" autoComplete="email" maxLength={255} required value={p.email} onChange={(e) => setP({ ...p, email: e.target.value })} {...profile.invalid('email')} />
                {profile.fieldError('email')}
                <span className="hint">You sign in with this email.</span>
              </div>
              <div className="field">
                <span className="label">Role</span>
                <div><span className="chip chip-accent chip-plain">Administrator</span> <span className="hint">Roles cannot be changed from your profile.</span></div>
              </div>
              <div className="form-actions">
                <button className="btn btn-secondary" type="reset">Discard changes</button>
                <button className={`btn btn-dark${pBusy ? ' is-loading' : ''}`} type="submit" disabled={pBusy}>Save profile</button>
              </div>
            </form>
          </div>
        </section>
        <section className="panel settings-card" role="tabpanel" hidden={section !== 'security'}>
          <div className="panel-head"><div><h2>Change password</h2><p>Changing your password signs out your other browser sessions.</p></div></div>
          <div className="panel-body">
            <form noValidate onSubmit={savePassword}>
              <div className="field">
                <label className="label" htmlFor="s-current">Current password</label>
                <input className="input" id="s-current" type="password" autoComplete="current-password" required value={w.current_password} onChange={(e) => setW({ ...w, current_password: e.target.value })} {...password.invalid('current_password')} />
                {password.fieldError('current_password')}
              </div>
              <div className="field-row">
                <div className="field">
                  <label className="label" htmlFor="s-new">New password</label>
                  <input className="input" id="s-new" type="password" autoComplete="new-password" required aria-describedby="pw-rules" value={w.password} onChange={(e) => setW({ ...w, password: e.target.value })} {...password.invalid('password')} />
                  <div className="password-meter" aria-hidden="true">{[0, 1, 2, 3].map((i) => <i key={i} style={{ background: w.password && i < score ? METER_COLORS[score] : undefined }} />)}</div>
                  {password.fieldError('password')}
                </div>
                <div className="field">
                  <label className="label" htmlFor="s-confirm">Confirm new password</label>
                  <input className="input" id="s-confirm" type="password" autoComplete="new-password" required value={w.password_confirmation} onChange={(e) => setW({ ...w, password_confirmation: e.target.value })} {...password.invalid('password_confirmation')} />
                  {password.fieldError('password_confirmation')}
                </div>
              </div>
              <p className="hint" id="pw-rules" style={{ marginTop: 10 }}>At least 8 characters, with upper and lower case letters and a number.</p>
              <div className="form-actions">
                <button className={`btn btn-dark${wBusy ? ' is-loading' : ''}`} type="submit" disabled={wBusy}>Update password</button>
              </div>
            </form>
          </div>
        </section>
      </div>
    </div>
  )
}
