import { api } from '../api.js';
import { mountShell, createList, bindFilters, openDrawer, confirmAction, toast, esc, fmt, chips, stars, icons } from '../ui.js';

await mountShell();

const form = document.getElementById('filters');
if (!form.visibility.value) form.visibility.value = 'visible';
const getFilters = bindFilters(form, () => list.load(true));

const list = createList({
  endpoint: '/reviews',
  table: document.getElementById('reviews-table'),
  columns: 6,
  filters: getFilters,
  empty: { title: 'No reviews here', text: 'Reviews appear after customers rate services they have received.' },
  noResults: { title: 'No reviews match', text: 'Try another customer, service, rating or date range.' },
  renderRow: (r) => `
    <tr class="${r.is_hidden ? 'is-muted' : ''}">
      <td><div class="cell-main">${esc(r.customer.name || '—')}</div>${r.is_hidden ? `<div style="margin-top:4px">${chips.visibility(true)}</div>` : ''}</td>
      <td><div>${esc(r.service.name || '—')}</div><div class="cell-sub">${esc(r.service.vendor || '')}</div></td>
      <td>${stars(r.rating)}</td>
      <td class="hide-sm"><div class="clamp-2">${r.comment ? esc(r.comment) : '<span class="muted">No written review</span>'}</div></td>
      <td class="hide-sm nowrap">${fmt.date(r.created_at)}</td>
      <td class="actions">${actionButton(r)}</td>
    </tr>`,
  onRowClick: (r) => openReview(r),
  onLoaded: (_, rows) => {
    document.querySelectorAll('#reviews-table [data-act]').forEach((btn) =>
      btn.addEventListener('click', () => act(rows.find((x) => x.id === Number(btn.dataset.id)))));
  },
});
list.load();

function actionButton(r, small = true) {
  const size = small ? 'btn-sm' : '';
  return r.is_hidden
    ? `<button class="btn ${size} btn-secondary" type="button" data-act data-id="${r.id}">${icons.eye}Restore</button>`
    : `<button class="btn ${size} btn-ghost" type="button" data-act data-id="${r.id}">${icons.eyeOff}Hide</button>`;
}

function act(review, after) {
  const hiding = !review.is_hidden;
  return confirmAction({
    title: hiding ? 'Hide this review?' : 'Restore this review?',
    text: hiding
      ? `The review by ${review.customer.name} will no longer be shown on Fiesta. The record is kept and can be restored.`
      : 'The review will be visible on Fiesta again.',
    confirmLabel: hiding ? 'Hide review' : 'Restore review',
    tone: hiding ? 'danger' : 'success',
    buttonClass: hiding ? 'btn-danger' : 'btn-success',
    action: async () => {
      const res = hiding
        ? await api(`/reviews/${review.id}`, { method: 'DELETE' })
        : await api(`/reviews/${review.id}/restore`, { method: 'PATCH' });
      toast(res.message);
      list.refresh();
      after?.();
    },
  });
}

function openReview(r) {
  const drawer = openDrawer({
    eyebrow: 'Review',
    title: r.service.name || 'Review',
    chipsHtml: `${stars(r.rating)} ${chips.visibility(r.is_hidden)}`,
    bodyHtml: `
      <blockquote style="margin:0;padding:16px 18px;background:var(--surface-2);border:1px solid var(--line);border-radius:var(--radius);font-size:15px;line-height:1.6">
        ${r.comment ? esc(r.comment) : '<span class="muted">The customer left a rating without a written review.</span>'}
      </blockquote>
      <section class="detail-section" style="margin-top:24px">
        <h3>Details</h3>
        <dl class="dl">
          <dt>Customer</dt><dd>${esc(r.customer.name || '—')}</dd>
          <dt>Service</dt><dd>${esc(r.service.name || '—')}</dd>
          <dt>Vendor</dt><dd>${esc(r.service.vendor || '—')}</dd>
          <dt>Order</dt><dd><span class="ref">${esc(r.order_reference || '—')}</span></dd>
          <dt>Rating</dt><dd>${r.rating} out of 5</dd>
          <dt>Written</dt><dd>${fmt.dateTime(r.created_at)}</dd>
          ${r.is_hidden ? `<dt>Hidden</dt><dd>${fmt.dateTime(r.hidden_at)}</dd>` : ''}
        </dl>
      </section>`,
    footHtml: actionButton(r, false),
  });
  drawer.foot().querySelector('[data-act]').addEventListener('click', () => act(r, () => drawer.close()));
}
