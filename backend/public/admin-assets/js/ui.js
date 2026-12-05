/**
 * Fiesta Admin: shared UI (app shell, formatting, toasts, drawers, dialogs,
 * paginated lists). Every page module imports from here.
 *
 * Security note: every value that comes from the API is passed through esc()
 * before it is inserted as HTML.
 */
import { api, ApiError } from './api.js';

/* -------------------------------------------------------------------------
   Icons (inline SVG, 24px grid, stroke-based)
   ------------------------------------------------------------------------- */
const svg = (paths, extra = '') =>
  `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" ${extra}>${paths}</svg>`;

export const icons = {
  dashboard: svg('<path d="M3 13h8V3H3zM13 21h8v-8h-8zM13 3v6h8V3zM3 21h8v-4H3z"/>'),
  customers: svg('<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7M18.5 20a6.5 6.5 0 0 0-2.5-5.1"/>'),
  vendors: svg('<path d="M4 10v10h16V10"/><path d="M2.5 10 4.5 4h15l2 6z"/><path d="M2.5 10a3 3 0 0 0 6 0 3 3 0 0 0 7 0 3 3 0 0 0 6 0"/><path d="M10 20v-5h4v5"/>'),
  catalog: svg('<path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4z"/><circle cx="16.5" cy="16.5" r="3.5"/>'),
  orders: svg('<path d="M6 2.5h12l1.5 4H4.5z"/><path d="M4.5 6.5V20a1.5 1.5 0 0 0 1.5 1.5h12a1.5 1.5 0 0 0 1.5-1.5V6.5"/><path d="M9 11a3 3 0 0 0 6 0"/>'),
  finance: svg('<rect x="2.5" y="5.5" width="19" height="13" rx="1.5"/><circle cx="12" cy="12" r="2.5"/><path d="M6 9v.01M18 15v.01"/>'),
  reviews: svg('<path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/>'),
  settings: svg('<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>'),
  menu: svg('<path d="M4 6h16M4 12h16M4 18h16"/>'),
  close: svg('<path d="M6 6l12 12M18 6 6 18"/>'),
  search: svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>'),
  plus: svg('<path d="M12 5v14M5 12h14"/>'),
  edit: svg('<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>'),
  logout: svg('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>'),
  user: svg('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'),
  arrowRight: svg('<path d="M5 12h14M13 6l6 6-6 6"/>'),
  check: svg('<path d="M20 6 9 17l-5-5"/>'),
  alert: svg('<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>'),
  info: svg('<circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>'),
  ban: svg('<circle cx="12" cy="12" r="9"/><path d="m5.7 5.7 12.6 12.6"/>'),
  eyeOff: svg('<path d="M9.9 4.2A10 10 0 0 1 12 4c6.5 0 10 8 10 8a17 17 0 0 1-2.2 3.2M6.6 6.6A17 17 0 0 0 2 12s3.5 8 10 8a9.7 9.7 0 0 0 5.4-1.6"/><path d="M14.1 14.1a3 3 0 0 1-4.2-4.2M2 2l20 20"/>'),
  eye: svg('<path d="M2 12s3.5-8 10-8 10 8 10 8-3.5 8-10 8S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'),
  lock: svg('<rect x="4.5" y="10.5" width="15" height="10" rx="1.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/>'),
  refresh: svg('<path d="M20 11a8 8 0 0 0-14.9-3.5M4 4v4h4M4 13a8 8 0 0 0 14.9 3.5M20 20v-4h-4"/>'),
  star: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 2.8 2.8 6 6.5.7-4.9 4.4 1.4 6.4L12 17l-5.8 3.3 1.4-6.4L2.7 9.5l6.5-.7z"/></svg>',
  emptyBox: svg('<path d="M3 8.5 12 4l9 4.5v7L12 20l-9-4.5z" stroke-width="1.3"/><path d="m3 8.5 9 4.5 9-4.5M12 13v7" stroke-width="1.3"/>'),
  emptySearch: svg('<circle cx="10.5" cy="10.5" r="6.5" stroke-width="1.3"/><path d="m20 20-4.8-4.8M8 10.5h5" stroke-width="1.3"/>'),
  plug: svg('<path d="M9 2v5M15 2v5M6 7h12v4a6 6 0 0 1-12 0zM12 17v5" stroke-width="1.3"/>'),
};

