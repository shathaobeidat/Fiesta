import { useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { useI18n } from '../../i18n/I18nContext.jsx'
import { useSession } from '../../context/SessionContext.jsx'
import { api, readError } from '../../lib/api.js'
import { Button } from '../ds/Button.jsx'
import { Modal } from '../ds/Modal.jsx'
import { useToast } from '../ds/Toast.jsx'

/*
 * "Add to cart" for a whole package, in one click (2026-12-11). Like a service, the date, time
 * and area are chosen at Checkout, where the whole bag is checked for that event. The server
 * checks the package's prices now and returns the new bag count for the header; the same
 * package already waiting for Checkout is not added twice.
 */
export default function AddPackageToCart({ pkg, className }) {
  const { t, pick } = useI18n()
  const { user, setCartCount } = useSession()
  const navigate = useNavigate()
  const location = useLocation()
  const toast = useToast()
  const [busy, setBusy] = useState(false)
  const [added, setAdded] = useState(null) // { merged }

  const add = async () => {
    if (!user) {
      navigate('/login', { state: { from: location.pathname } })
      return
    }
    setBusy(true)
    try {
      const { data } = await api.post('/cart/packages', { package_id: pkg.id })
      setCartCount(data.meta.cart_count)
      setAdded({ merged: data.meta.merged })
    } catch (err) {
      toast?.error(readError(err, t('common.error')).message)
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <Button size="lg" className={className} loading={busy} onClick={add}>{t('packages.addToCart')}</Button>

      <Modal open={added !== null} onClose={() => setAdded(null)} title={added?.merged ? t('packages.alreadyTitle') : t('packages.addedTitle')} closeLabel={t('nav.close')}>
        <div className="pk-added">
          <p className="fx-text">{pick(pkg)}</p>
          <p className="fx-field__hint">{t('packages.addNote')}</p>
          <div className="pk-added__actions">
            <Button variant="ghost" onClick={() => setAdded(null)}>{t('detail.continueShopping')}</Button>
            <Button onClick={() => navigate('/bag')}>{t('detail.goToCart')}</Button>
          </div>
        </div>
      </Modal>
    </>
  )
}
