import { useId, useState } from 'react'
import { Link, useLocation, useNavigate, useSearchParams } from 'react-router-dom'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api, readError } from '../lib/api.js'
import { Logo } from '../components/ds/Logo.jsx'
import { Button } from '../components/ds/Button.jsx'
import './Auth.css'

/*
 * Login, Register, Forgot password and Reset password (redesign 2026-12-04).
 * One shared, centred layout: the original Fiesta logo, an elegant heading, one line of text
 * and the form on a single quiet panel. The site header and footer stay as everywhere else.
 * Behaviour is unchanged: the same session calls, validation messages and redirects.
 */

function AuthShell({ title, lead, children, footer }) {
  return (
    <section className="fx-auth">
      <div className="fx-auth__panel">
        <div className="fx-auth__brand"><Logo variant="header" to={null} /></div>
        <header className="fx-auth__head">
          <h1 className="fx-title">{title}</h1>
          {lead && <p>{lead}</p>}
        </header>
        {children}
        {footer && <p className="fx-auth__switch">{footer}</p>}
      </div>
    </section>
  )
}

function EyeIcon({ off }) {
  return (
    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M2.5 12s3.5-6.5 9.5-6.5S21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
      <circle cx="12" cy="12" r="3" />
      {off && <path d="M4 4l16 16" />}
    </svg>
  )
}

/* Text input with label, hint and error, wired for screen readers. */
function AuthField({ label, error, hint, id, ...input }) {
  const auto = useId()
  const fieldId = id ?? auto
  const describedBy = [hint && `${fieldId}-hint`, error && `${fieldId}-error`].filter(Boolean).join(' ') || undefined
  return (
    <div className="fx-field">
      <label className="fx-field__label" htmlFor={fieldId}>{label}</label>
      <input id={fieldId} className="fx-input" aria-invalid={error ? true : undefined} aria-describedby={describedBy} {...input} />
      {hint && !error && <span id={`${fieldId}-hint`} className="fx-field__hint">{hint}</span>}
      {error && <span id={`${fieldId}-error`} className="fx-field__error" role="alert">{error}</span>}
    </div>
  )
}

/* Password input with a show / hide button. */
function PasswordField({ label, error, hint, id, ...input }) {
  const { t } = useI18n()
  const auto = useId()
  const fieldId = id ?? auto
  const [visible, setVisible] = useState(false)
  const describedBy = [hint && `${fieldId}-hint`, error && `${fieldId}-error`].filter(Boolean).join(' ') || undefined
  return (
    <div className="fx-field">
      <label className="fx-field__label" htmlFor={fieldId}>{label}</label>
      <div className="fx-auth__password">
        <input id={fieldId} className="fx-input" type={visible ? 'text' : 'password'} aria-invalid={error ? true : undefined} aria-describedby={describedBy} {...input} />
        <button type="button" className="fx-auth__eye" aria-label={visible ? t('auth.hide') : t('auth.show')} aria-pressed={visible} aria-controls={fieldId} onClick={() => setVisible((v) => !v)}>
          <EyeIcon off={visible} />
        </button>
      </div>
      {hint && !error && <span id={`${fieldId}-hint`} className="fx-field__hint">{hint}</span>}
      {error && <span id={`${fieldId}-error`} className="fx-field__error" role="alert">{error}</span>}
    </div>
  )
}

function FormError({ children }) {
  return children ? <p className="fx-auth__error" role="alert">{children}</p> : null
}

function useAfterAuth() {
  const navigate = useNavigate()
  const location = useLocation()
  return () => navigate(location.state?.from ?? '/', { replace: true })
}

