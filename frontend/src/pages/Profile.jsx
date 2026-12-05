import { useState } from 'react'
import { useI18n } from '../i18n/I18nContext.jsx'
import { useSession } from '../context/SessionContext.jsx'
import { api, readError } from '../lib/api.js'
import { formatDate } from '../lib/format.js'
import { PageHero } from '../components/ui.jsx'
import './Profile.css'

function useForm(initial, submitFn) {
  const [form, setForm] = useState(initial)
  const [state, setState] = useState({ busy: false, error: null, fields: {}, saved: false })
  const submit = async (e) => {
    e.preventDefault()
    setState({ busy: true, error: null, fields: {}, saved: false })
    try {
      await submitFn(form, setForm)
      setState({ busy: false, error: null, fields: {}, saved: true })
    } catch (err) {
      const { message, fields } = readError(err)
      setState({ busy: false, error: Object.keys(fields).length ? null : message, fields, saved: false })
    }
  }
  return { form, setForm, state, submit, err: (k) => state.fields[k]?.[0] }
}

export default function Profile() {
  const { t, lang } = useI18n()
  const { user, refresh } = useSession()

  const details = useForm({ name: user.name, phone: user.phone ?? '' }, async (form) => {
    await api.put('/me/profile', { ...form, phone: form.phone || null })
    await refresh()
  })

  const password = useForm({ current_password: '', password: '', password_confirmation: '' }, async (form, setForm) => {
    await api.put('/me/password', form)
    setForm({ current_password: '', password: '', password_confirmation: '' })
  })

  return (
    <>
      <PageHero title={t('profile.title')} lead={`${user.email} · ${t('profile.memberSince', { date: formatDate(user.created_at, lang, { month: 'long', year: 'numeric' }) })}`} />
      <section className="container profile">
        <form className="profile-card" onSubmit={details.submit}>
          <h2>{t('profile.details')}</h2>
          <div className="field">
            <label htmlFor="pname">{t('auth.name')}</label>
            <input id="pname" className="input" value={details.form.name} onChange={(e) => details.setForm({ ...details.form, name: e.target.value })} required />
            {details.err('name') && <p className="field-error">{details.err('name')}</p>}
          </div>
          <div className="field">
            <label htmlFor="pphone">{t('auth.phone')}</label>
            <input id="pphone" className="input" dir="ltr" type="tel" value={details.form.phone} onChange={(e) => details.setForm({ ...details.form, phone: e.target.value })} />
            {details.err('phone') && <p className="field-error">{details.err('phone')}</p>}
          </div>
          <div className="field">
            <label htmlFor="pemail">{t('auth.email')}</label>
            <input id="pemail" className="input" value={user.email} disabled />
          </div>
          {details.state.error && <p className="form-error">{details.state.error}</p>}
          {details.state.saved && <p className="form-success">{t('profile.saved')}</p>}
          <button className="btn btn--primary" disabled={details.state.busy}>{t('common.save')}</button>
        </form>

        <form className="profile-card" onSubmit={password.submit}>
          <h2>{t('profile.password')}</h2>
          {[['current_password', t('profile.current'), 'current-password'], ['password', t('profile.newPassword'), 'new-password'], ['password_confirmation', t('auth.confirm'), 'new-password']].map(([k, label, ac]) => (
            <div className="field" key={k}>
              <label htmlFor={k}>{label}</label>
              <input id={k} className="input" type="password" autoComplete={ac} value={password.form[k]} onChange={(e) => password.setForm({ ...password.form, [k]: e.target.value })} required />
              {password.err(k) && <p className="field-error">{password.err(k)}</p>}
            </div>
          ))}
          <p className="faint small">{t('auth.passwordHint')}</p>
          {password.state.error && <p className="form-error">{password.state.error}</p>}
          {password.state.saved && <p className="form-success">{t('profile.saved')}</p>}
          <button className="btn btn--ghost" disabled={password.state.busy}>{t('common.save')}</button>
        </form>
      </section>
    </>
  )
}
