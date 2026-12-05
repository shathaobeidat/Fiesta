// Arabic text with Western digits (common in Jordan, and consistent with the calendar).
const AR = 'ar-JO-u-nu-latn'

/** Money arrives from the API as a string with 3 decimals ("18.000"). */
export function formatMoney(amount, lang = 'en') {
  if (amount === null || amount === undefined) return ''
  const value = Number(amount)
  const digits = Number.isInteger(value) ? 0 : (String(amount).replace(/0+$/, '').split('.')[1]?.length ?? 0)
  const number = value.toLocaleString(lang === 'ar' ? AR : 'en-JO', {
    minimumFractionDigits: Math.min(Math.max(digits, 0), 3),
    maximumFractionDigits: 3,
  })
  return lang === 'ar' ? `${number} د.أ` : `JOD ${number}`
}

export function formatDate(iso, lang = 'en', opts = { day: 'numeric', month: 'long', year: 'numeric' }) {
  if (!iso) return ''
  const date = iso.length === 10 ? new Date(`${iso}T12:00:00`) : new Date(iso)
  return date.toLocaleDateString(lang === 'ar' ? AR : 'en-GB', opts)
}

export function formatTime(hhmm, lang = 'en') {
  if (!hhmm) return ''
  const [h, m] = hhmm.split(':').map(Number)
  const d = new Date(2000, 0, 1, h, m)
  return d.toLocaleTimeString(lang === 'ar' ? AR : 'en-US', { hour: 'numeric', minute: '2-digit' })
}

/** "YYYY-MM-DD" for a local date. */
export function isoDate(date) {
  const y = date.getFullYear()
  const m = String(date.getMonth() + 1).padStart(2, '0')
  const d = String(date.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}