export function Login() {
  const { t } = useI18n()
  const { login } = useSession()
  const location = useLocation()
  const done = useAfterAuth()
  const navigate = useNavigate()
  const [form, setForm] = useState({ email: '', password: '', remember: true })
  const [state, setState] = useState({ busy: false, error: null })

  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, error: null })
    try {
      const account = await login(form)
      if (account?.role === 'vendor') navigate('/vendor', { replace: true }) // providers go to their dashboard
      else done()
    } catch (err) {
      setState({ busy: false, error: readError(err, t('common.error')).message })
    }
  }

  return (
    <AuthShell
      title={t('auth.loginTitle')} lead={t('auth.loginLead')}
      footer={<>{t('auth.noAccount')} <Link to="/register" state={location.state}>{t('auth.createAccount')}</Link></>}
    >
      <form className="fx-auth__form" onSubmit={submit}>
        <FormError>{state.error}</FormError>
        <AuthField label={t('auth.email')} type="email" autoComplete="email" required value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} />
        <PasswordField label={t('auth.password')} autoComplete="current-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
        <div className="fx-auth__row">
          <label className="fx-auth__check">
            <input type="checkbox" checked={form.remember} onChange={(e) => setForm({ ...form, remember: e.target.checked })} />
            <span>{t('auth.remember')}</span>
          </label>
          <Link to="/forgot-password" className="fx-auth__link">{t('auth.forgot')}</Link>
        </div>
        <Button type="submit" size="lg" block loading={state.busy}>{t('auth.submitLogin')}</Button>
      </form>
      <ProviderInvite />
    </AuthShell>
  )
}

export function Register() {
  const { t } = useI18n()
  const { register } = useSession()
  const location = useLocation()
  const done = useAfterAuth()
  const [form, setForm] = useState({ name: '', email: '', phone: '', password: '', password_confirmation: '' })
  const [state, setState] = useState({ busy: false, error: null, fields: {} })
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })
  const err = (k) => state.fields[k]?.[0]

  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, error: null, fields: {} })
    try {
      await register({ ...form, phone: form.phone || null })
      done()
    } catch (error) {
      const { message, fields } = readError(error, t('common.error'))
      setState({ busy: false, error: Object.keys(fields).length ? null : message, fields })
    }
  }

  return (
    <AuthShell
      title={t('auth.registerTitle')} lead={t('auth.registerLead')}
      footer={<>{t('auth.haveAccount')} <Link to="/login" state={location.state}>{t('auth.logIn')}</Link></>}
    >
      <form className="fx-auth__form" onSubmit={submit}>
        <FormError>{state.error}</FormError>
        <AuthField label={t('auth.name')} autoComplete="name" required value={form.name} onChange={set('name')} error={err('name')} />
        <AuthField label={t('auth.email')} type="email" autoComplete="email" required value={form.email} onChange={set('email')} error={err('email')} />
        <AuthField label={t('auth.phone')} type="tel" autoComplete="tel" dir="ltr" value={form.phone} onChange={set('phone')} error={err('phone')} />
        <PasswordField label={t('auth.password')} autoComplete="new-password" required value={form.password} onChange={set('password')} hint={t('auth.passwordHint')} error={err('password')} />
        <PasswordField label={t('auth.confirm')} autoComplete="new-password" required value={form.password_confirmation} onChange={set('password_confirmation')} error={err('password_confirmation')} />
        <Button type="submit" size="lg" block loading={state.busy}>{t('auth.submitRegister')}</Button>
      </form>
      <ProviderInvite />
    </AuthShell>
  )
}

/* A quiet invitation under the customer forms: providers apply on their own page. */
function ProviderInvite() {
  const { t } = useI18n()
  return (
    <aside className="fx-auth__provider" aria-labelledby="fx-auth-provider-title">
      <h2 id="fx-auth-provider-title">{t('auth.provider.inviteTitle')}</h2>
      <p>{t('auth.provider.inviteText')}</p>
      <Link to="/register/provider" className="fx-btn fx-btn--ghost fx-btn--block">{t('auth.provider.inviteCta')}</Link>
    </aside>
  )
}

/*
 * Provider application (2026-12-08): creates a provider account that waits for an admin.
 * It does not sign in. Once Fiesta approves it, the provider logs in and lands on /vendor.
 */
