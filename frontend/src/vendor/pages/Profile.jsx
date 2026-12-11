import { useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { api, readError } from '../../lib/api.js'
import { formatDate } from '../../lib/format.js'
import { Button } from '../../components/ds/Button.jsx'
import { Rating } from '../../components/ds/Display.jsx'
import { useToast } from '../../components/ds/Toast.jsx'
import { ProviderDrawer } from '../../components/planner/PlannerParts.jsx'
import '../../components/planner/planner.css' // the drawer's own styles
import ImageField from '../../components/media/ImageField.jsx'
import ImageGallery from '../../components/media/ImageGallery.jsx'
import { postImages } from '../../components/media/imageFiles.js'
import { LoadGate, PageHead, Panel, fieldErrors, useVendorApi, useVendorData } from '../vendorUi.jsx'

/*
 * The public business profile: names, description, logo, portfolio, location and delivery areas.
 * The preview opens the same provider drawer customers see in the AI Planner (saved data).
 * The logo and portfolio are uploaded files (2026-12-11), saved at once through their own
 * requests; the other fields are saved with the Save button.
 */
export default function Profile() {
  const state = useVendorApi('/vendor/profile')
  return <LoadGate state={state} rows={6}>{({ data }) => <ProfileForm initial={data} />}</LoadGate>
}

const FIELDS = ['business_name', 'business_name_ar', 'business_description', 'business_description_ar', 'business_city', 'business_address']

function ProfileForm({ initial }) {
  const { t, lang, pick } = useI18n()
  const toast = useToast()
  const { refresh } = useVendorData()
  const [values, setValues] = useState(() => ({
    ...Object.fromEntries(FIELDS.map((f) => [f, initial[f] ?? ''])),
    delivery_zones: initial.delivery_zones,
  }))
  // Saved images (each change is saved right away and returns the new list).
  const [images, setImages] = useState({ logo: initial.business_logo_url, portfolio: initial.portfolio })
  const saveImages = (res, message = 'media.uploaded') => {
    setImages({ logo: res.data.data.business_logo_url, portfolio: res.data.data.portfolio })
    toast?.show(t(message))
    refresh()
  }
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState(null)
  const [busy, setBusy] = useState(false)
  const [preview, setPreview] = useState(false)
  const set = (k, v) => setValues((s) => ({ ...s, [k]: v }))

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage(null)
    try {
      const payload = {
        ...Object.fromEntries(FIELDS.map((f) => [f, values[f].trim() === '' && f !== 'business_name' ? null : values[f].trim()])),
        delivery_zones: values.delivery_zones.map((z) => ({ area: z.area, area_ar: z.area_ar || null, fee: z.fee === '' ? null : Number(z.fee) })),
      }
      await api.patch('/vendor/profile', payload)
      toast?.show(t('vendor.profile.saved'))
      refresh()
    } catch (err) {
      setErrors(fieldErrors(err))
      setMessage(err.response?.status === 422 ? t('vendor.editor.fixErrors') : readError(err, t('vendor.state.saveFailed')).message)
    } finally {
      setBusy(false)
    }
  }

  const input = (name, label, extra = {}) => {
    const id = `vx-p-${name}`
    const Tag = extra.as ?? 'input'
    return (
      <div className="fx-field">
        <label className="fx-field__label" htmlFor={id}>{label}</label>
        <Tag id={id} className="fx-input" value={values[name]} aria-invalid={errors[name] ? true : undefined}
          onChange={(e) => set(name, e.target.value)} {...extra} as={undefined} rows={Tag === 'textarea' ? 4 : undefined} />
        {errors[name] && <span className="fx-field__error" role="alert">{errors[name]}</span>}
      </div>
    )
  }

  return (
    <form onSubmit={submit} noValidate>
      <PageHead title={t('vendor.profile.title')} lead={t('vendor.profile.lead')}
        action={initial.public.listed && <Button variant="ghost" onClick={() => setPreview(true)}>{t('vendor.profile.preview')}</Button>} />
      {!initial.public.listed && <p className="vx-notice vx-notice--warn">{t('vendor.profile.notListed')}</p>}
      {message && <p className="vx-notice vx-notice--error" role="alert">{message}</p>}

      <div className="vx-detail">
        <div className="vx-stack">
          <Panel title={t('vendor.profile.business')} id="vx-p-business">
            <div className="vx-grid2">
              {input('business_name', t('vendor.profile.name'), { required: true, maxLength: 255 })}
              {input('business_name_ar', t('vendor.profile.nameAr'), { dir: 'rtl', maxLength: 255 })}
              {input('business_description', t('vendor.profile.description'), { as: 'textarea', maxLength: 3000 })}
              {input('business_description_ar', t('vendor.profile.descriptionAr'), { as: 'textarea', dir: 'rtl', maxLength: 3000 })}
            </div>
            <ImageField label={t('vendor.profile.logo')} url={images.logo}
              onUpload={async (file) => saveImages(await postImages('/vendor/profile/logo', [file]))}
              onRemove={async () => saveImages(await api.delete('/vendor/profile/logo'), 'media.removed')} />
          </Panel>

          <Panel title={t('vendor.profile.portfolio')} id="vx-p-portfolio">
            <p className="vx-muted">{t('vendor.profile.portfolioHint')}</p>
            <ImageGallery images={images.portfolio} max={12}
              onAdd={async (files) => saveImages(await postImages('/vendor/profile/portfolio', files, 'images'))}
              onReplace={async (i, file) => saveImages(await postImages(`/vendor/profile/portfolio/${i}/replace`, [file]))}
              onRemove={async (i) => saveImages(await api.delete(`/vendor/profile/portfolio/${i}`), 'media.removed')} />
          </Panel>

          <Panel title={t('vendor.profile.location')} id="vx-p-location">
            <div className="vx-grid2">
              {input('business_city', t('vendor.profile.city'), { maxLength: 100 })}
              {input('business_address', t('vendor.profile.address'), { maxLength: 500 })}
            </div>
          </Panel>

          <Panel title={t('vendor.profile.zones')} id="vx-p-zones">
            <p className="vx-muted">{t('vendor.profile.zonesHint')}</p>
            {errors.delivery_zones && <p className="fx-field__error" role="alert">{errors.delivery_zones}</p>}
            {values.delivery_zones.map((z, i) => {
              const patch = (p) => set('delivery_zones', values.delivery_zones.map((x, j) => (j === i ? { ...x, ...p } : x)))
              return (
                <div key={i} className="vx-repeat vx-repeat--3">
                  {[['area', t('vendor.profile.zone'), 'auto'], ['area_ar', t('vendor.profile.zoneAr'), 'rtl'], ['fee', t('vendor.profile.fee'), 'ltr']].map(([k, label, dir]) => (
                    <div key={k} className="fx-field">
                      <label className="fx-field__label" htmlFor={`vx-zone-${k}-${i}`}>{label}</label>
                      <input id={`vx-zone-${k}-${i}`} className="fx-input" dir={dir} value={z[k] ?? ''} type={k === 'fee' ? 'number' : 'text'} min={k === 'fee' ? 0 : undefined} step={k === 'fee' ? '0.001' : undefined}
                        aria-invalid={errors[`delivery_zones.${i}.${k}`] ? true : undefined} onChange={(e) => patch({ [k]: e.target.value })} />
                      {errors[`delivery_zones.${i}.${k}`] && <span className="fx-field__error" role="alert">{errors[`delivery_zones.${i}.${k}`]}</span>}
                    </div>
                  ))}
                  <button type="button" className="vx-link vx-link--danger" onClick={() => set('delivery_zones', values.delivery_zones.filter((_, j) => j !== i))}>{t('vendor.profile.remove')}</button>
                </div>
              )
            })}
            <Button size="sm" variant="ghost" onClick={() => set('delivery_zones', [...values.delivery_zones, { area: '', area_ar: '', fee: 0 }])}>{t('vendor.profile.addZone')}</Button>
          </Panel>

          <div className="vx-savebar"><span /><Button type="submit" size="lg" loading={busy}>{t('vendor.profile.save')}</Button></div>
        </div>

        <div className="vx-stack">
          <Panel title={t('vendor.profile.account')} id="vx-p-account">
            <dl className="vx-facts">
              <div><dt>{t('vendor.profile.accountName')}</dt><dd>{initial.account.name}</dd></div>
              <div><dt>{t('vendor.profile.email')}</dt><dd dir="ltr">{initial.account.email}</dd></div>
              {initial.account.phone && <div><dt>{t('vendor.profile.phone')}</dt><dd dir="ltr">{initial.account.phone}</dd></div>}
            </dl>
            <p className="vx-muted">{t('vendor.profile.accountHint')}</p>
          </Panel>

          <Panel title={t('vendor.profile.reviews')} id="vx-p-reviews" action={initial.rating !== null && <Rating rating={initial.rating} count={initial.reviews_count} />}>
            {initial.reviews.length === 0 ? <p className="vx-muted">{t('vendor.profile.reviewsEmpty')}</p> : (
              <ul className="vx-reviews">
                {initial.reviews.map((r) => (
                  <li key={r.id}>
                    <Rating rating={r.rating} />
                    {r.comment && <p>“{r.comment}”</p>}
                    <span className="vx-sub">{[r.customer, r.service && pick(r.service), formatDate(r.created_at, lang, { day: 'numeric', month: 'short', year: 'numeric' })].filter(Boolean).join(' · ')}</span>
                  </li>
                ))}
              </ul>
            )}
          </Panel>
        </div>
      </div>

      <ProviderDrawer providerId={preview ? initial.public.id : null} onClose={() => setPreview(false)} />
    </form>
  )
}
