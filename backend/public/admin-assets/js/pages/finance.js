import { api } from '../api.js';
import {
  mountShell, createList, bindFilters, openModal, submitForm, toast, esc, fmt, chips, icons, TX_TYPES, isoDate,
} from '../ui.js';
import { openOrderDrawer } from '../order-drawer.js';

await mountShell();

const form = document.getElementById('filters');

// Vendor options must exist before filters are read from the URL.
try {
  const { data } = await api('/vendors/options');
  form.vendor_id.insertAdjacentHTML('beforeend', data.map((v) => `<option value="${v.id}">${esc(v.label)}</option>`).join(''));
} catch { /* the filter simply stays at "All vendors" */ }

const getFilters = bindFilters(form, () => { syncTotals(); list.load(true); });

const list = createList({
  endpoint: '/transactions',
  table: document.getElementById('tx-table'),
  columns: 8,
  filters: getFilters,
  empty: { title: 'No transactions recorded', text: 'Payments, commission, earnings and payouts will appear here once orders are paid.' },
  noResults: { title: 'No transactions match', text: 'Try another type, status, vendor or date range.' },
  renderRow: (t) => `
    <tr>
      <td class="nowrap"><div class="cell-main">${esc(TX_TYPES[t.type] || t.type)}</div></td>
      <td>${t.order
        ? `<button class="btn btn-sm btn-ghost ref" type="button" data-order="${t.order.checkout_id}" style="padding:0 6px;margin-left:-6px">${esc(t.order.reference)}</button>`
        : '<span class="muted">—</span>'}</td>
      <td class="hide-sm">${t.vendor ? esc(t.vendor.business_name || t.vendor.name) : '<span class="muted">—</span>'}</td>
      <td class="num">${fmt.money(t.amount)}</td>
      <td>${chips.transaction(t.status)}</td>
      <td class="hide-sm">
        <div>${esc(t.payment_method || '—')}</div>
        ${t.reference ? `<div class="cell-sub ref" style="font-weight:500">${esc(t.reference)}</div>` : ''}
      </td>
      <td class="hide-sm nowrap"><div>${fmt.date(t.paid_at || t.created_at)}</div><div class="cell-sub">${t.paid_at ? 'Paid' : 'Created'}</div></td>
      <td class="actions">${t.type === 'vendor_payout' && ['pending', 'available'].includes(t.status)
        ? `<button class="btn btn-sm btn-secondary" type="button" data-record="${t.id}">Record transfer</button>` : ''}</td>
    </tr>`,
  onLoaded: (response, rows) => {
    renderTotals(response.totals || {});
    document.querySelectorAll('#tx-table [data-order]').forEach((btn) =>
      btn.addEventListener('click', () => openOrderDrawer(btn.dataset.order)));
    document.querySelectorAll('#tx-table [data-record]').forEach((btn) =>
      btn.addEventListener('click', () => recordPayout(rows.find((r) => r.id === Number(btn.dataset.record)))));
  },
});
syncTotals();
list.load();

/* ---------- Totals strip (also acts as a type filter) ---------- */
document.querySelectorAll('#totals [data-type]').forEach((cell) => cell.addEventListener('click', () => {
  form.type.value = form.type.value === cell.dataset.type ? '' : cell.dataset.type;
  syncTotals();
  list.load(true);
}));

function syncTotals() {
  document.querySelectorAll('#totals [data-type]').forEach((cell) =>
    cell.setAttribute('aria-pressed', String(cell.dataset.type === form.type.value)));
}

function renderTotals(totals) {
  document.querySelectorAll('#totals [data-type]').forEach((cell) => {
    cell.querySelector('[data-total]').textContent = fmt.moneyText(totals[cell.dataset.type] || 0);
  });
}

/* ---------- Record a completed payout ---------- */
function recordPayout(tx) {
  const vendor = tx.vendor?.business_name || tx.vendor?.name || 'vendor';
  const ref = openModal({
    title: 'Record vendor payout',
    text: `${fmt.moneyText(tx.amount)} to ${vendor}. Record this only after the money has actually been transferred.`,
    bodyHtml: `
      <form id="payout-form" novalidate>
        <fieldset class="field" style="border:0;padding:0;margin:0">
          <legend class="label" style="margin-bottom:6px">Outcome</legend>
          <div class="choice">
            <label><input class="sr-only" type="radio" name="status" value="paid" checked><span>Transfer completed</span></label>
            <label><input class="sr-only" type="radio" name="status" value="failed"><span>Transfer failed</span></label>
          </div>
        </fieldset>
        <div data-paid-fields>
          <div class="field-row" style="margin-top:16px">
            <div class="field">
              <label class="label" for="p-method">Payout method</label>
              <input class="input" id="p-method" name="payment_method" maxlength="100" placeholder="e.g. Bank transfer" value="Bank transfer">
            </div>
            <div class="field">
              <label class="label" for="p-date">Date completed</label>
              <input class="input" id="p-date" name="paid_at" type="date" max="${isoDate(new Date())}" value="${isoDate(new Date())}">
            </div>
          </div>
          <div class="field">
            <label class="label" for="p-ref">Transfer reference</label>
            <input class="input" id="p-ref" name="transaction_reference" maxlength="255" placeholder="Reference from the bank statement" autocomplete="off">
          </div>
          <div class="field">
            <label class="checkbox"><input type="checkbox" name="confirm_transfer_completed" value="1"> I confirm this transfer has been completed and the reference is correct.</label>
          </div>
        </div>
      </form>`,
    footHtml: `<button class="btn btn-secondary" type="button" data-close>Cancel</button>
               <button class="btn btn-dark" type="submit" form="payout-form">Save record</button>`,
  });

  const payoutForm = ref.dialog.querySelector('form');
  const paidFields = payoutForm.querySelector('[data-paid-fields]');
  payoutForm.addEventListener('change', (e) => {
    if (e.target.name !== 'status') return;
    paidFields.hidden = e.target.value !== 'paid';
  });

  payoutForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await submitForm(payoutForm, (values) => {
      const body = { status: values.status };
      if (values.status === 'paid') {
        Object.assign(body, {
          payment_method: values.payment_method,
          transaction_reference: values.transaction_reference,
          paid_at: values.paid_at,
          confirm_transfer_completed: payoutForm.confirm_transfer_completed.checked,
        });
      }
      return api(`/transactions/${tx.id}/payout`, { method: 'PATCH', body });
    });
    if (res) {
      toast(res.message);
      ref.close();
      list.refresh();
    }
  });
}
