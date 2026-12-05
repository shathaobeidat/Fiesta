import { api } from '../api.js';
import {
  mountShell, createList, bindFilters, openDrawer, confirmAction, toast, esc, fmt, chips, icons, errorState, state, updateBadges,
} from '../ui.js';

await mountShell();

const params = new URLSearchParams(location.search);
let tab = params.get('tab') === 'vendors' || ['approved', 'rejected'].includes(params.get('approval')) ? 'vendors' : 'applications';

const form = document.getElementById('filters');
const vendorsOnly = form.querySelector('[data-vendors-only]');
const readFilters = bindFilters(form, () => list.load(true));

const list = createList({
  endpoint: '/vendors',
  ignoreKeys: ['tab', 'approval'],
  table: document.getElementById('vendors-table'),
  columns: 7,
  filters: () => {
    const f = readFilters();
    return tab === 'applications'
      ? { tab, search: f.search, approval: 'pending' }
      : { tab, search: f.search, approval: f.approval || 'approved', status: f.status };
  },
  empty: { title: 'Nothing here yet', text: 'No vendor accounts in this list.' },
  noResults: { title: 'No vendors match', text: 'Try another search term or adjust the filters.' },
  renderRow,
  onRowClick: (v) => openVendor(v.id),
  onLoaded: (response, rows) => {
    if (tab === 'applications') setCount(response.meta?.total ?? rows.length);
    document.querySelectorAll('#vendors-table [data-action]').forEach((btn) => btn.addEventListener('click', () => {
      const vendor = rows.find((r) => r.id === Number(btn.dataset.id));
      runAction(btn.dataset.action, vendor, () => list.refresh());
    }));
  },
});

setCount(state.meta.pending_vendor_applications ?? 0);
selectTab(tab, false);

document.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => selectTab(button.dataset.tab)));
document.querySelector('[role="tablist"]').addEventListener('keydown', (e) => {
  if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
  const next = tab === 'applications' ? 'vendors' : 'applications';
  selectTab(next);
  document.querySelector(`[data-tab="${next}"]`).focus();
});

function selectTab(name, reload = true) {
  tab = name;
  document.querySelectorAll('[data-tab]').forEach((b) => {
    const on = b.dataset.tab === name;
    b.setAttribute('aria-selected', String(on));
    b.tabIndex = on ? 0 : -1;
  });
  document.getElementById('vendor-panel').setAttribute('aria-labelledby', `tab-${name}`);
  vendorsOnly.hidden = name !== 'vendors';
  vendorsOnly.style.display = name === 'vendors' ? 'contents' : 'none';
  if (name === 'vendors' && !form.approval.value) form.approval.value = 'approved';
  if (name === 'applications') form.status.value = '';
  list.load(reload);
}

function setCount(n) {
  document.getElementById('count-applications').textContent = n;
  updateBadges({ ...state.meta, pending_vendor_applications: n });
}

function logo(v, size = '') {
  const url = /^https?:\/\//i.test(v.business_logo_url || '') ? v.business_logo_url : null;
  const initials = esc(fmt.initials(v.business_name || v.account_holder));
  return url
    ? `<span class="vendor-logo ${size}">${initials}<img src="${esc(url)}" alt="" loading="lazy" onerror="this.remove()"></span>`
    : `<span class="vendor-logo ${size}" aria-hidden="true">${initials}</span>`;
}

function actionButtons(v, small = true) {
  const sm = small ? 'btn-sm' : '';
  const label = (text) => `${text}<span class="sr-only"> ${esc(v.business_name || v.account_holder)}</span>`;
  if (v.approval_status === 'pending') {
    return `<button class="btn ${sm} btn-ghost" type="button" data-action="reject" data-id="${v.id}">${label('Reject')}</button>
            <button class="btn ${sm} btn-success" type="button" data-action="approve" data-id="${v.id}">${label('Approve')}</button>`;
  }
  if (v.approval_status === 'rejected') {
    return `<button class="btn ${sm} btn-secondary" type="button" data-action="approve" data-id="${v.id}">${label('Approve instead')}</button>`;
  }
  return v.is_active
    ? `<button class="btn ${sm} btn-ghost" type="button" data-action="disable" data-id="${v.id}">${label('Disable')}</button>`
    : `<button class="btn ${sm} btn-secondary" type="button" data-action="reactivate" data-id="${v.id}">${label('Reactivate')}</button>`;
}

function renderRow(v) {
  return `
    <tr class="${v.is_active ? '' : 'is-muted'}">
      <td>
        <div class="cell-person">
          ${logo(v, 'sm')}
          <div style="min-width:0">
            <div class="cell-main">${esc(v.business_name || 'Unnamed business')}</div>
            <div class="cell-sub">${esc(v.email)}</div>
          </div>
        </div>
      </td>
      <td class="hide-sm">${esc(v.account_holder)}</td>
      <td class="hide-sm">${esc(v.business_city || '—')}</td>
      <td class="hide-sm nowrap">${fmt.date(v.applied_at)}</td>
      <td>${chips.approval(v.approval_status)}</td>
      <td class="hide-sm">${chips.account(v.is_active)}</td>
      <td class="actions"><div style="display:inline-flex;gap:6px">${actionButtons(v)}</div></td>
    </tr>`;
}

