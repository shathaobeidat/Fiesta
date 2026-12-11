import { useEffect, useRef, useState } from 'react'
import { useI18n } from '../i18n/I18nContext.jsx'
import { api, readError } from '../lib/api.js'
import { Button } from '../components/ds/Button.jsx'
import { useToast } from '../components/ds/Toast.jsx'
import { IMAGE_ACCEPT, imageProblem } from '../components/media/imageFiles.js'
import { ConfirmDialog, thumb } from './vendorUi.jsx'

/*
 * Service photos (2026-12-11): files, not links.
 *  - Choose photos → previews appear first (nothing is sent yet) → Upload.
 *    For a new service the chosen photos are uploaded right after the service is created
 *    (the editor calls uploadPending with the new id).
 *  - Each saved photo (named by its stored path): Make primary, Replace (keeps its place), Remove (confirmed).
 *  - The browser checks type, size and count first; the server checks everything again.
 */

export function uploadPending(serviceId, files) {
  const body = new FormData()
  files.forEach((f) => body.append('images[]', f))
  return api.post(`/vendor/services/${serviceId}/images`, body)
}

export default function ServicePhotos({ serviceId, images, onChange, pending, setPending, max, maxKb }) {
  const { t } = useI18n()
  const toast = useToast()
  const pick = useRef(null)
  const replaceInput = useRef(null)
  const [replacing, setReplacing] = useState(null)
  const [busy, setBusy] = useState(null) // 'upload' | the photo's path
  const [errors, setErrors] = useState([])
  const [removing, setRemoving] = useState(null)
  const mb = Math.round(maxKb / 1024)
  const room = max - images.length - pending.length

  // Previews of chosen files; their temporary addresses are released when no longer shown.
  const [previews, setPreviews] = useState([])
  useEffect(() => {
    const urls = pending.map((f) => URL.createObjectURL(f))
    setPreviews(urls)
    return () => urls.forEach((u) => URL.revokeObjectURL(u))
  }, [pending])

  const check = (file) => {
    const problem = imageProblem(file, maxKb)
    return problem ? t(...problem) : null
  }

  const choose = (e) => {
    const files = Array.from(e.target.files ?? [])
    e.target.value = ''
    const problems = []
    const ok = []
    files.forEach((f) => {
      const problem = check(f)
      if (problem) problems.push(problem)
      else ok.push(f)
    })
    if (ok.length > room) problems.push(t('vendor.editor.photos.tooMany', { n: Math.max(0, room) }))
    setErrors(problems)
    setPending([...pending, ...ok.slice(0, Math.max(0, room))])
  }

  const run = async (key, request, done) => {
    setBusy(key)
    setErrors([])
    try {
      const { data } = await request()
      onChange(data.data)
      toast?.show(done)
      return true
    } catch (err) {
      const fields = err.response?.data?.errors
      setErrors(fields ? Object.values(fields).flat() : [readError(err, t('common.error')).message])
      return false
    } finally {
      setBusy(null)
    }
  }

  const upload = async () => {
    if (await run('upload', () => uploadPending(serviceId, pending), t('vendor.editor.photos.uploaded'))) setPending([])
  }

  const replace = (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file || !replacing) return
    const problem = check(file)
    if (problem) {
      setErrors([problem])
      return
    }
    const body = new FormData()
    body.append('image', file)
    body.append('path', replacing)
    run(replacing, () => api.post(`/vendor/services/${serviceId}/images/replace`, body), t('vendor.editor.photos.replaced'))
  }

  const remove = async () => {
    const path = removing
    if (await run(path, () => api.delete(`/vendor/services/${serviceId}/images`, { data: { path } }), t('vendor.editor.photos.removed'))) setRemoving(null)
  }

  return (
    <div className="vx-photos">
      <p className="vx-muted">{t('vendor.editor.photos.hint', { n: max, mb })}</p>

      {images.length > 0 ? (
        <ul className="vx-photos__grid">
          {images.map((img, i) => (
            <li key={img.path} className={`vx-photo${img.is_primary ? ' is-primary' : ''}`} aria-busy={busy === img.path || undefined}>
              <img src={thumb(img.url, 320)} alt={t('vendor.editor.photos.alt', { n: i + 1 })} loading="lazy" />
              {img.is_primary && <span className="vx-photo__badge">{t('vendor.editor.photos.primary')}</span>}
              <div className="vx-photo__actions">
                {!img.is_primary && (
                  <button type="button" className="vx-link" disabled={Boolean(busy)}
                    onClick={() => run(img.path, () => api.patch(`/vendor/services/${serviceId}/images/primary`, { path: img.path }), t('vendor.editor.photos.primarySet'))}>
                    {t('vendor.editor.photos.makePrimary')}
                  </button>
                )}
                <button type="button" className="vx-link" disabled={Boolean(busy)} onClick={() => { setReplacing(img.path); replaceInput.current?.click() }}>
                  {t('vendor.editor.photos.replace')}
                </button>
                <button type="button" className="vx-link vx-link--danger" disabled={Boolean(busy)} onClick={() => setRemoving(img.path)}>
                  {t('vendor.editor.remove')}
                </button>
              </div>
            </li>
          ))}
        </ul>
      ) : pending.length === 0 && <p className="vx-photos__empty">{t('vendor.editor.photos.empty')}</p>}

      {pending.length > 0 && (
        <div className="vx-photos__pending">
          <p className="vx-sub">{serviceId ? t('vendor.editor.photos.pending') : t('vendor.editor.photos.newNote')}</p>
          <ul className="vx-photos__grid">
            {pending.map((f, i) => (
              <li key={`${f.name}-${i}`} className="vx-photo vx-photo--pending">
                {previews[i] && <img src={previews[i]} alt={t('vendor.editor.photos.pendingAlt', { n: i + 1 })} />}
                {!serviceId && images.length === 0 && i === 0 && <span className="vx-photo__badge">{t('vendor.editor.photos.primary')}</span>}
                <div className="vx-photo__actions">
                  <button type="button" className="vx-link vx-link--danger" disabled={busy === 'upload'} onClick={() => setPending(pending.filter((_, j) => j !== i))}>
                    {t('vendor.editor.remove')}
                  </button>
                </div>
              </li>
            ))}
          </ul>
        </div>
      )}

      {errors.length > 0 && (
        <ul className="vx-photos__errors" role="alert">
          {errors.map((m, i) => <li key={i} className="fx-field__error">{m}</li>)}
        </ul>
      )}

      <div className="vx-inline">
        {room > 0 && <Button size="sm" variant="ghost" onClick={() => pick.current?.click()} disabled={busy === 'upload'}>{t('vendor.editor.photos.choose')}</Button>}
        {serviceId && pending.length > 0 && (
          <>
            <Button size="sm" loading={busy === 'upload'} onClick={upload}>
              {pending.length === 1 ? t('vendor.editor.photos.uploadOne') : t('vendor.editor.photos.upload', { n: pending.length })}
            </Button>
            <button type="button" className="vx-link" disabled={busy === 'upload'} onClick={() => { setPending([]); setErrors([]) }}>{t('vendor.editor.photos.clear')}</button>
          </>
        )}
      </div>

      <input ref={pick} type="file" accept={IMAGE_ACCEPT} multiple hidden onChange={choose} />
      <input ref={replaceInput} type="file" accept={IMAGE_ACCEPT} hidden onChange={replace} />

      <ConfirmDialog open={removing !== null} title={t('vendor.editor.photos.removeTitle')} confirmLabel={t('vendor.editor.remove')}
        cancelLabel={t('vendor.editor.photos.keep')} onConfirm={remove} onClose={() => setRemoving(null)} busy={busy === removing} danger>
        <p className="vx-muted">{t('vendor.editor.photos.removeText')}</p>
      </ConfirmDialog>
    </div>
  )
}
