import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { api, readError } from '../../lib/api.js'
import { Button } from '../../components/ds/Button.jsx'
import { useToast } from '../../components/ds/Toast.jsx'
import { BackLink, LoadGate, PageHead, Panel, fieldErrors, useVendorApi, useVendorData } from '../vendorUi.jsx'
import ServicePhotos, { uploadPending } from '../ServicePhotos.jsx'

/*
 * Create or edit a service. The service, its quantity limits and its occasions are saved in one
 * request (the server saves them together or not at all). Category details come from the
 * category's own list; quantity limits only show for methods that use a quantity.
 * Photos are uploaded files managed by ServicePhotos (their own requests, not part of the save).
 * Photography (form.hourly_categories) is always priced by the hour.
 */
const QUANTITY_METHODS = ['per_item', 'per_person', 'duration']

const EMPTY = {
  category_id: '', name: '', name_ar: '', description: '', description_ar: '',
  price: '', pricing_method: 'fixed',
  options: [], inclusions: [], specifications: {}, choice_groups: [],
  event_type_ids: [], min_quantity: 1, max_quantity: 1, is_active: false,
}

function fromService(s) {
  return {
    ...EMPTY,
    ...Object.fromEntries(Object.keys(EMPTY).filter((k) => s[k] !== undefined && s[k] !== null).map((k) => [k, s[k]])),
    specifications: s.specifications && !Array.isArray(s.specifications) ? s.specifications : {},
  }
}

function Input({ label, name, errors, hint, ...rest }) {
  const id = `vx-${name.replace(/\./g, '-')}`
  const error = errors[name]
  return (
    <div className="fx-field">
      <label className="fx-field__label" htmlFor={id}>{label}</label>
      {rest.as === 'textarea'
        ? <textarea id={id} className="fx-input" rows={4} aria-invalid={error ? true : undefined} aria-describedby={error || hint ? `${id}-msg` : undefined} {...rest} as={undefined} />
        : <input id={id} className="fx-input" aria-invalid={error ? true : undefined} aria-describedby={error || hint ? `${id}-msg` : undefined} {...rest} />}
      {error ? <span id={`${id}-msg`} className="fx-field__error" role="alert">{error}</span> : hint && <span id={`${id}-msg`} className="fx-field__hint">{hint}</span>}
    </div>
  )
}

export default function ServiceEditor() {
  const { id } = useParams()
  const isNew = !id
  const state = useVendorApi(isNew ? '/vendor/services' : `/vendor/services/${id}`)

  return (
    <LoadGate state={state} rows={6}>
      {(response) => <EditorForm key={id ?? 'new'} id={id} initial={isNew ? EMPTY : fromService(response.data)} initialPhotos={isNew ? [] : response.data.images ?? []} form={response.meta.form} />}
    </LoadGate>
  )
}

