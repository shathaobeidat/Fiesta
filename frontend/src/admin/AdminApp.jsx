import { useState } from 'react'
import { Navigate, Route, Routes, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { api, readError } from '../lib/api.js'
import { Logo } from '../components/ds/Logo.jsx'
import { AdminSessionProvider, Icon, RequireAdmin, Shell, ToastHost, useAdmin } from './ui.jsx'
import Dashboard from './pages/Dashboard.jsx'
import { Finance, OrderPage, Orders, PayoutPage, Payments } from './pages/Money.jsx'
import { CustomerPage, Customers, VendorPage, Vendors } from './pages/People.jsx'
import { Catalog, ServicePage, Services, TaxonomyPage } from './pages/Catalog.jsx'
import { ReviewPage, Reviews, Settings } from './pages/More.jsx'
import './legacy.css'
import './admin.css'

/*
 * Fiesta Admin in React (2026-12-05): the previous admin's pages, layout and behaviour,
 * rebuilt as React components and restyled with the Fiesta identity, plus Payments and Services.
 * - /admin/login stays a separate page with the same flow: POST /api/admin/login (active admins only).
 * - Every other page requires an admin session; /api/admin checks it again on every request.
 */

function AdminLogin() {
  const { admin, refresh } = useAdmin()
  const navigate = useNavigate()
  const location = useLocation()
  const [params] = useSearchParams()
  const [form, setForm] = useState({ email: '', password: '', remember: false })
  const [show, setShow] = useState(false)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const [alert, setAlert] = useState(() => (
    params.has('expired') ? { type: 'info', text: 'Your session has ended. Please sign in again.' }
      : params.has('denied') ? { type: 'error', text: 'That account does not have access to the admin area.' }
        : params.has('signed_out') ? { type: 'info', text: 'You have been signed out.' } : null
  ))

  if (admin) return <Navigate to={location.state?.from ?? '/admin/dashboard'} replace />

  const submit = async (e) => {
    e.preventDefault()
    setAlert(null)
    const email = form.email.trim()
    const local = {}
    if (!email) local.email = 'Enter your email address.'
    else if (!/^\S+@\S+\.\S+$/.test(email)) local.email = 'Enter a valid email address.'
    if (!form.password) local.password = 'Enter your password.'
    setErrors(local)
    if (Object.keys(local).length) return
    setBusy(true)
    try {
      await api.post('/admin/login', { email, password: form.password, remember: form.remember })
      await refresh()
      navigate(location.state?.from ?? '/admin/dashboard', { replace: true })
    } catch (err) {
      setBusy(false)
      setForm((f) => ({ ...f, password: '' }))
      const data = err.response?.data
      setAlert({ type: 'error', text: err.response?.status === 422 ? (data?.errors?.email?.[0] || data?.errors?.password?.[0] || data?.message) : readError(err).message })
    }
  }

  return (
    <div className="auth">
      <section className="auth-art" aria-hidden="true">
        <span className="brand"><Logo variant="header" to={null} /></span>
        <svg className="confetti" viewBox="0 0 520 520" fill="none">
          <g strokeLinecap="round">
            <circle cx="260" cy="260" r="200" stroke="rgba(255,255,255,0.12)" strokeWidth="1" />
            <circle cx="260" cy="260" r="140" stroke="rgba(255,255,255,0.12)" strokeWidth="1" />
            <circle cx="260" cy="260" r="80" stroke="rgba(255,255,255,0.12)" strokeWidth="1" />
            <path d="M260 40v40M260 440v40M40 260h40M440 260h40M104 104l28 28M388 388l28 28M416 104l-28 28M132 388l-28 28" stroke="#EFC6CE" strokeWidth="6" />
            <path d="M180 120l10 18M340 400l10 18M120 330l18-8M400 190l18-8" stroke="#F6DFA6" strokeWidth="5" />
            <path d="M330 110l-8 18M190 410l-8 18M110 190l18 8M410 330l18 8" stroke="#D9C5E8" strokeWidth="5" />
            <circle cx="260" cy="260" r="16" fill="#EFC6CE" />
            <rect x="300" y="210" width="10" height="10" rx="2" fill="#C9D9C5" transform="rotate(20 305 215)" />
            <rect x="200" y="300" width="10" height="10" rx="2" fill="#DFA1AF" transform="rotate(-15 205 305)" />
            <rect x="220" y="190" width="8" height="8" rx="2" fill="#F6DFA6" />
          </g>
        </svg>
        <div style={{ position: 'relative' }}>
          <h2>Every celebration runs on <em>trusted vendors</em> and smooth orders.</h2>
          <p>Review vendor applications, follow orders from checkout to completion, and keep marketplace finances in order, all in one place.</p>
        </div>
        <footer>Fiesta marketplace · Administration</footer>
      </section>
      <main className="auth-form-wrap">
        <form className="auth-form" noValidate onSubmit={submit}>
          <h1>Sign in to Fiesta Admin</h1>
          <p>Use your administrator account.</p>
          {alert && <div className={`auth-alert ${alert.type}`} role="alert"><Icon name={alert.type === 'error' ? 'alert' : 'info'} /><span>{alert.text}</span></div>}
          <div className="field">
            <label className="label" htmlFor="email">Email address</label>
            <input className="input" id="email" type="email" autoComplete="username" required autoFocus value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} aria-invalid={errors.email ? 'true' : undefined} />
            {errors.email && <div className="field-error">{errors.email}</div>}
          </div>
          <div className="field">
            <label className="label" htmlFor="password">Password</label>
            <div className="password-wrap">
              <input className="input" id="password" type={show ? 'text' : 'password'} autoComplete="current-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} aria-invalid={errors.password ? 'true' : undefined} />
              <button className="password-toggle" type="button" aria-controls="password" aria-pressed={show} onClick={() => setShow((s) => !s)}>{show ? 'Hide' : 'Show'}</button>
            </div>
            {errors.password && <div className="field-error">{errors.password}</div>}
          </div>
          <div className="field">
            <label className="checkbox"><input type="checkbox" checked={form.remember} onChange={(e) => setForm({ ...form, remember: e.target.checked })} /> Keep me signed in on this device</label>
          </div>
          <button className={`btn btn-dark${busy ? ' is-loading' : ''}`} type="submit" disabled={busy}>Sign in</button>
        </form>
      </main>
    </div>
  )
}

