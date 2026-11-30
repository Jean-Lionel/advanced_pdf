import * as pdfjs from 'pdfjs-dist'
import type { PDFDocumentProxy } from 'pdfjs-dist'
import workerSrc from 'pdfjs-dist/build/pdf.worker.min.mjs?url'

pdfjs.GlobalWorkerOptions.workerSrc = workerSrc

/** Runtime assets copied to public/pdfjs by scripts/copy-pdfjs-assets.mjs. */
export const PDFJS_ASSETS = {
  standardFontDataUrl: '/pdfjs/standard_fonts/',
  cMapUrl: '/pdfjs/cmaps/',
  cMapPacked: true,
  wasmUrl: '/pdfjs/wasm/',
  iccUrl: '/pdfjs/iccs/',
}

export { pdfjs }

const cache = new Map<string, { task: ReturnType<typeof pdfjs.getDocument>; promise: Promise<PDFDocumentProxy> }>()

/**
 * Loads a PDF once per URL and shares it between components (page grids, thumbnails).
 * Rejects for password-protected or damaged files.
 */
export function loadPdf(url: string): Promise<PDFDocumentProxy> {
  const cached = cache.get(url)
  if (cached) return cached.promise

  const task = pdfjs.getDocument({ url, withCredentials: true, ...PDFJS_ASSETS })
  const promise = task.promise
  promise.catch(() => cache.delete(url))
  cache.set(url, { task, promise })

  // Keep memory bounded: release the oldest documents.
  while (cache.size > 12) {
    const [oldestUrl, oldest] = cache.entries().next().value!
    void oldest.task.destroy()
    cache.delete(oldestUrl)
  }
  return promise
}