export function ProviderRegister() {
  const { t } = useI18n()
  const [form, setForm] = useState({
    name: '', email: '', phone: '', password: '', password_confirmation: '',
    business_name: '', business_name_ar: '', business_city: 'Amman', business_description: '',
  })
  const [state, setState] = useState({ busy: false, error: null, fields: {}, done: null })
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })
  const err = (k) => state.fields[k]?.[0]

  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, error: null, fields: {}, done: null })
    try {
      const { data } = await api.post('/auth/register-provider', {
        ...form, business_name_ar: form.business_name_ar || null, business_description: form.business_description || null,
      })
      setState({ busy: false, error: null, fields: {}, done: data.message })
      window.scrollTo({ top: 0, behavior: 'smooth' })
    } catch (error) {
      const { message, fields } = readError(error, t('common.error'))
      setState({ busy: false, error: Object.keys(fields).length ? t('auth.provider.fixErrors') : message, fields, done: null })
    }
  }

  if (state.done) {
    return (
      <AuthShell title={t('auth.provider.sentTitle')} lead={state.done}
        footer={<Link to="/" className="fx-auth__link">{t('auth.provider.backHome')}</Link>}>
        <ol className="fx-auth__steps">
          <li>{t('auth.provider.step1')}</li>
          <li>{t('auth.provider.step2')}</li>
          <li>{t('auth.provider.step3')}</li>
        </ol>
      </AuthShell>
    )
  }

  return (
    <AuthShell
      title={t('auth.provider.title')} lead={t('auth.provider.lead')}
      footer={<>{t('auth.provider.already')} <Link to="/login">{t('auth.logIn')}</Link></>}
    >
      <form className="fx-auth__form" onSubmit={submit} noValidate>
        <FormError>{state.error}</FormError>
        <h2 className="fx-auth__section">{t('auth.provider.business')}</h2>
        <AuthField label={t('auth.provider.businessName')} autoComplete="organization" required value={form.business_name} onChange={set('business_name')} error={err('business_name')} />
        <AuthField label={t('auth.provider.businessNameAr')} dir="rtl" value={form.business_name_ar} onChange={set('business_name_ar')} error={err('business_name_ar')} />
        <AuthField label={t('auth.provider.city')} autoComplete="address-level2" required value={form.business_city} onChange={set('business_city')} error={err('business_city')} />
        <div className="fx-field">
          <label className="fx-field__label" htmlFor="fx-provider-about">{t('auth.provider.about')}</label>
          <textarea id="fx-provider-about" className="fx-input" rows={3} maxLength={3000} value={form.business_description} onChange={set('business_description')}
            aria-invalid={err('business_description') ? true : undefined} />
          {err('business_description') ? <span className="fx-field__error" role="alert">{err('business_description')}</span> : <span className="fx-field__hint">{t('auth.provider.aboutHint')}</span>}
        </div>

        <h2 className="fx-auth__section">{t('auth.provider.contact')}</h2>
        <AuthField label={t('auth.name')} autoComplete="name" required value={form.name} onChange={set('name')} error={err('name')} />
        <AuthField label={t('auth.email')} type="email" autoComplete="email" required value={form.email} onChange={set('email')} error={err('email')} />
        <AuthField label={t('auth.provider.phone')} type="tel" autoComplete="tel" dir="ltr" required value={form.phone} onChange={set('phone')} error={err('phone')} />
        <PasswordField label={t('auth.password')} autoComplete="new-password" required value={form.password} onChange={set('password')} hint={t('auth.passwordHint')} error={err('password')} />
        <PasswordField label={t('auth.confirm')} autoComplete="new-password" required value={form.password_confirmation} onChange={set('password_confirmation')} error={err('password_confirmation')} />
        <p className="fx-field__hint">{t('auth.provider.reviewNote')}</p>
        <Button type="submit" size="lg" block loading={state.busy}>{t('auth.provider.submit')}</Button>
      </form>
    </AuthShell>
  )
}