export const brandMark = `
<svg class="brand-mark" viewBox="0 0 32 32" aria-hidden="true">
  <rect width="32" height="32" rx="7" fill="#c8402a"/>
  <g stroke="#fff" stroke-width="2.2" stroke-linecap="round">
    <path d="M16 7v4M16 21v4M7 16h4M21 16h4M9.6 9.6l2.8 2.8M19.6 19.6l2.8 2.8M22.4 9.6l-2.8 2.8M12.4 19.6l-2.8 2.8"/>
  </g>
  <circle cx="16" cy="16" r="2.2" fill="#fff"/>
</svg>`;

/* -------------------------------------------------------------------------
   Formatting
   ------------------------------------------------------------------------- */
export const state = { currency: 'JOD', admin: null, meta: {} };

export function esc(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

const numberFmt = new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const compactFmt = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });
const dateFmt = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
const timeFmt = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit' });

export const fmt = {
  number: (n) => numberFmt.format(Number(n || 0)),
  compact: (n) => compactFmt.format(Number(n || 0)),
  integer: (n) => new Intl.NumberFormat('en-US').format(Number(n || 0)),
  money: (n) => `<span class="money"><span class="cur">${esc(state.currency)}</span>${numberFmt.format(Number(n || 0))}</span>`,
  moneyText: (n) => `${state.currency} ${numberFmt.format(Number(n || 0))}`,
  date: (iso) => (iso ? dateFmt.format(new Date(iso.length === 10 ? iso + 'T00:00:00' : iso)) : '—'),
  time: (iso) => (iso ? timeFmt.format(new Date(iso)) : ''),
  dateTime: (iso) => (iso ? `${dateFmt.format(new Date(iso))}, ${timeFmt.format(new Date(iso))}` : '—'),
  initials: (name) => String(name || '?').trim().split(/\s+/).slice(0, 2).map((p) => p[0]).join('').toUpperCase(),
  label: (value) => String(value || '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()),
};

export function isoDate(date) {
  const d = new Date(date);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/* -------------------------------------------------------------------------
   Status chips
   ------------------------------------------------------------------------- */
const chip = (tone, text) => `<span class="chip chip-${tone}">${esc(text)}</span>`;

export const chips = {
  payment: (s) => chip({ paid: 'success', pending: 'warning', failed: 'danger', refunded: 'info' }[s] || 'neutral', fmt.label(s)),
  account: (active) => (active ? chip('success', 'Active') : chip('neutral', 'Disabled')),
  activeFlag: (active) => (active ? chip('success', 'Active') : chip('neutral', 'Inactive')),
  approval: (s) => chip({ pending: 'warning', approved: 'success', rejected: 'danger' }[s] || 'neutral', fmt.label(s)),
  transaction: (s) => chip({ paid: 'success', available: 'info', pending: 'warning', failed: 'danger' }[s] || 'neutral', fmt.label(s)),
  visibility: (hidden) => (hidden ? chip('neutral', 'Hidden') : chip('success', 'Visible')),
};

export const STAGES = ['confirmed', 'preparing', 'ready', 'in_progress', 'completed'];
// "confirmed" is the first fulfillment stage: paid by the customer, the provider has not started yet.
export const STAGE_LABELS = { confirmed: 'Not started', preparing: 'Preparing', ready: 'Ready', in_progress: 'In progress', completed: 'Completed' };

/** Fulfillment stage with a five-step meter, e.g. "Ready ■■■□□". */
export function stage(status) {
  const index = STAGES.indexOf(status);
  if (index === -1) return '<span class="stage-none">Not started</span>';
  const bars = STAGES.map((_, i) => `<i class="${i <= index ? 'on' : ''}"></i>`).join('');
  return `<span class="stage" title="Step ${index + 1} of 5"><span class="stage-meter" aria-hidden="true">${bars}</span>${esc(STAGE_LABELS[status])}</span>`;
}

export const TX_TYPES = {
  customer_payment: 'Customer payment',
  platform_commission: 'Platform commission',
  vendor_earning: 'Vendor earning',
  vendor_payout: 'Vendor payout',
};

export function stars(rating) {
  const r = Number(rating) || 0;
  const items = [1, 2, 3, 4, 5].map((i) => `<span class="${i <= r ? '' : 'off'}">${icons.star}</span>`).join('');
  return `<span class="stars" role="img" aria-label="${r} out of 5 stars">${items}</span>`;
}

/* -------------------------------------------------------------------------
   App shell
   ------------------------------------------------------------------------- */
const NAV = [
  { label: 'Overview', items: [{ key: 'dashboard', text: 'Dashboard', href: '/admin/dashboard' }] },
  {
    label: 'People',
    items: [
      { key: 'customers', text: 'Customers', href: '/admin/customers' },
      { key: 'vendors', text: 'Vendors', href: '/admin/vendors', badge: 'pending_vendor_applications' },
    ],
  },
  {
    label: 'Marketplace',
    items: [
      { key: 'catalog', text: 'Categories & Events', href: '/admin/catalog' },
      { key: 'orders', text: 'Orders', href: '/admin/orders' },
    ],
  },
  { label: 'Money', items: [{ key: 'finance', text: 'Finance', href: '/admin/finance' }] },
  { label: 'Community', items: [{ key: 'reviews', text: 'Reviews', href: '/admin/reviews' }] },
];

/**
 * Builds the sidebar + top bar, loads the signed-in admin and returns it.
 * Call once at the top of every page module.
 */
export async function mountShell() {
  const page = document.body.dataset.page;
  const title = document.body.dataset.title || '';
  const subtitle = document.body.dataset.subtitle || '';

  const navHtml = NAV.map((group) => `
    <div>
      <div class="nav-group-label">${group.label}</div>
      <ul>${group.items.map((item) => navLink(item, page)).join('')}</ul>
    </div>`).join('');

  document.getElementById('sidebar').innerHTML = `
    <a class="brand" href="/admin/dashboard" aria-label="Fiesta admin home">
      ${brandMark}<span class="brand-word">fiesta</span>
    </a>
    <nav class="nav" aria-label="Main navigation">${navHtml}</nav>
    <div class="nav-foot"><ul style="list-style:none;margin:0;padding:0">${navLink({ key: 'settings', text: 'Profile', href: '/admin/settings' }, page)}</ul></div>`;

  document.getElementById('topbar').innerHTML = `
    <button class="menu-toggle" type="button" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">${icons.menu}</button>
    <div class="topbar-title"><h1>${esc(title)}</h1>${subtitle ? `<p>${esc(subtitle)}</p>` : ''}</div>
    <div class="topbar-spacer"></div>
    <span class="topbar-date">${new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date())}</span>
    <div class="account">
      <button class="account-button" type="button" aria-haspopup="menu" aria-expanded="false">
        <span class="avatar" data-admin-initials>··</span><span class="account-name" data-admin-name>Loading…</span>
      </button>
      <div class="account-menu" role="menu" hidden>
        <div class="account-menu-head"><strong data-admin-name>—</strong><span data-admin-email></span></div>
        <a role="menuitem" href="/admin/settings">${icons.user} Profile & password</a>
        <button role="menuitem" type="button" data-logout>${icons.logout} Sign out</button>
      </div>
    </div>`;

  wireShell();

  const me = await api('/me');
  state.admin = me.data;
  state.meta = me.meta || {};
  state.currency = me.meta?.currency || state.currency;
  renderAdmin(me.data);
  updateBadges(me.meta);

  const boot = document.querySelector('.boot');
  boot?.classList.add('is-done');
  setTimeout(() => boot?.remove(), 250);
  return me.data;
}

function navLink(item, page) {
  const current = item.key === page ? ' aria-current="page"' : '';
  const badge = item.badge ? `<span class="nav-badge" data-badge="${item.badge}" hidden></span>` : '';
  return `<li><a class="nav-link" href="${item.href}"${current}>${icons[item.key]}<span>${item.text}</span>${badge}</a></li>`;
}

export function renderAdmin(admin) {
  document.querySelectorAll('[data-admin-name]').forEach((el) => (el.textContent = admin.name));
  document.querySelectorAll('[data-admin-email]').forEach((el) => (el.textContent = admin.email));
  document.querySelectorAll('[data-admin-initials]').forEach((el) => (el.textContent = fmt.initials(admin.name)));
}

export function updateBadges(meta = {}) {
  document.querySelectorAll('[data-badge]').forEach((el) => {
    const value = Number(meta[el.dataset.badge] || 0);
    el.textContent = value > 99 ? '99+' : value;
    el.hidden = value === 0;
    el.setAttribute('aria-label', `${value} pending`);
  });
}

function wireShell() {
  const sidebar = document.getElementById('sidebar');
  const toggle = document.querySelector('.menu-toggle');
  let scrim = null;

  const closeNav = () => {
    sidebar.classList.remove('is-open');
    toggle.setAttribute('aria-expanded', 'false');
    scrim?.remove();
    scrim = null;
  };
  toggle.addEventListener('click', () => {
    if (sidebar.classList.contains('is-open')) return closeNav();
    sidebar.classList.add('is-open');
    toggle.setAttribute('aria-expanded', 'true');
    scrim = document.createElement('div');
    scrim.className = 'scrim';
    scrim.addEventListener('click', closeNav);
    document.body.appendChild(scrim);
    requestAnimationFrame(() => scrim?.classList.add('is-visible'));
    sidebar.querySelector('a')?.focus();
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && sidebar.classList.contains('is-open')) closeNav(); });

  const accountButton = document.querySelector('.account-button');
  const menu = document.querySelector('.account-menu');
  const setMenu = (open) => {
    menu.hidden = !open;
    accountButton.setAttribute('aria-expanded', String(open));
    if (open) menu.querySelector('a, button')?.focus();
  };
  accountButton.addEventListener('click', (e) => { e.stopPropagation(); setMenu(menu.hidden); });
  document.addEventListener('click', (e) => { if (!menu.hidden && !menu.contains(e.target)) setMenu(false); });
  menu.addEventListener('keydown', (e) => { if (e.key === 'Escape') { setMenu(false); accountButton.focus(); } });

  document.querySelector('[data-logout]').addEventListener('click', async () => {
    try {
      await api('/logout', { method: 'POST' });
    } finally {
      window.location.href = '/admin/login?signed_out=1';
    }
  });
}

/* -------------------------------------------------------------------------
   Toasts
   ------------------------------------------------------------------------- */
export function toast(message, type = 'success') {
  let host = document.querySelector('.toasts');
  if (!host) {
    host = document.createElement('div');
    host.className = 'toasts';
    host.setAttribute('role', 'status');
    host.setAttribute('aria-live', 'polite');
    document.body.appendChild(host);
  }
  const el = document.createElement('div');
  el.className = `toast ${type}`;
  const icon = type === 'error' ? icons.alert : type === 'info' ? icons.info : icons.check;
  el.innerHTML = `${icon}<span>${esc(message)}</span><button type="button" aria-label="Dismiss">×</button>`;
  host.appendChild(el);
  const remove = () => { el.classList.add('is-leaving'); setTimeout(() => el.remove(), 200); };
  el.querySelector('button').addEventListener('click', remove);
  setTimeout(remove, type === 'error' ? 7000 : 4200);
}

/** Shows an API error as a toast (validation errors are handled by forms). */
export function toastError(error) {
  toast(error instanceof ApiError || error?.message ? error.message : 'Something went wrong.', 'error');
}

/* -------------------------------------------------------------------------
   Overlays: drawer + modal with focus management
   ------------------------------------------------------------------------- */
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

function openOverlay(innerHtml, { labelledBy } = {}) {
  const previousFocus = document.activeElement;
  const overlay = document.createElement('div');
  overlay.className = 'overlay';
  overlay.innerHTML = innerHtml;
  const dialog = overlay.firstElementChild;
  dialog.setAttribute('role', 'dialog');
  dialog.setAttribute('aria-modal', 'true');
  if (labelledBy) dialog.setAttribute('aria-labelledby', labelledBy);
  document.body.appendChild(overlay);
  document.body.style.overflow = 'hidden';
  requestAnimationFrame(() => overlay.classList.add('is-open'));

  let onClose = null;
  const close = () => {
    overlay.classList.remove('is-open');
    document.removeEventListener('keydown', onKey);
    setTimeout(() => {
      overlay.remove();
      if (!document.querySelector('.overlay')) document.body.style.overflow = '';
      previousFocus?.focus?.();
      onClose?.();
    }, 180);
  };
  const onKey = (e) => {
    if (overlay !== [...document.querySelectorAll('.overlay')].pop()) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); }
    if (e.key === 'Tab') {
      const items = [...dialog.querySelectorAll(FOCUSABLE)].filter((el) => el.offsetParent !== null);
      if (!items.length) return;
      const first = items[0];
      const last = items[items.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  };
  document.addEventListener('keydown', onKey);
  overlay.addEventListener('mousedown', (e) => { if (e.target === overlay) close(); });
  overlay.querySelectorAll('[data-close]').forEach((btn) => btn.addEventListener('click', close));
  setTimeout(() => (dialog.querySelector('[autofocus]') || dialog.querySelector('.drawer-close') || dialog.querySelector(FOCUSABLE))?.focus(), 30);

  return { overlay, dialog, close, onClose: (fn) => (onClose = fn) };
}

let uid = 0;

/** Right-hand detail panel. */
export function openDrawer({ eyebrow = '', title = '', chipsHtml = '', bodyHtml = '', footHtml = '' } = {}) {
  const id = `drawer-title-${++uid}`;
  const ref = openOverlay(`
    <aside class="drawer">
      <header class="drawer-head">
        <div style="min-width:0">
          <div class="eyebrow" data-slot="eyebrow">${esc(eyebrow)}</div>
          <h2 id="${id}" data-slot="title">${esc(title)}</h2>
          <div class="chips" data-slot="chips">${chipsHtml}</div>
        </div>
        <button class="btn btn-ghost btn-icon drawer-close" type="button" data-close aria-label="Close panel">${icons.close}</button>
      </header>
      <div class="drawer-body" data-slot="body">${bodyHtml || drawerSkeleton()}</div>
      <footer class="drawer-foot" data-slot="foot" ${footHtml ? '' : 'hidden'}>${footHtml}</footer>
    </aside>`, { labelledBy: id });

  const slot = (name) => ref.dialog.querySelector(`[data-slot="${name}"]`);
  return {
    ...ref,
    set({ eyebrow: e, title: t, chipsHtml: c, bodyHtml: b, footHtml: f }) {
      if (e !== undefined) slot('eyebrow').textContent = e;
      if (t !== undefined) slot('title').textContent = t;
      if (c !== undefined) slot('chips').innerHTML = c;
      if (b !== undefined) slot('body').innerHTML = b;
      if (f !== undefined) { slot('foot').innerHTML = f; slot('foot').hidden = !f; }
    },
    body: () => slot('body'),
    foot: () => slot('foot'),
  };
}

function drawerSkeleton() {
  return `<div style="display:flex;flex-direction:column;gap:14px">
    <span class="skeleton w-40"></span><span class="skeleton w-80"></span><span class="skeleton w-60"></span>
    <span class="skeleton" style="height:80px;margin-top:10px"></span><span class="skeleton w-60"></span><span class="skeleton w-80"></span></div>`;
}

/** Centered dialog. Returns refs; the caller wires its own buttons. */
export function openModal({ title, text = '', bodyHtml = '', footHtml = '', tone = '' }) {
  const id = `modal-title-${++uid}`;
  const toneIcon = { danger: icons.alert, success: icons.check, neutral: icons.info }[tone];
  return openOverlay(`
    <div class="modal">
      <div class="modal-head">
        ${toneIcon ? `<div class="modal-tone ${tone}">${toneIcon}</div>` : ''}
        <h2 id="${id}">${esc(title)}</h2>
        ${text ? `<p>${esc(text)}</p>` : ''}
      </div>
      ${bodyHtml ? `<div class="modal-body">${bodyHtml}</div>` : ''}
      <div class="modal-foot">${footHtml}</div>
    </div>`, { labelledBy: id });
}

/**
 * Confirmation dialog. `action` runs when confirmed; the dialog stays open
 * with a loading button until it finishes, and shows errors without closing.
 */
export function confirmAction({ title, text, confirmLabel = 'Confirm', tone = 'neutral', buttonClass = 'btn-dark', action }) {
  return new Promise((resolve) => {
    const ref = openModal({
      title, text, tone,
      footHtml: `<button class="btn btn-secondary" type="button" data-close>Cancel</button>
                 <button class="btn ${buttonClass}" type="button" data-confirm autofocus>${esc(confirmLabel)}</button>`,
    });
    let done = false;
    ref.onClose(() => resolve(done));
    const button = ref.dialog.querySelector('[data-confirm]');
    button.addEventListener('click', async () => {
      setBusy(button, true);
      try {
        const result = await action();
        done = result ?? true;
        ref.close();
      } catch (error) {
        setBusy(button, false);
        toastError(error);
      }
    });
  });
}

export function setBusy(button, busy) {
  if (!button) return;
  button.classList.toggle('is-loading', busy);
  button.disabled = busy;
  button.setAttribute('aria-busy', String(busy));
}

/* -------------------------------------------------------------------------
   Forms
   ------------------------------------------------------------------------- */
export function clearErrors(form) {
  form.querySelectorAll('.field-error[data-generated]').forEach((el) => el.remove());
  form.querySelectorAll('[aria-invalid="true"]').forEach((el) => {
    el.removeAttribute('aria-invalid');
    el.removeAttribute('aria-describedby');
  });
}

/** Puts Laravel validation messages under their inputs. Returns true if any were shown. */
export function showErrors(form, errors = {}) {
  clearErrors(form);
  let firstInvalid = null;
  Object.entries(errors).forEach(([field, messages]) => {
    const input = form.querySelector(`[name="${CSS.escape(field)}"]`);
    if (!input) return;
    const id = `err-${field}-${++uid}`;
    const message = document.createElement('div');
    message.className = 'field-error';
    message.id = id;
    message.dataset.generated = '';
    message.textContent = Array.isArray(messages) ? messages[0] : messages;
    const anchor = input.closest('.password-wrap') || (input.type === 'checkbox' ? input.closest('label') : input);
    anchor.insertAdjacentElement('afterend', message);
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('aria-describedby', id);
    firstInvalid ||= input;
  });
  firstInvalid?.focus();
  return Boolean(firstInvalid);
}

export function formValues(form) {
  const values = {};
  new FormData(form).forEach((value, key) => { values[key] = typeof value === 'string' ? value.trim() : value; });
  return values;
}

/** Submit helper: busy state, validation errors under fields, toast on other errors. */
export async function submitForm(form, request) {
  const button = form.querySelector('[type="submit"]') || form.ownerDocument.querySelector(`[form="${form.id}"]`);
  clearErrors(form);
  setBusy(button, true);
  try {
    return await request(formValues(form));
  } catch (error) {
    if (error instanceof ApiError && error.status === 422 && showErrors(form, error.errors)) {
      return null;
    }
    toastError(error);
    return null;
  } finally {
    setBusy(button, false);
  }
}

/* -------------------------------------------------------------------------
   States
   ------------------------------------------------------------------------- */
export function emptyState({ title, text = '', icon = 'emptyBox', actionHtml = '' }) {
  return `<div class="state">${icons[icon]}<h3>${esc(title)}</h3>${text ? `<p>${esc(text)}</p>` : ''}${actionHtml}</div>`;
}

export function errorState(message, retryLabel = 'Try again') {
  return `<div class="state is-error">${icons.plug}<h3>Could not load this data</h3><p>${esc(message)}</p>
    <button class="btn btn-secondary btn-sm" type="button" data-retry>${icons.refresh}${esc(retryLabel)}</button></div>`;
}

export function debounce(fn, wait = 300) {
  let timer;
  return (...args) => { clearTimeout(timer); timer = setTimeout(() => fn(...args), wait); };
}

/* -------------------------------------------------------------------------
   Paginated list controller
   -------------------------------------------------------------------------
   Handles fetch, loading skeleton, empty / no-results / error states,
   pagination and keeping filters in the URL (so refresh keeps them).
   ------------------------------------------------------------------------- */
export function createList({
  endpoint, table, columns, renderRow, onRowClick, filters = () => ({}),
  empty, noResults, perPage = 15, onLoaded, syncUrl = true, urlPrefix = '', ignoreKeys = ['visibility'],
}) {
  const tbody = table.querySelector('tbody');
  const wrap = table.closest('.panel') || table.parentElement;
  let foot = wrap.querySelector('.table-foot');
  if (!foot) {
    foot = document.createElement('div');
    foot.className = 'table-foot';
    wrap.appendChild(foot);
  }
  let stateHost = wrap.querySelector('.list-state');
  if (!stateHost) {
    stateHost = document.createElement('div');
    stateHost.className = 'list-state';
    table.closest('.table-wrap').insertAdjacentElement('afterend', stateHost);
  }

  const params = new URLSearchParams(window.location.search);
  let page = Number(params.get(urlPrefix + 'page')) || 1;
  let rows = [];
  let requestId = 0;

  function skeleton() {
    tbody.innerHTML = Array.from({ length: 6 }, () =>
      `<tr>${Array.from({ length: columns }, (_, i) => `<td><span class="skeleton ${['w-80', 'w-60', 'w-40', 'w-60', 'w-25'][i % 5]}"></span></td>`).join('')}</tr>`).join('');
  }

  async function load(resetPage = false) {
    if (resetPage) page = 1;
    const id = ++requestId;
    const query = { ...filters(), page, per_page: perPage };
    if (syncUrl) writeUrl(query);
    stateHost.innerHTML = '';
    table.closest('.table-wrap').hidden = false;
    skeleton();
    foot.hidden = true;

    try {
      const response = await api(endpoint, { query });
      if (id !== requestId) return; // a newer request replaced this one
      rows = response.data || [];
      const meta = response.meta || {};

      if (!rows.length) {
        table.closest('.table-wrap').hidden = true;
        const filtered = Object.entries(filters()).some(([key, v]) => v && !ignoreKeys.includes(key));
        const cfg = filtered ? noResults : empty;
        stateHost.innerHTML = emptyState({ icon: filtered ? 'emptySearch' : 'emptyBox', ...cfg });
        if (filtered) {
          stateHost.querySelector('.state').insertAdjacentHTML('beforeend', '<button class="btn btn-secondary btn-sm" type="button" data-clear-filters>Clear filters</button>');
        }
      } else {
        tbody.innerHTML = rows.map((row, index) => renderRow(row, index)).join('');
        if (onRowClick) {
          tbody.querySelectorAll('tr').forEach((tr, index) => {
            tr.classList.add('is-clickable');
            tr.tabIndex = 0;
            const open = (e) => { if (!e.target.closest('button, a')) onRowClick(rows[index], tr); };
            tr.addEventListener('click', open);
            tr.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target === tr) open(e); });
          });
        }
        renderFoot(meta);
      }
      onLoaded?.(response, rows);
    } catch (error) {
      if (id !== requestId) return;
      table.closest('.table-wrap').hidden = true;
      stateHost.innerHTML = errorState(error.message);
      stateHost.querySelector('[data-retry]').addEventListener('click', () => load());
    }
  }

  function renderFoot(meta) {
    foot.hidden = false;
    const { current_page: current = 1, last_page: last = 1, from = 0, to = 0, total = 0 } = meta;
    const pages = pageList(current, last);
    foot.innerHTML = `
      <span>Showing <strong class="tabular">${from}–${to}</strong> of <strong class="tabular">${fmt.integer(total)}</strong></span>
      <nav class="pager" aria-label="Pagination">
        <button type="button" data-page="${current - 1}" ${current <= 1 ? 'disabled' : ''} aria-label="Previous page">‹</button>
        ${pages.map((p) => (p === '…' ? '<span class="gap">…</span>'
          : `<button type="button" data-page="${p}" ${p === current ? 'aria-current="page"' : ''} aria-label="Page ${p}">${p}</button>`)).join('')}
        <button type="button" data-page="${current + 1}" ${current >= last ? 'disabled' : ''} aria-label="Next page">›</button>
      </nav>`;
    foot.querySelectorAll('[data-page]').forEach((btn) => btn.addEventListener('click', () => {
      page = Number(btn.dataset.page);
      load();
      table.closest('.panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }));
  }

  function writeUrl(query) {
    const url = new URL(window.location.href);
    Object.entries(query).forEach(([key, value]) => {
      if (key === 'per_page') return;
      const k = urlPrefix + key;
      if (value && !(key === 'page' && Number(value) === 1)) url.searchParams.set(k, value);
      else url.searchParams.delete(k);
    });
    history.replaceState(null, '', url);
  }

  return { load, rows: () => rows, refresh: () => load() };
}

function pageList(current, last) {
  if (last <= 7) return Array.from({ length: last }, (_, i) => i + 1);
  const pages = new Set([1, last, current, current - 1, current + 1]);
  const sorted = [...pages].filter((p) => p >= 1 && p <= last).sort((a, b) => a - b);
  const out = [];
  sorted.forEach((p, i) => { if (i && p - sorted[i - 1] > 1) out.push('…'); out.push(p); });
  return out;
}

/**
 * Wires a filter form to a list. Text inputs are debounced; selects/dates fire
 * immediately. Initial values are read from the URL.
 */
export function bindFilters(form, onChange, urlPrefix = '') {
  const params = new URLSearchParams(window.location.search);
  [...form.elements].forEach((el) => {
    if (el.name && params.has(urlPrefix + el.name)) el.value = params.get(urlPrefix + el.name);
  });
  const fire = () => onChange();
  const debounced = debounce(fire, 320);
  form.addEventListener('input', (e) => { if (e.target.matches('input[type="search"], input[type="text"]')) debounced(); });
  form.addEventListener('change', (e) => { if (!e.target.matches('input[type="search"], input[type="text"]')) fire(); });
  form.addEventListener('submit', (e) => { e.preventDefault(); fire(); });

  // "Clear filters" buttons rendered inside empty states
  document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-clear-filters]')) return;
    const panel = form.closest('.panel');
    if (panel && !panel.contains(e.target)) return; // belongs to another list on the page
    [...form.elements].forEach((el) => { if (el.name && !el.dataset.keep) el.value = ''; });
    fire();
  });

  return () => Object.fromEntries([...form.elements].filter((el) => el.name).map((el) => [el.name, el.value.trim()]));
}
