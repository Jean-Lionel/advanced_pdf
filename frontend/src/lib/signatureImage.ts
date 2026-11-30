/**
 * Helpers to turn a drawn, typed or scanned signature into a clean transparent PNG.
 */

/** Crops a canvas to its non-transparent pixels, with a small margin. Returns null if empty. */
export function trimCanvas(source: HTMLCanvasElement, padding = 8): HTMLCanvasElement | null {
  const ctx = source.getContext('2d')!
  const { width, height } = source
  const data = ctx.getImageData(0, 0, width, height).data
  let minX = width
  let minY = height
  let maxX = -1
  let maxY = -1
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      if (data[(y * width + x) * 4 + 3]! > 16) {
        if (x < minX) minX = x
        if (x > maxX) maxX = x
        if (y < minY) minY = y
        if (y > maxY) maxY = y
      }
    }
  }
  if (maxX < 0) return null
  const x = Math.max(0, minX - padding)
  const y = Math.max(0, minY - padding)
  const w = Math.min(width, maxX + padding + 1) - x
  const h = Math.min(height, maxY + padding + 1) - y
  const out = document.createElement('canvas')
  out.width = w
  out.height = h
  out.getContext('2d')!.drawImage(source, x, y, w, h, 0, 0, w, h)
  return out
}

/** Makes near-white pixels transparent (for photos or scans of a signature on paper). */
export function removeWhiteBackground(canvas: HTMLCanvasElement, threshold = 215): void {
  const ctx = canvas.getContext('2d')!
  const image = ctx.getImageData(0, 0, canvas.width, canvas.height)
  const d = image.data
  for (let i = 0; i < d.length; i += 4) {
    const lightness = (d[i]! + d[i + 1]! + d[i + 2]!) / 3
    if (lightness >= threshold) d[i + 3] = 0
    else if (lightness > threshold - 40) d[i + 3] = Math.round(d[i + 3]! * ((threshold - lightness) / 40))
  }
  ctx.putImageData(image, 0, 0)
}

/** Scales a canvas down so it fits in max × max (keeps aspect ratio). */
export function fitCanvas(source: HTMLCanvasElement, maxWidth = 1200, maxHeight = 400): HTMLCanvasElement {
  const ratio = Math.min(1, maxWidth / source.width, maxHeight / source.height)
  if (ratio === 1) return source
  const out = document.createElement('canvas')
  out.width = Math.round(source.width * ratio)
  out.height = Math.round(source.height * ratio)
  out.getContext('2d')!.drawImage(source, 0, 0, out.width, out.height)
  return out
}

export function canvasToPng(canvas: HTMLCanvasElement): Promise<Blob> {
  return new Promise((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('empty'))), 'image/png'))
}

export function blobToDataUrl(blob: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result))
    reader.onerror = reject
    reader.readAsDataURL(blob)
  })
}

export const SIGNATURE_FONTS = ['Great Vibes', 'Dancing Script', 'Satisfy', 'Caveat'] as const
