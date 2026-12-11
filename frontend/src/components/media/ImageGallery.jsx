import { useEffect, useRef, useState } from 'react'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { Button } from '../ds/Button.jsx'
import { Modal } from '../ds/Modal.jsx'
import { IMAGE_ACCEPT, IMAGE_MAX_KB, imageProblem, uploadError } from './imageFiles.js'
import './media.css'

/*
 * A list of uploaded images (a portfolio): choose photos → previews first → Upload;
 * each saved photo can be replaced (keeps its place) or removed (confirmed).
 * The parent does the requests: onAdd(files), onReplace(index, file), onRemove(index) — promises.
 */
export default function ImageGallery({ images, max, onAdd, onReplace, onRemove, altFor }) {
  const { t } = useI18n()
  const pick = useRef(null)
  const replaceInput = useRef(null)
  const [pending, setPending] = useState([])
  const [previews, setPreviews] = useState([])
  const [busy, setBusy] = useState(null) // 'upload' | index
  const [errors, setErrors] = useState([])
  const [replacing, setReplacing] = useState(null)
  const [removing, setRemoving] = useState(null)
  const room = max - images.length - pending.length
  const mb = Math.round(IMAGE_MAX_KB / 1024)

  useEffect(() => {
    const urls = pending.map((f) => URL.createObjectURL(f))
    setPreviews(urls)
    return () => urls.forEach((u) => URL.revokeObjectURL(u))
  }, [pending])

  const run = async (key, fn) => {
    setBusy(key)
    setErrors([])
    try {
      await fn()
      return true
    } catch (err) {
      setErrors([uploadError(err, t('common.error'))])
      return false
    } finally {
      setBusy(null)
    }
  }

  const choose = (e) => {
    const files = Array.from(e.target.files ?? [])
    e.target.value = ''
    const problems = []
    const ok = []
    files.forEach((f) => {
      const p = imageProblem(f)
      if (p) problems.push(t(...p))
      else ok.push(f)
    })
    if (ok.length > room) problems.push(t('media.tooMany', { n: Math.max(0, room) }))
    setErrors(problems)
    setPending([...pending, ...ok.slice(0, Math.max(0, room))])
  }

  const replace = (e) => {
    const file = e.target.files?.[0]
    e.target.value = ''
    if (!file || replacing === null) return
    const p = imageProblem(file)
    if (p) {
      setErrors([t(...p)])
      return
    }
    const index = replacing
    run(index, () => onReplace(index, file))
  }

  return (
    <div className="fx-gallery">
      <p className="fx-field__hint">{t('media.hintMany', { n: max, mb })}</p>
      {images.length > 0 ? (
        <ul className="fx-gallery__grid">
          {images.map((url, i) => (
            <li key={`${url}-${i}`} className="fx-gallery__item" aria-busy={busy === i || undefined}>
              <img src={url} alt={altFor ? altFor(i) : t('media.photoN', { n: i + 1 })} loading="lazy" />
              <div className="fx-gallery__actions">
                <button type="button" className="fx-gallery__link" disabled={busy !== null} onClick={() => { setReplacing(i); replaceInput.current?.click() }}>{t('media.replace')}</button>
                <button type="button" className="fx-gallery__link is-danger" disabled={busy !== null} onClick={() => setRemoving(i)}>{t('media.remove')}</button>
              </div>
            </li>
          ))}
        </ul>
      ) : pending.length === 0 && <p className="fx-gallery__empty">{t('media.empty')}</p>}

      {pending.length > 0 && (
        <div className="fx-gallery__pending">
          <p className="fx-field__hint">{t('media.pending')}</p>
          <ul className="fx-gallery__grid">
            {pending.map((f, i) => (
              <li key={`${f.name}-${i}`} className="fx-gallery__item is-pending">
                {previews[i] && <img src={previews[i]} alt={t('media.newN', { n: i + 1 })} />}
                <div className="fx-gallery__actions">
                  <button type="button" className="fx-gallery__link is-danger" disabled={busy === 'upload'} onClick={() => setPending(pending.filter((_, j) => j !== i))}>{t('media.remove')}</button>
                </div>
              </li>
            ))}
          </ul>
        </div>
      )}

      {errors.length > 0 && (
        <ul className="fx-gallery__errors" role="alert">{errors.map((m, i) => <li key={i} className="fx-field__error">{m}</li>)}</ul>
      )}

      <div className="fx-gallery__bar">
        {room > 0 && <Button size="sm" variant="ghost" onClick={() => pick.current?.click()} disabled={busy === 'upload'}>{t('media.choosePhotos')}</Button>}
        {pending.length > 0 && (
          <>
            <Button size="sm" loading={busy === 'upload'} onClick={async () => { if (await run('upload', () => onAdd(pending))) setPending([]) }}>
              {pending.length === 1 ? t('media.uploadOne') : t('media.upload', { n: pending.length })}
            </Button>
            <button type="button" className="fx-gallery__link" disabled={busy === 'upload'} onClick={() => { setPending([]); setErrors([]) }}>{t('media.clear')}</button>
          </>
        )}
      </div>

      <input ref={pick} type="file" accept={IMAGE_ACCEPT} multiple hidden onChange={choose} />
      <input ref={replaceInput} type="file" accept={IMAGE_ACCEPT} hidden onChange={replace} />

      <Modal open={removing !== null} onClose={busy !== null ? () => {} : () => setRemoving(null)} title={t('media.removeTitle')} closeLabel={t('nav.close')}>
        <div className="fx-image-confirm">
          <p>{t('media.removeText')}</p>
          <div className="fx-image-confirm__actions">
            <Button variant="ghost" onClick={() => setRemoving(null)} disabled={busy !== null}>{t('media.keep')}</Button>
            <Button variant="danger" loading={busy !== null} onClick={async () => { const i = removing; if (await run(i, () => onRemove(i))) setRemoving(null) }}>{t('media.remove')}</Button>
          </div>
        </div>
      </Modal>
    </div>
  )
}
