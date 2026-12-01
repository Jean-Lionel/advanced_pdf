import { PDFDict, PDFDocument, PDFHexString, PDFName, PDFRef, StandardFonts } from 'pdf-lib'

export type AnnotationCategory = 'comments' | 'markup' | 'drawings' | 'links' | 'forms'

const ANNOTATION_SUBTYPES: Record<AnnotationCategory, string[]> = {
  comments: ['Text', 'FreeText', 'Popup', 'FileAttachment', 'Sound', 'Movie'],
  markup: ['Highlight', 'Underline', 'Squiggly', 'StrikeOut', 'Caret'],
  drawings: ['Ink', 'Square', 'Circle', 'Polygon', 'PolyLine', 'Line', 'Stamp'],
  links: ['Link'],
  forms: ['Widget'],
}

export type PdfMetadata = {
  title: string
  author: string
  subject: string
  keywords: string
  creator: string
}

export type PdfBookmark = { title: string; page: number }
export type PdfPageLabels = { format: string; position: 'bottom-center' | 'bottom-right' | 'top-center' }
export type PdfHeaderFooter = {
  headerLeft: string
  headerCenter: string
  headerRight: string
  footerLeft: string
  footerCenter: string
  footerRight: string
}
export type PdfPageMargins = { top: number; right: number; bottom: number; left: number }
export type PdfPageSize = 'a4' | 'letter' | 'a3'
export type BatesOptions = { prefix: string; start: number; digits: number; position: 'top-right' | 'bottom-right' }

function fitPdfText(text: string, font: Awaited<ReturnType<PDFDocument['embedFont']>>, size: number, maxWidth: number): string {
  let end = text.length
  while (end > 0 && font.widthOfTextAtSize(text.slice(0, end), size) > maxWidth) end--
  return text.slice(0, end)
}

export async function removePdfAnnotations(
  bytes: ArrayBuffer,
  categories: readonly AnnotationCategory[],
): Promise<{ bytes: Uint8Array; removed: number }> {
  const document = await PDFDocument.load(bytes)
  const subtypes = new Set(categories.flatMap((category) => ANNOTATION_SUBTYPES[category]))
  let removed = 0

  for (const page of document.getPages()) {
    const annotations = page.node.Annots()
    if (!annotations) continue

    for (let index = annotations.size() - 1; index >= 0; index--) {
      const entry = annotations.get(index)
      const annotation = document.context.lookupMaybe(entry, PDFDict)
      const subtype = annotation?.lookupMaybe(PDFName.of('Subtype'), PDFName)?.decodeText()
      if (!subtype || !subtypes.has(subtype)) continue

      annotations.remove(index)
      if (entry instanceof PDFRef) document.context.delete(entry)
      removed++
    }

    if (annotations.size() === 0) page.node.delete(PDFName.of('Annots'))
  }

  return { bytes: new Uint8Array(await document.save()), removed }
}

export async function updatePdfMetadata(bytes: ArrayBuffer, metadata: PdfMetadata): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  document.setTitle(metadata.title.trim())
  document.setAuthor(metadata.author.trim())
  document.setSubject(metadata.subject.trim())
  document.setKeywords(metadata.keywords.split(',').map((keyword) => keyword.trim()).filter(Boolean))
  document.setCreator(metadata.creator.trim())
  document.setModificationDate(new Date())
  return new Uint8Array(await document.save())
}

