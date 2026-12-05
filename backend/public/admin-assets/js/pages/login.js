import { api, ApiError, ensureCsrfCookie } from '../api.js';
import { showErrors, clearErrors, setBusy, icons, esc } from '../ui.js';

const form = document.getElementById('login-form');
const alertBox = document.getElementById('login-alert');

function showAlert(message, type = 'error') {
  alertBox.className = `auth-alert ${type}`;
  alertBox.innerHTML = `${type === 'error' ? icons.alert : icons.info}<span>${esc(message)}</span>`;
  alertBox.hidden = false;
}

// Messages passed back from redirects.
const params = new URLSearchParams(window.location.search);
if (params.has('expired')) showAlert('Your session has ended. Please sign in again.', 'info');
if (params.has('denied')) showAlert('That account does not have access to the admin area.');
if (params.has('signed_out')) showAlert('You have been signed out.', 'info');

// Show / hide password
const toggle = form.querySelector('.password-toggle');
toggle.addEventListener('click', () => {
  const input = document.getElementById('password');
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  toggle.textContent = show ? 'Hide' : 'Show';
  toggle.setAttribute('aria-pressed', String(show));
});

form.addEventListener('submit', async (event) => {
  event.preventDefault();
  clearErrors(form);
  alertBox.hidden = true;

  const email = form.email.value.trim();
  const password = form.password.value;
  const local = {};
  if (!email) local.email = ['Enter your email address.'];
  else if (!/^\S+@\S+\.\S+$/.test(email)) local.email = ['Enter a valid email address.'];
  if (!password) local.password = ['Enter your password.'];
  if (Object.keys(local).length) return showErrors(form, local);

  const button = form.querySelector('[type="submit"]');
  setBusy(button, true);
  try {
    // Sanctum: get the CSRF cookie first, then sign in with the session.
    await ensureCsrfCookie(true);
    await api('/login', { method: 'POST', body: { email, password, remember: form.remember.checked } });
    window.location.href = '/admin/dashboard';
  } catch (error) {
    setBusy(button, false);
    if (error instanceof ApiError && error.status === 422) {
      showAlert(error.errors.email?.[0] || error.errors.password?.[0] || error.message);
      form.password.value = '';
      form.password.focus();
    } else {
      showAlert(error.message);
    }
  }
});
