import { api } from '../api.js';
import {
  mountShell, createList, bindFilters, openModal, confirmAction, submitForm, toast, esc, fmt, chips, icons,
} from '../ui.js';

await mountShell();

/** Same UI for both lists; the backend keeps them in separate tables and endpoints. */
const SECTIONS = {
  categories: { endpoint: '/categories', singular: 'category', title: 'Category', prefix: 'c_' },
  'event-types': { endpoint: '/event-types', singular: 'event type', title: 'Event type', prefix: 'e_' },
};

const lists = {};
const loaded = new Set();

Object.entries(SECTIONS).forEach(([key, cfg]) => {
  const panel = document.getElementById(`panel-${key}`);
  const form = panel.querySelector('[data-filters]');
  const getFilters = bindFilters(form, () => lists[key].load(true), cfg.prefix);

  lists[key] = createList({
    endpoint: cfg.endpoint,
    table: panel.querySelector('[data-table]'),
    columns: 5,
    perPage: 20,
    urlPrefix: cfg.prefix,
    filters: getFilters,
    empty: { title: `No ${cfg.singular === 'category' ? 'categories' : 'event types'} yet`, text: `Create the first ${cfg.singular} so vendors can describe their services.` },
    noResults: { title: 'Nothing matches', text: 'Try another search or clear the status filter.' },
    renderRow: (row) => `
      <tr class="${row.is_active ? '' : 'is-muted'}">
        <td>
          <div class="cell-main">${esc(row.name)}</div>
          ${row.description ? `<div class="cell-sub clamp-2">${esc(row.description)}</div>` : ''}
        </td>
        <td class="num">${fmt.integer(row.services_count)}</td>
        <td>${chips.activeFlag(row.is_active)}</td>
        <td class="hide-sm nowrap">${fmt.date(row.updated_at)}</td>
        <td class="actions">
          <div style="display:inline-flex;gap:6px">
            <button class="btn btn-sm btn-ghost" type="button" data-edit="${row.id}">${icons.edit}Edit<span class="sr-only"> ${esc(row.name)}</span></button>
            <button class="btn btn-sm ${row.is_active ? 'btn-ghost' : 'btn-secondary'}" type="button" data-status="${row.id}">
              ${row.is_active ? 'Deactivate' : 'Activate'}<span class="sr-only"> ${esc(row.name)}</span>
            </button>
          </div>
        </td>
      </tr>`,
    onLoaded: (_, rows) => {
      panel.querySelectorAll('[data-edit]').forEach((btn) => btn.addEventListener('click', () =>
        openEditor(key, rows.find((r) => r.id === Number(btn.dataset.edit)))));
      panel.querySelectorAll('[data-status]').forEach((btn) => btn.addEventListener('click', () =>
        toggle(key, rows.find((r) => r.id === Number(btn.dataset.status)))));
    },
  });

  panel.querySelector('[data-create]').addEventListener('click', () => openEditor(key, null));
});

/* ---------- Tabs ---------- */
const initialTab = new URLSearchParams(location.search).get('tab') === 'event-types' ? 'event-types' : 'categories';
selectTab(initialTab);

document.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => selectTab(b.dataset.tab)));
document.querySelector('[role="tablist"]').addEventListener('keydown', (e) => {
  if (!['ArrowLeft', 'ArrowRight'].includes(e.key)) return;
  const current = document.querySelector('[data-tab][aria-selected="true"]').dataset.tab;
  const next = current === 'categories' ? 'event-types' : 'categories';
  selectTab(next);
  document.querySelector(`[data-tab="${next}"]`).focus();
});

function selectTab(key) {
  document.querySelectorAll('[data-tab]').forEach((b) => {
    const on = b.dataset.tab === key;
    b.setAttribute('aria-selected', String(on));
    b.tabIndex = on ? 0 : -1;
    document.getElementById(`panel-${b.dataset.tab}`).hidden = !on;
  });
  const url = new URL(location.href);
  if (key === 'categories') url.searchParams.delete('tab'); else url.searchParams.set('tab', key);
  history.replaceState(null, '', url);
  if (!loaded.has(key)) { loaded.add(key); lists[key].load(); }
}

/* ---------- Create / edit ---------- */
function openEditor(key, record) {
  const cfg = SECTIONS[key];
  const editing = Boolean(record);
  const ref = openModal({
    title: editing ? `Edit ${cfg.singular}` : `New ${cfg.singular}`,
    bodyHtml: `
      <form id="taxonomy-form" novalidate>
        <div class="field">
          <label class="label" for="t-name">Name</label>
          <input class="input" id="t-name" name="name" maxlength="150" required autofocus value="${esc(record?.name || '')}">
        </div>
        <div class="field">
          <label class="label" for="t-description">Description <span class="optional">(optional)</span></label>
          <textarea class="textarea" id="t-description" name="description" maxlength="1000" rows="3">${esc(record?.description || '')}</textarea>
          <span class="hint">Shown to vendors when they choose a ${cfg.singular}.</span>
        </div>
      </form>`,
    footHtml: `<button class="btn btn-secondary" type="button" data-close>Cancel</button>
               <button class="btn btn-primary" type="submit" form="taxonomy-form">${editing ? 'Save changes' : `Create ${cfg.singular}`}</button>`,
  });

  const form = ref.dialog.querySelector('form');
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const nameInput = form.elements.namedItem('name');
    if (!nameInput.value.trim()) {
      nameInput.setAttribute('aria-invalid', 'true');
      nameInput.focus();
      return;
    }
    const res = await submitForm(form, (values) => api(
      editing ? `${cfg.endpoint}/${record.id}` : cfg.endpoint,
      { method: editing ? 'PUT' : 'POST', body: { name: values.name, description: values.description || null } },
    ));
    if (res) {
      toast(res.message);
      ref.close();
      lists[key].refresh();
    }
  });
}

function toggle(key, record) {
  const cfg = SECTIONS[key];
  const deactivating = record.is_active;
  const used = record.services_count;
  confirmAction({
    title: `${deactivating ? 'Deactivate' : 'Activate'} “${record.name}”?`,
    text: deactivating
      ? `It will no longer be offered for new services.${used ? ` ${used} existing service${used === 1 ? '' : 's'} keep their link, and order history is not affected.` : ''}`
      : `It will be available again when vendors set up services.`,
    confirmLabel: deactivating ? 'Deactivate' : 'Activate',
    tone: deactivating ? 'danger' : 'success',
    buttonClass: deactivating ? 'btn-danger' : 'btn-success',
    action: async () => {
      const res = await api(`${cfg.endpoint}/${record.id}/status`, { method: 'PATCH', body: { is_active: !deactivating } });
      toast(res.message);
      lists[key].refresh();
    },
  });
}
