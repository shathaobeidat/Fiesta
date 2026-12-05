import { api } from '../api.js';
import {
  mountShell, createList, bindFilters, openDrawer, confirmAction, toast, esc, fmt, chips, stage, icons, errorState,
} from '../ui.js';
import { openOrderDrawer } from '../order-drawer.js';

await mountShell();

const form = document.getElementById('filters');
const getFilters = bindFilters(form, () => list.load(true));

const list = createList({
  endpoint: '/customers',
  table: document.getElementById('customers-table'),
  columns: 7,
  filters: getFilters,
  empty: { title: 'No customers yet', text: 'Customer accounts appear here once people sign up on Fiesta.' },
  noResults: { title: 'No customers match', text: 'Try a different name, email or phone, or clear the filters.' },
  renderRow: (c) => `
    <tr class="${c.is_active ? '' : 'is-muted'}">
      <td>
        <div class="cell-person">
          <span class="avatar" aria-hidden="true">${esc(fmt.initials(c.name))}</span>
          <div style="min-width:0"><div class="cell-main">${esc(c.name)}</div><div class="cell-sub show-sm">${esc(c.email)}</div></div>
        </div>
      </td>
      <td class="hide-sm">${esc(c.email)}</td>
      <td class="hide-sm tabular">${esc(c.phone || '—')}</td>
      <td class="hide-sm nowrap">${fmt.date(c.registered_at)}</td>
      <td class="num hide-sm">${fmt.integer(c.checkouts_count)}</td>
      <td>${chips.account(c.is_active)}</td>
      <td class="actions">
        <button class="btn btn-sm ${c.is_active ? 'btn-ghost' : 'btn-secondary'}" type="button" data-toggle="${c.id}">
          ${c.is_active ? 'Disable' : 'Activate'}<span class="sr-only"> ${esc(c.name)}</span>
        </button>
      </td>
    </tr>`,
  onRowClick: (c) => openCustomer(c.id),
  onLoaded: (_, rows) => {
    document.querySelectorAll('[data-toggle]').forEach((btn) => btn.addEventListener('click', () => {
      const customer = rows.find((r) => r.id === Number(btn.dataset.toggle));
      toggleStatus(customer, () => list.refresh());
    }));
  },
});
list.load();

function toggleStatus(customer, after) {
  const disabling = customer.is_active;
  return confirmAction({
    title: disabling ? `Disable ${customer.name}?` : `Activate ${customer.name}?`,
    text: disabling
      ? 'They will no longer be able to sign in or place orders. Their order history and reviews are kept.'
      : 'They will be able to sign in and place orders again.',
    confirmLabel: disabling ? 'Disable account' : 'Activate account',
    tone: disabling ? 'danger' : 'success',
    buttonClass: disabling ? 'btn-danger' : 'btn-success',
    action: async () => {
      const res = await api(`/customers/${customer.id}/status`, { method: 'PATCH', body: { is_active: !disabling } });
      toast(res.message);
      after?.(res.data);
    },
  });
}

function openCustomer(id) {
  const drawer = openDrawer({ eyebrow: 'Customer', title: 'Loading…' });

  const load = async () => {
    try {
      const res = await api(`/customers/${id}`);
      render(res);
    } catch (error) {
      drawer.set({ bodyHtml: errorState(error.message) });
      drawer.body().querySelector('[data-retry]')?.addEventListener('click', load);
    }
  };

  const render = ({ data: c, summary, recent_orders: orders }) => {
    drawer.set({
      eyebrow: 'Customer',
      title: c.name,
      chipsHtml: chips.account(c.is_active),
      bodyHtml: `
        <div class="stat-row">
          <div><span>Checkouts</span><strong>${fmt.integer(summary.total_checkouts)}</strong></div>
          <div><span>Paid</span><strong>${fmt.integer(summary.paid_checkouts)}</strong></div>
          <div><span>Total paid</span><strong>${fmt.moneyText(summary.total_paid)}</strong></div>
          <div><span>Reviews</span><strong>${fmt.integer(summary.reviews_count)}</strong></div>
        </div>

        <section class="detail-section" style="margin-top:24px">
          <h3>Profile</h3>
          <dl class="dl">
            <dt>Email</dt><dd>${esc(c.email)}</dd>
            <dt>Phone</dt><dd>${esc(c.phone || '—')}</dd>
            <dt>Registered</dt><dd>${fmt.date(c.registered_at)}</dd>
            <dt>Last order</dt><dd>${summary.last_order_at ? fmt.date(summary.last_order_at) : 'No orders yet'}</dd>
            <dt>Role</dt><dd>Customer <span class="muted">· roles cannot be changed here</span></dd>
          </dl>
        </section>

        <section class="detail-section">
          <h3>Recent orders</h3>
          ${orders.length ? `<div class="suborder">${orders.map((o) => `
            <button type="button" class="line-item" data-order="${o.id}" data-ref="${esc(o.reference)}" style="width:100%;background:none;border:0;border-bottom:1px solid var(--line);text-align:left;cursor:pointer;font:inherit">
              <div><div class="title ref">${esc(o.reference)}</div><div class="meta"><span>${fmt.date(o.created_at)}</span>${chips.payment(o.payment_status)}</div></div>
              <div class="right">${fmt.money(o.total_amount)}<div style="margin-top:4px">${o.fulfillment_status ? stage(o.fulfillment_status) : ''}</div></div>
            </button>`).join('')}</div>` : '<p class="muted">This customer has not placed any orders.</p>'}
        </section>`,
      footHtml: `<button class="btn ${c.is_active ? 'btn-danger' : 'btn-success'}" type="button" data-drawer-toggle>
          ${c.is_active ? `${icons.ban} Disable account` : `${icons.check} Activate account`}</button>`,
    });

    drawer.body().querySelectorAll('[data-order]').forEach((btn) =>
      btn.addEventListener('click', () => openOrderDrawer(btn.dataset.order, { reference: btn.dataset.ref })));
    drawer.foot().querySelector('[data-drawer-toggle]').addEventListener('click', () =>
      toggleStatus(c, () => { list.refresh(); load(); }));
  };

  load();
}
