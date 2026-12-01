import { describe, expect, it } from 'vitest'
import { PDFDict, PDFDocument, PDFHexString, PDFName } from 'pdf-lib'
import {
  addPdfHeadersFooters,
  addPdfPageNumbers,
  addBatesNumbers,
  createPdfBookmarks,
  createNUpPdf,
  cropPdfPages,
  removePdfAnnotations,
  resizePdfPages,
  updatePdfMetadata,
} from './pdfDocumentTools'

async function createSourcePdf(): Promise<ArrayBuffer> {
  const document = await PDFDocument.create()
  document.addPage()
  document.addPage()
  const bytes = await document.save()
  const buffer = new ArrayBuffer(bytes.length)
  new Uint8Array(buffer).set(bytes)
  return buffer
}

function toArrayBuffer(bytes: Uint8Array): ArrayBuffer {
  const buffer = new ArrayBuffer(bytes.length)
  new Uint8Array(buffer).set(bytes)
  return buffer
}

describe('PDF document tools', () => {
  it('removes only annotations in the selected categories', async () => {
    const source = await PDFDocument.load(await createSourcePdf())
    const page = source.getPage(0)
    const textRef = source.context.register(source.context.obj({ Type: 'Annot', Subtype: 'Text' }))
    const linkRef = source.context.register(source.context.obj({ Type: 'Annot', Subtype: 'Link' }))
    page.node.addAnnot(textRef)
    page.node.addAnnot(linkRef)

    const { bytes, removed } = await removePdfAnnotations(toArrayBuffer(await source.save()), ['comments'])
    const result = await PDFDocument.load(bytes)
    const annotations = result.getPage(0).node.Annots()

    expect(removed).toBe(1)
    expect(annotations?.size()).toBe(1)
    const remaining = annotations?.get(0)
    expect(remaining).toBeDefined()
    if (remaining) {
      expect(result.context.lookup(remaining, PDFDict).lookup(PDFName.of('Subtype'), PDFName).decodeText()).toBe('Link')
    }
  })

  it('updates metadata fields in the saved document', async () => {
    const output = await updatePdfMetadata(await createSourcePdf(), {
      title: '  Report  ',
      author: 'A. User',
      subject: '',
      keywords: 'finance, 2026,,',
      creator: 'Advanced PDF',
    })
    const result = await PDFDocument.load(output)

    expect(result.getTitle()).toBe('Report')
    expect(result.getAuthor()).toBe('A. User')
    expect(result.getKeywords()).toContain('finance')
    expect(result.getCreator()).toBe('Advanced PDF')
  })

  it('creates linked bookmarks targeting the requested pages', async () => {
    const output = await createPdfBookmarks(await createSourcePdf(), [
      { title: 'Introduction', page: 1 },
      { title: 'Conclusion', page: 2 },
    ])
    const result = await PDFDocument.load(output)
    const outlineRef = result.catalog.lookup(PDFName.of('Outlines'))
    const outline = result.context.lookup(outlineRef, PDFDict)
    const firstRef = outline.lookup(PDFName.of('First'))
    const first = result.context.lookup(firstRef, PDFDict)
    const title = first.lookup(PDFName.of('Title'), PDFHexString).decodeText()

    expect(title).toBe('Introduction')
    expect(outline.lookup(PDFName.of('Count'))?.toString()).toBe('2')
    expect(result.catalog.lookup(PDFName.of('PageMode'), PDFName).decodeText()).toBe('UseOutlines')
  })

  it('adds page labels and header/footer content without changing the page count', async () => {
    const source = await createSourcePdf()
    const numbered = await addPdfPageNumbers(source, { format: 'Page {page} / {pages}', position: 'bottom-center' })
    const decorated = await addPdfHeadersFooters(toArrayBuffer(numbered), {
      headerLeft: 'Report',
      headerCenter: '',
      headerRight: '',
      footerLeft: '',
      footerCenter: '{page}/{pages}',
      footerRight: '',
    })
    const result = await PDFDocument.load(decorated)

    expect(result.getPageCount()).toBe(2)
    expect(result.getPage(0).node.Contents()).toBeDefined()
    expect(result.getPage(1).node.Contents()).toBeDefined()
  })

  it('crops pages using margins and rejects margins that erase a page', async () => {
    const source = await createSourcePdf()
    const original = await PDFDocument.load(source)
    const originalBox = original.getPage(0).getCropBox()
    const cropped = await cropPdfPages(source, { top: 72, right: 36, bottom: 72, left: 36 })
    const result = await PDFDocument.load(cropped)
    expect(result.getPage(0).getCropBox()).toMatchObject({
      x: originalBox.x + 36,
      y: originalBox.y + 72,
      width: originalBox.width - 36 - 36,
      height: originalBox.height - 72 - 72,
    })

    await expect(cropPdfPages(await createSourcePdf(), { top: 500, right: 0, bottom: 500, left: 0 })).rejects.toThrow(RangeError)
  })

  it('resizes while preserving the page count and creates N-up sheets', async () => {
    const resized = await resizePdfPages(await createSourcePdf(), 'a4', false)
    const resizedDoc = await PDFDocument.load(resized)
    expect(resizedDoc.getPage(0).getSize()).toMatchObject({ width: 595.28, height: 841.89 })

    const nUp = await createNUpPdf(await createSourcePdf(), 2)
    const nUpDoc = await PDFDocument.load(nUp)
    expect(nUpDoc.getPageCount()).toBe(1)
    expect(nUpDoc.getPage(0).getSize()).toMatchObject({ width: 841.89, height: 595.28 })
  })

  it('adds Bates labels as page content', async () => {
    const output = await addBatesNumbers(await createSourcePdf(), {
      prefix: 'ACME-',
      start: 17,
      digits: 6,
      position: 'bottom-right',
    })
    const result = await PDFDocument.load(output)
    expect(result.getPage(0).node.Contents()).toBeDefined()
    expect(result.getPage(1).node.Contents()).toBeDefined()
    await expect(addBatesNumbers(await createSourcePdf(), {
      prefix: '',
      start: 1,
      digits: 13,
      position: 'bottom-right',
    })).rejects.toThrow(RangeError)
  })
})
