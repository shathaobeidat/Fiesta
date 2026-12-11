import { api } from '../../lib/api.js'

/*
 * Image uploads, the same rules everywhere in Fiesta (2026-12-11). The server checks them again
 * (App\Services\Media\ImageStore): JPG, PNG or WebP, up to 5 MB each.
 */
export const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp']
export const IMAGE_ACCEPT = IMAGE_TYPES.join(',')
export const IMAGE_MAX_KB = 5120

/** A message key + params when the file can't be uploaded, otherwise null. */
export function imageProblem(file, maxKb = IMAGE_MAX_KB) {
  if (!IMAGE_TYPES.includes(file.type)) return ['media.badType', { name: file.name }]
  if (file.size > maxKb * 1024) return ['media.tooBig', { name: file.name, mb: Math.round(maxKb / 1024) }]
  return null
}

/** POST one file as "image" (or several as "images[]") with multipart form data. */
export function postImages(url, files, field = 'image') {
  const body = new FormData()
  if (field === 'images') files.forEach((f) => body.append('images[]', f))
  else body.append('image', files[0])
  return api.post(url, body)
}

/** The first validation message of a failed upload, or a fallback. */
export function uploadError(err, fallback) {
  const fields = err?.response?.data?.errors
  if (fields) return Object.values(fields).flat()[0]
  return err?.response?.data?.message ?? fallback
}