function EditorForm({ id, initial, initialPhotos, form }) {
  const { t, pick, lang } = useI18n()
  const toast = useToast()
  const navigate = useNavigate()
  const { refresh } = useVendorData()
  const [values, setValues] = useState(initial)
  const [errors, setErrors] = useState({})
  const [message, setMessage] = useState(null)
  const [busy, setBusy] = useState(false)
  const [photos, setPhotos] = useState(initialPhotos)
  const [pending, setPending] = useState([]) // chosen photos not uploaded yet

  const set = (key, value) => setValues((v) => ({ ...v, [key]: value }))
  const setIn = (key, index, patch) => set(key, values[key].map((row, i) => (i === index ? { ...row, ...patch } : row)))
  const removeAt = (key, index) => set(key, values[key].filter((_, i) => i !== index))
  const category = form.categories.find((c) => String(c.id) === String(values.category_id))
  const hourly = Boolean(category && (form.hourly_categories ?? []).includes(category.slug))
  const method = hourly ? 'duration' : values.pricing_method
  const usesQuantity = QUANTITY_METHODS.includes(method)
  const qtyKey = usesQuantity ? method : 'other'

  const submit = async (e) => {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    setMessage(null)
    const payload = {
      ...values,
      category_id: values.category_id ? Number(values.category_id) : null,
      pricing_method: method,
      specifications: Object.fromEntries(Object.entries(values.specifications).filter(([key]) => category?.specifications.some((s) => s.key === key))),
      min_quantity: usesQuantity ? Number(values.min_quantity) : (Number(values.min_quantity) || 1),
      max_quantity: usesQuantity ? Number(values.max_quantity) : Math.max(Number(values.max_quantity) || 1, Number(values.min_quantity) || 1),
    }
    try {
      const { data } = id ? await api.patch(`/vendor/services/${id}`, payload) : await api.post('/vendor/services', payload)
      toast?.show(id ? t('vendor.editor.saved') : t('vendor.editor.created'))
      refresh()
      if (id) {
        setValues(fromService(data.data)) // what the server saved (keys, rounding)
        return
      }
      // A new service: upload the photos chosen before it existed, then open it.
      if (pending.length) {
        try {
          await uploadPending(data.data.id, pending)
        } catch (err) {
          toast?.error(readError(err, t('common.error')).message)
        }
        refresh()
      }
      navigate(`/vendor/services/${data.data.id}`, { replace: true })
    } catch (err) {
      if (err.response?.status === 422) {
        setErrors(fieldErrors(err))
        setMessage(t('vendor.editor.fixErrors'))
      } else {
        setMessage(readError(err, t('vendor.state.saveFailed')).message)
      }
    } finally {
      setBusy(false)
    }
  }

  const field = (name, label, extra = {}) => (
    <Input label={label} name={name} errors={errors} value={values[name] ?? ''} onChange={(e) => set(name, e.target.value)} {...extra} />
  )

  return (
    <form className="vx-editor" onSubmit={submit} noValidate>
      <PageHead
        back={<BackLink to="/vendor/services">{t('vendor.editor.back')}</BackLink>}
        title={id ? t('vendor.editor.editTitle') : t('vendor.editor.newTitle')}
        lead={t('vendor.editor.snapshotNote')}
      />

      {message && <p className="vx-notice vx-notice--error" role="alert">{message}</p>}

      <div className="vx-stack">
        <Panel title={t('vendor.editor.basics')} id="vx-basics">
          <div className="vx-grid2">
            {field('name', t('vendor.editor.name'), { required: true, maxLength: 255 })}
            {field('name_ar', t('vendor.editor.nameAr'), { dir: 'rtl', maxLength: 255 })}
            {field('description', t('vendor.editor.description'), { as: 'textarea', maxLength: 5000 })}
            {field('description_ar', t('vendor.editor.descriptionAr'), { as: 'textarea', dir: 'rtl', maxLength: 5000 })}
          </div>
          <div className="fx-field">
            <label className="fx-field__label" htmlFor="vx-category">{t('vendor.editor.category')}</label>
            <select id="vx-category" className="fx-input" value={values.category_id} aria-invalid={errors.category_id ? true : undefined}
              onChange={(e) => set('category_id', e.target.value)}>
              <option value="">{t('vendor.editor.chooseCategory')}</option>
              {form.categories.map((c) => <option key={c.id} value={c.id}>{pick(c)}</option>)}
            </select>
            {errors.category_id && <span className="fx-field__error" role="alert">{errors.category_id}</span>}
          </div>
          <fieldset className="vx-fieldset">
            <legend className="fx-field__label">{t('vendor.editor.occasions')}</legend>
            <div className="fx-chips">
              {form.event_types.map((o) => {
                const on = values.event_type_ids.includes(o.id)
                return (
                  <button key={o.id} type="button" className="fx-chip" aria-pressed={on}
                    onClick={() => set('event_type_ids', on ? values.event_type_ids.filter((x) => x !== o.id) : [...values.event_type_ids, o.id])}>
                    {pick(o)}
                  </button>
                )
              })}
            </div>
            {errors.event_type_ids ? <span className="fx-field__error" role="alert">{errors.event_type_ids}</span> : <span className="fx-field__hint">{t('vendor.editor.occasionsHint')}</span>}
          </fieldset>
        </Panel>

        <Panel title={t('vendor.editor.pricing')} id="vx-pricing">
          <div className="vx-grid2">
            <div className="fx-field">
              <label className="fx-field__label" htmlFor="vx-method">{t('vendor.editor.method')}</label>
              <select id="vx-method" className="fx-input" value={method} disabled={hourly} aria-describedby="vx-method-hint" onChange={(e) => set('pricing_method', e.target.value)}>
                {form.pricing_methods.map((m) => <option key={m} value={m}>{t(`vendor.editor.methods.${m}`)}</option>)}
              </select>
              <span id="vx-method-hint" className="fx-field__hint">{hourly ? t('vendor.editor.hourlyLocked') : t(`vendor.editor.methodHints.${method}`)}</span>
            </div>
            {field('price', t('vendor.editor.price'), { type: 'number', min: 0, step: '0.001', inputMode: 'decimal', required: true, dir: 'ltr' })}
            {usesQuantity && field('min_quantity', t(`vendor.editor.min.${qtyKey}`), { type: 'number', min: 1, dir: 'ltr' })}
            {usesQuantity && field('max_quantity', t(`vendor.editor.max.${qtyKey}`), { type: 'number', min: 1, dir: 'ltr' })}
          </div>
        </Panel>

        <Panel title={t('vendor.editor.media')} id="vx-media">
          <ServicePhotos serviceId={id} images={photos} onChange={(list) => { setPhotos(list); refresh() }}
            pending={pending} setPending={setPending} max={form.max_images} maxKb={form.max_image_kb ?? 5120} />
        </Panel>

        <Panel title={t('vendor.editor.options')} id="vx-options">
          {values.options.map((o, i) => (
            <div key={i} className="vx-repeat vx-repeat--3">
              <Input label={t('vendor.editor.nameEn')} name={`options.${i}.name`} errors={errors} value={o.name ?? ''} onChange={(e) => setIn('options', i, { name: e.target.value })} />
              <Input label={t('vendor.editor.nameArShort')} name={`options.${i}.name_ar`} errors={errors} dir="rtl" value={o.name_ar ?? ''} onChange={(e) => setIn('options', i, { name_ar: e.target.value })} />
              <Input label={t('vendor.editor.optionPrice')} name={`options.${i}.price`} errors={errors} type="number" min={0} step="0.001" dir="ltr" value={o.price ?? ''} onChange={(e) => setIn('options', i, { price: e.target.value })} />
              <button type="button" className="vx-link vx-link--danger" onClick={() => removeAt('options', i)}>{t('vendor.editor.remove')}</button>
            </div>
          ))}
          <Button size="sm" variant="ghost" onClick={() => set('options', [...values.options, { name: '', name_ar: '', price: 0 }])}>{t('vendor.editor.addOption')}</Button>
        </Panel>

        <Panel title={t('vendor.editor.inclusions')} id="vx-inclusions">
          {values.inclusions.map((row, i) => (
            <div key={i} className="vx-repeat">
              <Input label={t('vendor.editor.english')} name={`inclusions.${i}.en`} errors={errors} value={row.en ?? ''} onChange={(e) => setIn('inclusions', i, { en: e.target.value })} />
              <Input label={t('vendor.editor.arabic')} name={`inclusions.${i}.ar`} errors={errors} dir="rtl" value={row.ar ?? ''} onChange={(e) => setIn('inclusions', i, { ar: e.target.value })} />
              <button type="button" className="vx-link vx-link--danger" onClick={() => removeAt('inclusions', i)}>{t('vendor.editor.remove')}</button>
            </div>
          ))}
          <Button size="sm" variant="ghost" onClick={() => set('inclusions', [...values.inclusions, { en: '', ar: '' }])}>{t('vendor.editor.addInclusion')}</Button>
        </Panel>

        <Panel title={t('vendor.editor.specs')} id="vx-specs">
          {errors.specifications && <p className="fx-field__error" role="alert">{errors.specifications}</p>}
          {!category ? <p className="vx-muted">{t('vendor.editor.specsNone')}</p> : category.specifications.map((spec) => (
            <div key={spec.key} className="vx-repeat">
              {['en', 'ar'].map((l) => (
                <Input key={l} label={`${lang === 'ar' ? spec.ar : spec.en} (${t(l === 'en' ? 'vendor.editor.english' : 'vendor.editor.arabic')})`}
                  name={`specifications.${spec.key}.${l}`} errors={errors} dir={l === 'ar' ? 'rtl' : 'ltr'}
                  value={values.specifications[spec.key]?.[l] ?? ''}
                  onChange={(e) => set('specifications', { ...values.specifications, [spec.key]: { ...(values.specifications[spec.key] ?? {}), [l]: e.target.value } })} />
              ))}
            </div>
          ))}
        </Panel>

        <Panel title={t('vendor.editor.choices')} id="vx-choices">
          <p className="vx-muted">{t('vendor.editor.choicesHint')}</p>
          {values.choice_groups.map((g, gi) => (
            <fieldset key={gi} className="vx-group" aria-label={pick(g) || t('vendor.editor.groupName')}>
              <div className="vx-repeat">
                <Input label={t('vendor.editor.groupName')} name={`choice_groups.${gi}.name`} errors={errors} value={g.name ?? ''} onChange={(e) => setIn('choice_groups', gi, { name: e.target.value })} />
                <Input label={t('vendor.editor.groupNameAr')} name={`choice_groups.${gi}.name_ar`} errors={errors} dir="rtl" value={g.name_ar ?? ''} onChange={(e) => setIn('choice_groups', gi, { name_ar: e.target.value })} />
              </div>
              <label className="vx-check">
                <input type="checkbox" checked={Boolean(g.required)} onChange={(e) => setIn('choice_groups', gi, { required: e.target.checked })} /> {t('vendor.editor.required')}
              </label>
              {errors[`choice_groups.${gi}.options`] && <p className="fx-field__error" role="alert">{errors[`choice_groups.${gi}.options`]}</p>}
              {(g.options ?? []).map((o, oi) => {
                const patchOption = (patch) => setIn('choice_groups', gi, { options: g.options.map((x, j) => (j === oi ? { ...x, ...patch } : x)) })
                return (
                  <div key={oi} className="vx-repeat vx-repeat--3">
                    <Input label={t('vendor.editor.nameEn')} name={`choice_groups.${gi}.options.${oi}.name`} errors={errors} value={o.name ?? ''} onChange={(e) => patchOption({ name: e.target.value })} />
                    <Input label={t('vendor.editor.nameArShort')} name={`choice_groups.${gi}.options.${oi}.name_ar`} errors={errors} dir="rtl" value={o.name_ar ?? ''} onChange={(e) => patchOption({ name_ar: e.target.value })} />
                    <Input label={t('vendor.editor.optionPrice')} name={`choice_groups.${gi}.options.${oi}.price`} errors={errors} type="number" min={0} step="0.001" dir="ltr" value={o.price ?? ''} onChange={(e) => patchOption({ price: e.target.value })} />
                    <button type="button" className="vx-link vx-link--danger" onClick={() => setIn('choice_groups', gi, { options: g.options.filter((_, j) => j !== oi) })}>{t('vendor.editor.remove')}</button>
                  </div>
                )
              })}
              <div className="vx-inline">
                <Button size="sm" variant="ghost" onClick={() => setIn('choice_groups', gi, { options: [...(g.options ?? []), { name: '', name_ar: '', price: 0 }] })}>{t('vendor.editor.addChoice')}</Button>
                <button type="button" className="vx-link vx-link--danger" onClick={() => removeAt('choice_groups', gi)}>{t('vendor.editor.removeGroup')}</button>
              </div>
            </fieldset>
          ))}
          <Button size="sm" variant="ghost" onClick={() => set('choice_groups', [...values.choice_groups, { name: '', name_ar: '', required: true, options: [{ name: '', name_ar: '', price: 0 }] }])}>{t('vendor.editor.addGroup')}</Button>
        </Panel>

        <div className="vx-savebar">
          <label className="vx-check">
            <input type="checkbox" checked={Boolean(values.is_active)} onChange={(e) => set('is_active', e.target.checked)} /> {t('vendor.editor.visible')}
          </label>
          <Button type="submit" size="lg" loading={busy}>{id ? t('vendor.editor.save') : t('vendor.editor.create')}</Button>
        </div>
      </div>
    </form>
  )
}
