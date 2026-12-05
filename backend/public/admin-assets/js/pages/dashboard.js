import { api } from '../api.js';
import { mountShell, esc, fmt, chips, stage, icons, emptyState, errorState, state, isoDate, STAGES, STAGE_LABELS } from '../ui.js';
import { openOrderDrawer } from '../order-drawer.js';

const css = getComputedStyle(document.documentElement);
const color = (name) => css.getPropertyValue(name).trim();

let salesChart = null;
let fulfillmentChart = null;
let range = new URLSearchParams(location.search).get('range') || '30d';
let custom = { date_from: '', date_to: '' };

await mountShell();
document.querySelectorAll('[data-currency]').forEach((el) => (el.textContent = state.currency));
setupRangePicker();
load();

/* ---------------- Range picker ---------------- */
function setupRangePicker() {
  const picker = document.getElementById('range-picker');
  const customForm = document.getElementById('custom-range');
  const today = isoDate(new Date());
  customForm.date_from.max = today;
  customForm.date_to.max = today;

  const params = new URLSearchParams(location.search);
  if (range === 'custom') {
    custom = { date_from: params.get('date_from') || '', date_to: params.get('date_to') || '' };
    customForm.date_from.value = custom.date_from;
    customForm.date_to.value = custom.date_to;
  }
  syncPicker();

  picker.addEventListener('click', (e) => {
    const button = e.target.closest('[data-range]');
    if (!button) return;
    range = button.dataset.range;
    syncPicker();
    if (range === 'custom') {
      if (!customForm.date_from.value) {
        customForm.date_from.value = isoDate(Date.now() - 13 * 864e5);
        customForm.date_to.value = today;
      }
      customForm.date_from.focus();
      return;
    }
    load();
  });

  customForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const { date_from: from, date_to: to } = customForm;
    if (!from.value || !to.value || from.value > to.value) {
      to.setCustomValidity('The end date must be on or after the start date.');
      to.reportValidity();
      to.setCustomValidity('');
      return;
    }
    custom = { date_from: from.value, date_to: to.value };
    load();
  });

  function syncPicker() {
    picker.querySelectorAll('[data-range]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.range === range)));
    customForm.hidden = range !== 'custom';
  }
}

/* ---------------- Data ---------------- */
async function load() {
  const query = range === 'custom' ? { range, ...custom } : { range };
  const url = new URL(location.href);
  url.search = new URLSearchParams(query).toString();
  history.replaceState(null, '', url);

  document.getElementById('kpis').setAttribute('aria-busy', 'true');
  try {
    const { data } = await api('/dashboard', { query });
    renderPeriod(data.period);
    renderKpis(data.cards);
    renderSales(data.sales_series, data.period.granularity);
    renderFulfillment(data.fulfillment);
    renderRecent(data.recent_orders);
  } catch (error) {
    document.getElementById('kpis').innerHTML = `<div style="grid-column:1/-1">${errorState(error.message)}</div>`;
    document.querySelector('#kpis [data-retry]').addEventListener('click', () => location.reload());
  } finally {
    document.getElementById('kpis').removeAttribute('aria-busy');
  }
}

function renderPeriod(period) {
  const label = period.from === period.to ? fmt.date(period.from) : `${fmt.date(period.from)} – ${fmt.date(period.to)}`;
  document.getElementById('period-label').innerHTML = `Showing <strong>${esc(label)}</strong>`;
}

