/**
 * Order detail panel, shared by the Dashboard and Orders pages.
 * Shows the main checkout (paid once) and its vendor suborders. Read-only.
 */
import { api } from './api.js';
import { openDrawer, esc, fmt, chips, stage, icons, errorState } from './ui.js';

export function openOrderDrawer(orderId, { reference = '' } = {}) {
  const drawer = openDrawer({ eyebrow: 'Checkout', title: reference || 'Loading order…' });

  const load = async () => {
    drawer.set({ bodyHtml: undefined });
    try {
      const { data } = await api(`/orders/${orderId}`);
      render(drawer, data);
    } catch (error) {
      drawer.set({ bodyHtml: errorState(error.message) });
      drawer.body().querySelector('[data-retry]')?.addEventListener('click', load);
    }
  };
  load();
  return drawer;
}

function render(drawer, { order, customer, payments, suborders }) {
  const subTotal = suborders.reduce((sum, s) => sum + Number(s.total_amount), 0);
  const consistent = Math.abs(subTotal - Number(order.total_amount)) < 0.01;

  const paymentsHtml = payments.length
    ? payments.map((p) => `
        <div class="line-item">
          <div>
            <div class="title">${esc(p.method || 'Payment')}</div>
            <div class="meta"><span class="ref">${esc(p.reference || 'No reference')}</span><span>${fmt.dateTime(p.paid_at)}</span></div>
          </div>
          <div class="right">${fmt.money(p.amount)}<div style="margin-top:4px">${chips.transaction(p.status)}</div></div>
        </div>`).join('')
    : `<div class="line-item"><div class="meta">No customer payment has been recorded for this checkout.</div></div>`;

  const subordersHtml = suborders.length
    ? suborders.map((sub, i) => `
        <article class="suborder">
          <header class="suborder-head">
            <div class="who">
              <strong>${esc(sub.vendor.business_name || sub.vendor.name || 'Vendor')}</strong>
              <span>Suborder ${i + 1} of ${suborders.length} · <span class="ref">${esc(sub.reference)}</span></span>
            </div>
            ${stage(sub.status)}
            <span>${fmt.money(sub.total_amount)}</span>
          </header>
          ${sub.items.map((item) => `
            <div class="line-item">
              <div>
                <div class="title">${esc(item.service_name)}</div>
                <div class="meta">
                  ${item.category ? `<span>${esc(item.category)}</span>` : ''}
                  <span>Qty <strong class="tabular">${fmt.integer(item.quantity)}</strong> × ${fmt.moneyText(item.unit_price)}</span>
                  <span>Event ${fmt.date(item.event_date)}</span>
                </div>
              </div>
              <div class="right">${fmt.money(item.total_price)}<div style="margin-top:4px">${stage(item.status)}</div></div>
            </div>`).join('')}
        </article>`).join('')
    : `<div class="note">${icons.info}<span>This checkout has no vendor suborders.</span></div>`;

  drawer.set({
    eyebrow: `Checkout · ${suborders.length} vendor${suborders.length === 1 ? '' : 's'}`,
    title: order.reference,
    chipsHtml: `${chips.payment(order.payment_status)} ${order.fulfillment_status ? stage(order.fulfillment_status) : ''}`,
    bodyHtml: `
      <div class="order-summary">
        <div><span>Placed</span><strong>${fmt.dateTime(order.created_at)}</strong></div>
        <div><span>Paid</span><strong>${order.paid_at ? fmt.dateTime(order.paid_at) : 'Not paid'}</strong></div>
        <div><span>Checkout total</span><strong>${fmt.money(order.total_amount)}</strong></div>
      </div>

      <section class="detail-section" style="margin-top:24px">
        <h3>Customer</h3>
        <dl class="dl">
          <dt>Name</dt><dd>${esc(customer.name || '—')}</dd>
          <dt>Email</dt><dd>${esc(customer.email || '—')}</dd>
          <dt>Phone</dt><dd>${esc(customer.phone || '—')}</dd>
        </dl>
      </section>

      <section class="detail-section">
        <h3>Customer payment</h3>
        <div class="suborder">${paymentsHtml}</div>
      </section>

      <section class="detail-section">
        <h3>Vendor breakdown</h3>
        ${subordersHtml}
        <div class="order-total">
          <span class="muted">Customer paid once for this checkout</span>
          <strong>${fmt.money(order.total_amount)}</strong>
        </div>
        ${consistent ? '' : `<div class="note warning" style="margin-top:12px">${icons.alert}<span>Vendor suborders add up to ${fmt.moneyText(subTotal)}, which differs from the checkout total.</span></div>`}
      </section>

      <div class="note" style="margin-top:22px">${icons.lock}<span>Paid orders cannot be edited or cancelled. Each vendor updates the fulfillment status of their own suborder.</span></div>`,
  });
}
