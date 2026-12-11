import { useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { api, readError } from '../../lib/api.js'
import ImageField from '../media/ImageField.jsx'
import { postImages } from '../media/imageFiles.js'
import '../../pages/Profile.css'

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

/*
 * The signed-in person's own account (2026-12-11), shared by customers (/profile, API base /me)
 * and providers (/vendor/account, API base /vendor/me): profile picture, name and phone, email
 * (read-only) and password. Business details stay on the provider's Business profile.
 */
export default function PersonalProfile({ base }) {
  const { t } = useI18n()
  const { user, refresh } = useSession()
  const initials = user.name?.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase()

  const details = useForm({ name: user.name, phone: user.phone ?? '' }, async (form) => {
    await api.put(`${base}/profile`, { ...form, phone: form.phone || null })
    await refresh()
  })

  const password = useForm({ current_password: '', password: '', password_confirmation: '' }, async (form, setForm) => {
    await api.put(`${base}/password`, form)
    setForm({ current_password: '', password: '', password_confirmation: '' })
  })

  return (
    <section className="container profile">
      <form className="profile-card" onSubmit={details.submit}>
        <h2>{t('profile.details')}</h2>
        <ImageField label={t('profile.photo')} url={user.avatar_url} round
          fallback={<span className="profile-avatar__initials" aria-hidden="true">{initials}</span>}
          onUpload={async (file) => { await postImages(`${base}/avatar`, [file]); await refresh() }}
          onRemove={async () => { await api.delete(`${base}/avatar`); await refresh() }} />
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
          <input id="pemail" className="input" value={user.email} disabled dir="ltr" />
        </div>
        {details.state.error && <p className="form-error" role="alert">{details.state.error}</p>}
        {details.state.saved && <p className="form-success" role="status">{t('profile.saved')}</p>}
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
        {password.state.error && <p className="form-error" role="alert">{password.state.error}</p>}
        {password.state.saved && <p className="form-success" role="status">{t('profile.saved')}</p>}
        <button className="btn btn--ghost" disabled={password.state.busy}>{t('common.save')}</button>
      </form>
    </section>
  )
}