export default function AdminApp() {
  return (
    <div className="fa">
      <a className="skip-link" href="#content">Skip to content</a>
      <AdminSessionProvider>
        <ToastHost>
          <Routes>
            <Route path="login" element={<AdminLogin />} />
            <Route
              path="*"
              element={(
                <RequireAdmin>
                  <Shell>
                    <Routes>
                      <Route index element={<Navigate to="dashboard" replace />} />
                      <Route path="dashboard" element={<Dashboard />} />
                      <Route path="customers" element={<Customers />} />
                      <Route path="customers/:id" element={<CustomerPage />} />
                      <Route path="vendors" element={<Vendors />} />
                      <Route path="vendors/:id" element={<VendorPage />} />
                      <Route path="catalog" element={<Catalog />} />
                      <Route path="catalog/:type/new" element={<TaxonomyPage />} />
                      <Route path="catalog/:type/:id" element={<TaxonomyPage />} />
                      <Route path="services" element={<Services />} />
                      <Route path="services/:id" element={<ServicePage />} />
                      <Route path="orders" element={<Orders />} />
                      <Route path="orders/:id" element={<OrderPage />} />
                      <Route path="payments" element={<Payments />} />
                      <Route path="finance" element={<Finance />} />
                      <Route path="finance/payouts/:id" element={<PayoutPage />} />
                      <Route path="reviews" element={<Reviews />} />
                      <Route path="reviews/:id" element={<ReviewPage />} />
                      <Route path="settings" element={<Settings />} />
                      <Route path="*" element={<Navigate to="dashboard" replace />} />
                    </Routes>
                  </Shell>
                </RequireAdmin>
              )}
            />
          </Routes>
        </ToastHost>
      </AdminSessionProvider>
    </div>
  )
}
