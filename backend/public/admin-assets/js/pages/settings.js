import { api } from '../api.js';
import { mountShell, submitForm, toast, renderAdmin, state } from '../ui.js';

const admin = await mountShell();

/* ---------- Section tabs ---------- */
const tabs = [...document.querySelectorAll('[data-section]')];

function show(section) {
  tabs.forEach((tab) => {
    const on = tab.dataset.section === section;
    tab.setAttribute('aria-selected', String(on));
    tab.tabIndex = on ? 0 : -1;
    document.getElementById(`section-${tab.dataset.section}`).hidden = !on;
  });
  history.replaceState(null, '', section === 'profile' ? location.pathname : `${location.pathname}#${section}`);
}
tabs.forEach((tab) => tab.addEventListener('click', () => show(tab.dataset.section)));
document.querySelector('[role="tablist"]').addEventListener('keydown', (e) => {
  if (!['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight'].includes(e.key)) return;
  e.preventDefault();
  const i = tabs.findIndex((t) => t.getAttribute('aria-selected') === 'true');
  const next = tabs[(i + (['ArrowDown', 'ArrowRight'].includes(e.key) ? 1 : tabs.length - 1)) % tabs.length];
  show(next.dataset.section);
  next.focus();
});
show(['security'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'profile');

/* ---------- Profile ---------- */
const profileForm = document.getElementById('profile-form');
const field = (form, name) => form.elements.namedItem(name);

function fillProfile(data) {
  field(profileForm, 'name').value = data.name || '';
  field(profileForm, 'email').value = data.email || '';
  field(profileForm, 'phone').value = data.phone || '';
}
fillProfile(admin);

profileForm.addEventListener('reset', (e) => { e.preventDefault(); fillProfile(state.admin); });
profileForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await submitForm(profileForm, (values) =>
    api('/profile', { method: 'PUT', body: { name: values.name, email: values.email, phone: values.phone || null } }));
  if (res) {
    state.admin = res.data;
    renderAdmin(res.data);
    toast(res.message);
  }
});

/* ---------- Password ---------- */
const passwordForm = document.getElementById('password-form');
const meter = passwordForm.querySelectorAll('.password-meter i');
field(passwordForm, 'password').addEventListener('input', (e) => {
  const v = e.target.value;
  const score = [v.length >= 8, /[a-z]/.test(v) && /[A-Z]/.test(v), /\d/.test(v), v.length >= 12 || /[^A-Za-z0-9]/.test(v)].filter(Boolean).length;
  const colors = ['#e1d9cf', 'var(--danger)', 'var(--warning)', '#5c9a6e', 'var(--success)'];
  meter.forEach((bar, i) => { bar.style.background = i < score ? colors[score] : ''; });
});

passwordForm.addEventListener('submit', async (e) => {
  e.preventDefault();
  const res = await submitForm(passwordForm, (values) => api('/profile/password', { method: 'PUT', body: values }));
  if (res) {
    passwordForm.reset();
    meter.forEach((bar) => { bar.style.background = ''; });
    toast(res.message);
  }
});