/* Forgot password: asks for the email and sends a reset link (same answer whether or not it exists). */
export function ForgotPassword() {
  const { t } = useI18n()
  const [email, setEmail] = useState('')
  const [state, setState] = useState({ busy: false, error: null, sent: null })

  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, error: null, sent: null })
    try {
      const { data } = await api.post('/auth/forgot-password', { email })
      setState({ busy: false, error: null, sent: data.message })
    } catch (err) {
      setState({ busy: false, error: readError(err, t('common.error')).message, sent: null })
    }
  }

  return (
    <AuthShell
      title={state.sent ? t('auth.sentTitle') : t('auth.forgotTitle')}
      lead={state.sent ? null : t('auth.forgotLead')}
      footer={<Link to="/login" className="fx-auth__link">{t('auth.backToLogin')}</Link>}
    >
      {state.sent ? (
        <p className="fx-auth__notice" role="status">{state.sent}</p>
      ) : (
        <form className="fx-auth__form" onSubmit={submit}>
          <FormError>{state.error}</FormError>
        <AuthField label={t('auth.email')} type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
          <Button type="submit" size="lg" block loading={state.busy}>{t('auth.sendLink')}</Button>
        </form>
      )}
    </AuthShell>
  )
}

/* Reset password: opened from the emailed link (/reset-password?token=…). */
export function ResetPassword() {
  const { t } = useI18n()
  const [params] = useSearchParams()
  const token = params.get('token') ?? ''
  const [form, setForm] = useState({ email: '', password: '', password_confirmation: '' })
  const [state, setState] = useState({ busy: false, error: null, fields: {}, done: null })
  const set = (k) => (e) => setForm({ ...form, [k]: e.target.value })
  const err = (k) => state.fields[k]?.[0]

  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, error: null, fields: {}, done: null })
    try {
      const { data } = await api.post('/auth/reset-password', { ...form, token })
      setState({ busy: false, error: null, fields: {}, done: data.message })
    } catch (error) {
      const { message, fields } = readError(error, t('common.error'))
      // A bad or expired link is reported on the email field; show it as the form message instead.
      const onlyLink = Object.keys(fields).length === 1 && fields.email
      setState({ busy: false, error: onlyLink || !Object.keys(fields).length ? message : null, fields: onlyLink ? {} : fields, done: null })
    }
  }

  if (!token) {
    return (
      <AuthShell title={t('auth.resetTitle')} footer={<Link to="/forgot-password" className="fx-auth__link">{t('auth.requestNew')}</Link>}>
        <p className="fx-auth__error" role="alert">{t('auth.missingToken')}</p>
      </AuthShell>
    )
  }

  return (
    <AuthShell
      title={state.done ? t('auth.doneTitle') : t('auth.resetTitle')}
      lead={state.done ? null : t('auth.resetLead')}
      footer={state.done ? null : <Link to="/forgot-password" className="fx-auth__link">{t('auth.requestNew')}</Link>}
    >
      {state.done ? (
        <div className="fx-auth__form">
          <p className="fx-auth__notice" role="status">{state.done}</p>
          <Link to="/login" className="fx-btn fx-btn--primary fx-btn--lg fx-btn--block">{t('auth.submitLogin')}</Link>
        </div>
      ) : (
        <form className="fx-auth__form" onSubmit={submit}>
          <FormError>{state.error}</FormError>
        <AuthField label={t('auth.email')} type="email" autoComplete="email" required value={form.email} onChange={set('email')} error={err('email')} />
          <PasswordField label={t('auth.newPassword')} autoComplete="new-password" required value={form.password} onChange={set('password')} hint={t('auth.passwordHint')} error={err('password')} />
          <PasswordField label={t('auth.confirm')} autoComplete="new-password" required value={form.password_confirmation} onChange={set('password_confirmation')} />
          <Button type="submit" size="lg" block loading={state.busy}>{t('auth.submitReset')}</Button>
        </form>
      )}
    </AuthShell>
  )
}