export async function createPdfBookmarks(bytes: ArrayBuffer, bookmarks: readonly PdfBookmark[]): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  const pages = document.getPages()
  const entries = bookmarks
    .map(({ title, page }) => ({ title: title.trim(), page }))
    .filter(({ title }) => title.length > 0)

  if (entries.length === 0) throw new RangeError('At least one bookmark is required.')
  if (entries.some(({ page }) => !Number.isInteger(page) || page < 1 || page > pages.length)) {
    throw new RangeError('A bookmark references an invalid page.')
  }

  const context = document.context
  const outlineRoot = context.obj({ Type: 'Outlines', Count: entries.length })
  const outlineRootRef = context.register(outlineRoot)
  const itemRefs = entries.map(() => context.register(context.obj({})))

  outlineRoot.set(PDFName.of('First'), itemRefs[0]!)
  outlineRoot.set(PDFName.of('Last'), itemRefs[itemRefs.length - 1]!)

  entries.forEach(({ title, page }, index) => {
    const item = context.lookup(itemRefs[index]!, PDFDict)
    item.set(PDFName.of('Title'), PDFHexString.fromText(title))
    item.set(PDFName.of('Parent'), outlineRootRef)
    item.set(PDFName.of('Dest'), context.obj([pages[page - 1]!.ref, PDFName.of('Fit')]))
    if (itemRefs[index - 1]) item.set(PDFName.of('Prev'), itemRefs[index - 1]!)
    if (itemRefs[index + 1]) item.set(PDFName.of('Next'), itemRefs[index + 1]!)
  })

  document.catalog.set(PDFName.of('Outlines'), outlineRootRef)
  document.catalog.set(PDFName.of('PageMode'), PDFName.of('UseOutlines'))
  return new Uint8Array(await document.save())
}

export async function addPdfPageNumbers(bytes: ArrayBuffer, labels: PdfPageLabels): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  const font = await document.embedFont(StandardFonts.Helvetica)
  const pages = document.getPages()
  const size = 10

  pages.forEach((page, index) => {
    const rawText = labels.format.replaceAll('{page}', String(index + 1)).replaceAll('{pages}', String(pages.length)).slice(0, 120)
    const text = fitPdfText(rawText, font, size, Math.max(1, page.getWidth() - 60))
    const width = font.widthOfTextAtSize(text, size)
    const pageWidth = page.getWidth()
    const pageHeight = page.getHeight()
    const x = labels.position === 'bottom-right' ? Math.max(24, pageWidth - width - 30) : (pageWidth - width) / 2
    const y = labels.position === 'top-center' ? pageHeight - 28 : 18
    page.drawText(text, { x, y, size, font })
  })

  document.setModificationDate(new Date())
  return new Uint8Array(await document.save())
}

export async function addPdfHeadersFooters(bytes: ArrayBuffer, values: PdfHeaderFooter): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  const font = await document.embedFont(StandardFonts.Helvetica)
  const pages = document.getPages()
  const size = 9

  pages.forEach((page, index) => {
    const width = page.getWidth()
    const height = page.getHeight()
    const tokens = { page: String(index + 1), pages: String(pages.length) }
    const positions = [
      { key: 'headerLeft', y: height - 24, x: 30, right: false, center: false },
      { key: 'headerCenter', y: height - 24, x: 0, right: false, center: true },
      { key: 'headerRight', y: height - 24, x: width - 30, right: true, center: false },
      { key: 'footerLeft', y: 18, x: 30, right: false, center: false },
      { key: 'footerCenter', y: 18, x: 0, right: false, center: true },
      { key: 'footerRight', y: 18, x: width - 30, right: true, center: false },
    ] as const

    for (const position of positions) {
      const rawText = values[position.key]
        .replaceAll('{page}', tokens.page)
        .replaceAll('{pages}', tokens.pages)
        .slice(0, 200)
        .trim()
      const text = fitPdfText(rawText, font, size, Math.max(1, width - 60))
      if (!text) continue

      const textWidth = font.widthOfTextAtSize(text, size)
      const x = position.center ? (width - textWidth) / 2 : position.right ? Math.max(30, position.x - textWidth) : position.x
      page.drawText(text, { x, y: position.y, size, font })
    }
  })

  document.setModificationDate(new Date())
  return new Uint8Array(await document.save())
}

export async function cropPdfPages(bytes: ArrayBuffer, margins: PdfPageMargins): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  const values = Object.values(margins)
  if (values.some((value) => !Number.isFinite(value) || value < 0)) throw new RangeError('Margins must be non-negative.')

  for (const page of document.getPages()) {
    const box = page.getCropBox()
    const width = box.width - margins.left - margins.right
    const height = box.height - margins.top - margins.bottom
    if (width <= 0 || height <= 0) throw new RangeError('Margins remove the entire page.')
    page.setCropBox(box.x + margins.left, box.y + margins.bottom, width, height)
  }
  document.setModificationDate(new Date())
  return new Uint8Array(await document.save())
}