const ACTIONS = {
  approve: (v) => ({
    title: `Approve ${v.business_name || v.account_holder}?`,
    text: 'The vendor will be able to publish services and receive orders on Fiesta.',
    confirmLabel: 'Approve vendor', tone: 'success', buttonClass: 'btn-success',
    request: () => api(`/vendors/${v.id}/approval`, { method: 'PATCH', body: { approval_status: 'approved' } }),
  }),
  reject: (v) => ({
    title: `Reject ${v.business_name || v.account_holder}?`,
    text: 'The application will move to Rejected applications. You can still approve it later if needed.',
    confirmLabel: 'Reject application', tone: 'danger', buttonClass: 'btn-danger',
    request: () => api(`/vendors/${v.id}/approval`, { method: 'PATCH', body: { approval_status: 'rejected' } }),
  }),
  disable: (v) => ({
    title: `Disable ${v.business_name || v.account_holder}?`,
    text: 'The vendor will not be able to sign in or receive new orders. Existing orders, earnings and reviews are kept.',
    confirmLabel: 'Disable vendor', tone: 'danger', buttonClass: 'btn-danger',
    request: () => api(`/vendors/${v.id}/status`, { method: 'PATCH', body: { is_active: false } }),
  }),
  reactivate: (v) => ({
    title: `Reactivate ${v.business_name || v.account_holder}?`,
    text: 'The vendor will be able to sign in and receive orders again.',
    confirmLabel: 'Reactivate vendor', tone: 'success', buttonClass: 'btn-success',
    request: () => api(`/vendors/${v.id}/status`, { method: 'PATCH', body: { is_active: true } }),
  }),
};

function runAction(name, vendor, after) {
  const cfg = ACTIONS[name](vendor);
  return confirmAction({
    ...cfg,
    action: async () => {
      const res = await cfg.request();
      toast(res.message);
      if (name === 'approve' || name === 'reject') {
        const me = await api('/me');
        state.meta = me.meta;
        setCount(me.meta.pending_vendor_applications);
      }
      after?.(res.data);
    },
  });
}

function openVendor(id) {
  const drawer = openDrawer({ eyebrow: 'Vendor', title: 'Loading…' });

  const load = async () => {
    try {
      render(await api(`/vendors/${id}`));
    } catch (error) {
      drawer.set({ bodyHtml: errorState(error.message) });
      drawer.body().querySelector('[data-retry]')?.addEventListener('click', load);
    }
  };

  const render = ({ data: v, summary }) => {
    drawer.set({
      eyebrow: v.approval_status === 'pending' ? 'Vendor application' : 'Vendor',
      title: v.business_name || v.account_holder,
      chipsHtml: `${chips.approval(v.approval_status)} ${chips.account(v.is_active)}`,
      bodyHtml: `
        <div class="vendor-hero">
          ${logo(v)}
          <div>
            <div class="cell-main" style="font-size:15px">${esc(v.business_name || 'Unnamed business')}</div>
            <div class="cell-sub">${esc([v.business_city, `Applied ${fmt.date(v.applied_at)}`].filter(Boolean).join(' · '))}</div>
          </div>
        </div>

        ${v.approval_status === 'approved' ? `
        <div class="stat-row" style="margin-top:20px">
          <div><span>Active services</span><strong>${fmt.integer(summary.active_services)}</strong></div>
          <div><span>Suborders</span><strong>${fmt.integer(summary.suborders)}</strong></div>
          <div><span>Completed</span><strong>${fmt.integer(summary.completed_suborders)}</strong></div>
          <div><span>Earnings</span><strong>${fmt.moneyText(summary.earnings_total)}</strong></div>
        </div>` : ''}

        <section class="detail-section" style="margin-top:24px">
          <h3>Business profile</h3>
          <dl class="dl">
            <dt>Business name</dt><dd>${esc(v.business_name || '—')}</dd>
            <dt>City</dt><dd>${esc(v.business_city || '—')}</dd>
            <dt>Address</dt><dd>${esc(v.business_address || '—')}</dd>
          </dl>
          <p class="prose" style="margin-top:14px">${esc(v.business_description || 'No description provided.')}</p>
        </section>

        <section class="detail-section">
          <h3>Account holder</h3>
          <dl class="dl">
            <dt>Name</dt><dd>${esc(v.account_holder)}</dd>
            <dt>Email</dt><dd>${esc(v.email)}</dd>
            <dt>Phone</dt><dd>${esc(v.phone || '—')}</dd>
            <dt>Account</dt><dd>${v.is_active ? 'Active' : 'Disabled'}</dd>
          </dl>
        </section>`,
      footHtml: actionButtons(v, false),
    });

    drawer.foot().querySelectorAll('[data-action]').forEach((btn) => btn.addEventListener('click', () =>
      runAction(btn.dataset.action, v, () => { list.refresh(); load(); })));
  };

  load();
}