function renderKpis(cards) {
  const sales = cards.paid_sales;
  const current = Number(sales.amount);
  const previous = Number(sales.previous_amount);
  let delta = '';
  if (previous > 0) {
    const change = ((current - previous) / previous) * 100;
    const cls = Math.abs(change) < 0.5 ? 'flat' : change > 0 ? 'up' : 'down';
    const arrow = cls === 'up' ? '↑' : cls === 'down' ? '↓' : '→';
    delta = `<span class="delta ${cls}" title="Compared with the previous period of the same length">${arrow} ${Math.abs(change).toFixed(1)}%</span> vs previous period`;
  } else if (current > 0) {
    delta = 'No sales in the previous period';
  }

  const tip = (text) => `<span class="info-tip" title="${esc(text)}">${icons.info}<span class="sr-only">${esc(text)}</span></span>`;
  const followUp = cards.orders_needing_follow_up;
  const applications = cards.pending_vendor_applications;

  document.getElementById('kpis').innerHTML = `
    <div class="kpi">
      <span class="kpi-label">Paid sales ${tip('Sum of paid checkout totals in the selected period. Vendor suborders are not added again.')}</span>
      <span class="kpi-value"><span class="cur">${esc(state.currency)}</span>${fmt.number(current)}</span>
      <span class="kpi-meta">${fmt.integer(sales.checkouts)} paid checkout${sales.checkouts === 1 ? '' : 's'}${delta ? ' · ' + delta : ''}</span>
    </div>
    <div class="kpi">
      <span class="kpi-label">Orders needing follow-up ${tip('Paid vendor suborders that are not completed yet (not started, preparing, ready or delivered). Current total, not limited to the selected period.')}</span>
      <span class="kpi-value">${fmt.integer(followUp)}</span>
      <span class="kpi-meta">Paid vendor suborders in progress</span>
      <a class="kpi-link" href="/admin/orders?payment_status=paid">Monitor orders ${icons.arrowRight}</a>
    </div>
    <div class="kpi">
      <span class="kpi-label">Vendor applications ${tip('Vendor accounts waiting for approval.')}</span>
      <span class="kpi-value">${fmt.integer(applications)}</span>
      <span class="kpi-meta">${applications ? 'Awaiting your review' : 'No applications waiting'}</span>
      <a class="kpi-link" href="/admin/vendors?tab=applications">Review applications ${icons.arrowRight}</a>
    </div>`;
}

/* ---------------- Charts ---------------- */
function baseOptions() {
  return {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 450 },
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: color('--ink'),
        titleColor: '#fff',
        bodyColor: '#e7e2ea',
        padding: 10,
        cornerRadius: 6,
        titleFont: { family: 'Instrument Sans', weight: '600', size: 12.5 },
        bodyFont: { family: 'Instrument Sans', size: 12.5 },
        displayColors: false,
      },
    },
  };
}

function renderSales(series, granularity) {
  const labels = series.map((p) => p.bucket);
  const values = series.map((p) => p.amount);
  const counts = series.map((p) => p.checkouts);
  const isEmpty = values.every((v) => v === 0);
  const empty = document.getElementById('sales-empty');
  empty.hidden = !isEmpty;
  empty.textContent = 'No paid sales in this period yet.';
  document.getElementById('sales-sub').textContent =
    `Checkout payments received ${granularity === 'hour' ? 'per hour' : 'per day'}, counted once per checkout`;

  const formatBucket = (bucket) => {
    if (granularity === 'hour') return bucket.slice(11, 16);
    const d = new Date(bucket + 'T00:00:00');
    return new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short' }).format(d);
  };

  const ctx = document.getElementById('sales-chart').getContext('2d');
  const gradient = ctx.createLinearGradient(0, 0, 0, 280);
  gradient.addColorStop(0, 'rgba(200, 64, 42, 0.18)');
  gradient.addColorStop(1, 'rgba(200, 64, 42, 0)');

  const options = baseOptions();
  options.scales = {
    x: {
      grid: { display: false },
      border: { color: color('--line') },
      ticks: { color: color('--ink-3'), font: { family: 'Instrument Sans', size: 11.5 }, maxRotation: 0, autoSkipPadding: 18, callback: (v, i) => formatBucket(labels[i]) },
    },
    y: {
      beginAtZero: true,
      grid: { color: color('--line') },
      border: { display: false },
      ticks: { color: color('--ink-3'), font: { family: 'Instrument Sans', size: 11.5 }, maxTicksLimit: 5, callback: (v) => fmt.compact(v) },
      title: { display: true, text: state.currency, color: color('--ink-3'), font: { family: 'Instrument Sans', size: 11 } },
    },
  };
  options.plugins.tooltip.callbacks = {
    title: (items) => {
      const bucket = labels[items[0].dataIndex];
      if (granularity === 'hour') return `${fmt.date(bucket.slice(0, 10))}, ${bucket.slice(11, 16)}`;
      return fmt.date(bucket);
    },
    label: (item) => `Paid sales: ${fmt.moneyText(item.raw)}`,
    afterLabel: (item) => `${counts[item.dataIndex]} paid checkout${counts[item.dataIndex] === 1 ? '' : 's'}`,
  };

  const dataset = {
    data: values,
    borderColor: color('--accent'),
    backgroundColor: gradient,
    fill: true,
    cubicInterpolationMode: 'monotone', // smooth, but never dips below real values
    borderWidth: 2,
    pointRadius: values.length > 40 ? 0 : 2.5,
    pointBackgroundColor: color('--accent'),
    pointHoverRadius: 5,
    pointHoverBackgroundColor: '#fff',
    pointHoverBorderWidth: 2,
  };

  if (salesChart) {
    salesChart.data.labels = labels;
    salesChart.data.datasets[0] = dataset;
    salesChart.options = options;
    salesChart.update();
  } else {
    salesChart = new Chart(ctx, { type: 'line', data: { labels, datasets: [dataset] }, options });
  }
}

