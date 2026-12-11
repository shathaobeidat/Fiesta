import { useEffect, useId, useRef, useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { Button } from '../ds/Button.jsx'
import { Modal } from '../ds/Modal.jsx'
import { IMAGE_ACCEPT, imageProblem, uploadError } from './imageFiles.js'
import './media.css'

/*
 * One uploaded image (a logo, a profile picture): preview, choose / replace, remove (confirmed).
 * The parent does the request: onUpload(file) and onRemove() return promises. While uploading,
 * the chosen file shows right away as the preview.
 */
export default function ImageField({ label, hint, url, onUpload, onRemove, round = false, fallback = null }) {
  const { t } = useI18n()
  const id = useId()
  const input = useRef(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const [local, setLocal] = useState(null) // preview of the file being uploaded
  const [confirm, setConfirm] = useState(false)

  useEffect(() => () => local && URL.revokeObjectURL(local), [local])

  const choose = async (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file) return
    const problem = imageProblem(file)
    if (problem) {
      setError(t(...problem))
      return
    }
    setError(null)
    setLocal(URL.createObjectURL(file))
    setBusy(true)
    try {
      await onUpload(file)
    } catch (err) {
      setError(uploadError(err, t('common.error')))
    } finally {
      setBusy(false)
      setLocal(null)
    }
  }

  const remove = async () => {
    setBusy(true)
    setError(null)
    try {
      await onRemove()
      setConfirm(false)
    } catch (err) {
      setError(uploadError(err, t('common.error')))
    } finally {
      setBusy(false)
    }
  }

  const shown = local ?? url
  return (
    <div className="fx-field fx-image-field">
      <span className="fx-field__label" id={`${id}-label`}>{label}</span>
      <div className="fx-image-field__row">
        <div className={`fx-image-field__preview${round ? ' is-round' : ''}${busy ? ' is-busy' : ''}`} aria-busy={busy || undefined}>
          {shown ? <img src={shown} alt={label} /> : (fallback ?? <span className="fx-image-field__empty" aria-hidden="true">+</span>)}
        </div>
        <div className="fx-image-field__actions">
          <Button size="sm" variant="ghost" loading={busy && !confirm} onClick={() => input.current?.click()} aria-describedby={`${id}-hint`}>
            {url ? t('media.replace') : t('media.choose')}
          </Button>
          {url && <Button size="sm" variant="quiet" disabled={busy} onClick={() => setConfirm(true)}>{t('media.remove')}</Button>}
        </div>
      </div>
      <span id={`${id}-hint`} className="fx-field__hint">{hint ?? t('media.hintOne', { mb: 5 })}</span>
      {error && <span className="fx-field__error" role="alert">{error}</span>}
      <input ref={input} type="file" accept={IMAGE_ACCEPT} hidden onChange={choose} aria-labelledby={`${id}-label`} />

      <Modal open={confirm} onClose={busy ? () => {} : () => setConfirm(false)} title={t('media.removeTitle')} closeLabel={t('nav.close')}>
        <div className="fx-image-confirm">
          <p>{t('media.removeText')}</p>
          <div className="fx-image-confirm__actions">
            <Button variant="ghost" onClick={() => setConfirm(false)} disabled={busy}>{t('media.keep')}</Button>
            <Button variant="danger" loading={busy} onClick={remove}>{t('media.remove')}</Button>
          </div>
        </div>
      </Modal>
    </div>
  )
}
