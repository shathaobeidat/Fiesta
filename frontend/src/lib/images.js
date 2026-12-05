/*
 * Unsplash images are stored as their base URL. Here we ask Unsplash's image CDN for
 * the right size and format, and give the browser a srcset so it downloads a sharp
 * image for the actual screen (including high-density / retina displays).
 */
export function unsplash(url, width = 800, { height, quality = 80 } = {}) {
  if (!url) return ''
  const params = new URLSearchParams({ w: String(width), q: String(quality), auto: 'format', fit: 'crop' })
  if (height) params.set('h', String(height))
  return `${url}?${params.toString()}`
}

export function unsplashSrcSet(url, widths = [480, 800, 1200, 1600, 2400], opts = {}) {
  if (!url) return undefined
  return widths
    .map((w) => `${unsplash(url, w, { ...opts, height: opts.ratio ? Math.round(w / opts.ratio) : undefined })} ${w}w`)
    .join(', ')
}