function renderFulfillment(rows) {
  const labels = rows.map((r) => STAGE_LABELS[r.status]);
  const values = rows.map((r) => r.count);
  const total = values.reduce((a, b) => a + b, 0);
  document.getElementById('fulfillment-total').textContent = fmt.integer(total);
  const empty = document.getElementById('fulfillment-empty');
  empty.hidden = total > 0;
  empty.textContent = 'No paid vendor suborders in this period.';

  const options = baseOptions();
  options.indexAxis = 'y';
  options.interaction = { mode: 'nearest', intersect: true, axis: 'y' };
  options.scales = {
    x: {
      beginAtZero: true,
      grid: { color: color('--line') },
      border: { display: false },
      ticks: { precision: 0, color: color('--ink-3'), font: { family: 'Instrument Sans', size: 11.5 } },
      title: { display: true, text: 'Vendor suborders', color: color('--ink-3'), font: { family: 'Instrument Sans', size: 11 } },
    },
    y: {
      grid: { display: false },
      border: { color: color('--line') },
      ticks: { color: color('--ink-2'), font: { family: 'Instrument Sans', size: 12.5, weight: '500' } },
    },
  };
  options.plugins.tooltip.callbacks = {
    label: (item) => {
      const share = total ? Math.round((item.raw / total) * 100) : 0;
      return `${item.raw} vendor suborder${item.raw === 1 ? '' : 's'} (${share}%)`;
    },
  };

  const dataset = {
    data: values,
    backgroundColor: STAGES.map((_, i) => color(`--stage-${i + 1}`)),
    borderRadius: 3,
    barThickness: 22,
  };

  if (fulfillmentChart) {
    fulfillmentChart.data.labels = labels;
    fulfillmentChart.data.datasets[0] = dataset;
    fulfillmentChart.options = options;
    fulfillmentChart.update();
  } else {
    fulfillmentChart = new Chart(document.getElementById('fulfillment-chart'), { type: 'bar', data: { labels, datasets: [dataset] }, options });
  }
}

/* ---------------- Recent orders ---------------- */
function renderRecent(orders) {
  const table = document.getElementById('recent-table');
  const tbody = table.querySelector('tbody');
  const stateHost = document.getElementById('recent-state');

  if (!orders.length) {
    table.closest('.table-wrap').hidden = true;
    stateHost.innerHTML = emptyState({ title: 'No orders yet', text: 'Orders will appear here as soon as customers check out.' });
    return;
  }

  tbody.innerHTML = orders.map((o) => `
    <tr>
      <td><span class="ref">${esc(o.reference)}</span></td>
      <td><div class="cell-main">${esc(o.customer?.name || '—')}</div><div class="cell-sub">${o.vendor_count} vendor${o.vendor_count === 1 ? '' : 's'}</div></td>
      <td class="hide-sm nowrap"><div>${fmt.date(o.created_at)}</div><div class="cell-sub">${fmt.time(o.created_at)}</div></td>
      <td class="num">${fmt.money(o.total_amount)}</td>
      <td>${chips.payment(o.payment_status)}</td>
      <td class="hide-sm">${o.fulfillment_status ? stage(o.fulfillment_status) : '<span class="stage-none">—</span>'}</td>
    </tr>`).join('');

  tbody.querySelectorAll('tr').forEach((tr, i) => {
    tr.classList.add('is-clickable');
    tr.tabIndex = 0;
    tr.setAttribute('aria-label', `Open order ${orders[i].reference}`);
    const open = () => openOrderDrawer(orders[i].id, { reference: orders[i].reference });
    tr.addEventListener('click', open);
    tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') open(); });
  });
}
