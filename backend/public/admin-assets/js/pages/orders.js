import { mountShell, createList, bindFilters, esc, fmt, chips, stage } from '../ui.js';
import { openOrderDrawer } from '../order-drawer.js';

await mountShell();

const form = document.getElementById('filters');
const getFilters = bindFilters(form, () => list.load(true));

const list = createList({
  endpoint: '/orders',
  table: document.getElementById('orders-table'),
  columns: 6,
  filters: getFilters,
  empty: { title: 'No orders yet', text: 'Checkouts will appear here as soon as customers place orders.' },
  noResults: { title: 'No orders match', text: 'Try another reference or customer name, or widen the date range.' },
  renderRow: (o) => `
    <tr>
      <td>
        <span class="ref">${esc(o.reference)}</span>
        <div class="cell-sub">${o.vendor_count} vendor suborder${o.vendor_count === 1 ? '' : 's'}</div>
      </td>
      <td><div class="cell-main">${esc(o.customer?.name || '—')}</div><div class="cell-sub hide-sm">${esc(o.customer?.email || '')}</div></td>
      <td class="hide-sm nowrap"><div>${fmt.date(o.created_at)}</div><div class="cell-sub">${fmt.time(o.created_at)}</div></td>
      <td class="num">${fmt.money(o.total_amount)}</td>
      <td>${chips.payment(o.payment_status)}</td>
      <td class="hide-sm">${o.fulfillment_status ? stage(o.fulfillment_status) : '<span class="stage-none">—</span>'}</td>
    </tr>`,
  onRowClick: (o) => openOrderDrawer(o.id, { reference: o.reference }),
});
list.load();

// Deep link: /admin/orders?order=123 opens that order directly.
const deepLink = new URLSearchParams(location.search).get('order');
if (deepLink && /^\d+$/.test(deepLink)) openOrderDrawer(deepLink);