export async function resizePdfPages(bytes: ArrayBuffer, size: PdfPageSize, landscape: boolean): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  const sizes: Record<PdfPageSize, [number, number]> = {
    a4: [595.28, 841.89],
    letter: [612, 792],
    a3: [841.89, 1190.55],
  }
  const [baseWidth, baseHeight] = sizes[size]
  const [targetWidth, targetHeight] = landscape ? [baseHeight, baseWidth] : [baseWidth, baseHeight]

  for (const page of document.getPages()) {
    const scale = Math.min(targetWidth / page.getWidth(), targetHeight / page.getHeight())
    page.scale(scale, scale)
    page.setSize(targetWidth, targetHeight)
  }
  document.setModificationDate(new Date())
  return new Uint8Array(await document.save())
}

export async function createNUpPdf(bytes: ArrayBuffer, pagesPerSheet: 2 | 4 | 6 | 9): Promise<Uint8Array> {
  if (![2, 4, 6, 9].includes(pagesPerSheet)) throw new RangeError('Unsupported pages per sheet.')
  const source = await PDFDocument.load(bytes)
  source.getPages().forEach((page) => {
    if (!page.node.Contents()) page.drawRectangle({ x: 0, y: 0, width: 1, height: 1, opacity: 0 })
  })
  const output = await PDFDocument.create()
  const embedded = await output.embedPdf(source)
  const columns = pagesPerSheet === 2 ? 2 : pagesPerSheet === 4 ? 2 : 3
  const rows = Math.ceil(pagesPerSheet / columns)
  const sheetWidth = 841.89
  const sheetHeight = 595.28
  const margin = 24
  const cellWidth = (sheetWidth - margin * 2) / columns
  const cellHeight = (sheetHeight - margin * 2) / rows

  for (let firstPage = 0; firstPage < embedded.length; firstPage += pagesPerSheet) {
    const sheet = output.addPage([sheetWidth, sheetHeight])
    for (let slot = 0; slot < pagesPerSheet && firstPage + slot < embedded.length; slot++) {
      const page = embedded[firstPage + slot]!
      const scale = Math.min((cellWidth - 8) / page.width, (cellHeight - 8) / page.height)
      const column = slot % columns
      const row = Math.floor(slot / columns)
      const width = page.width * scale
      const height = page.height * scale
      sheet.drawPage(page, {
        x: margin + column * cellWidth + (cellWidth - width) / 2,
        y: sheetHeight - margin - (row + 1) * cellHeight + (cellHeight - height) / 2,
        width,
        height,
      })
    }
  }

  return new Uint8Array(await output.save())
}

export async function addBatesNumbers(bytes: ArrayBuffer, options: BatesOptions): Promise<Uint8Array> {
  const document = await PDFDocument.load(bytes)
  if (!Number.isSafeInteger(options.start) || options.start < 1) throw new RangeError('Bates numbering must start at a positive integer.')
  if (!Number.isInteger(options.digits) || options.digits < 1 || options.digits > 12) throw new RangeError('Bates numbering requires 1 to 12 digits.')
  if (options.prefix.length > 40 || options.start + document.getPageCount() - 1 > Number.MAX_SAFE_INTEGER) {
    throw new RangeError('Bates numbering options exceed supported limits.')
  }
  const font = await document.embedFont(StandardFonts.Helvetica)
  const start = options.start
  const digits = options.digits
  const prefix = options.prefix
  const size = 9

  document.getPages().forEach((page, index) => {
    const rawLabel = `${prefix}${String(start + index).padStart(digits, '0')}`
    const label = fitPdfText(rawLabel, font, size, Math.max(1, page.getWidth() - 60))
    const width = font.widthOfTextAtSize(label, size)
    const pageWidth = page.getWidth()
    const x = Math.max(24, pageWidth - width - 30)
    const y = options.position === 'top-right' ? page.getHeight() - 28 : 18
    page.drawText(label, { x, y, size, font })
  })

  document.setModificationDate(new Date())
  return new Uint8Array(await document.save())
}

export function readPdfMetadata(document: PDFDocument): PdfMetadata {
  return {
    title: document.getTitle() ?? '',
    author: document.getAuthor() ?? '',
    subject: document.getSubject() ?? '',
    keywords: document.getKeywords() ?? '',
    creator: document.getCreator() ?? '',
  }
}
