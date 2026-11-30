import type { FabricImage, FabricObject, Line, Path, Textbox } from 'fabric'
import { util } from 'fabric'
import {
  BlendMode, concatTransformationMatrix, LineCapStyle, PDFDocument, type PDFFont, type PDFPage,
  popGraphicsState, pushGraphicsState, rgb, StandardFonts,
} from 'pdf-lib'

/**
 * Converts the editor's Fabric.js objects into an "overlay" PDF: one page per document page, same
 * displayed size, everything as real vectors (text stays selectable). The server stamps it on the
 * original with `qpdf --overlay`.
 *
 * Coordinates: editor objects live in PDF points with the origin at the top-left of the page as
 * displayed (y down). Every object is drawn in its own local space (centred, y down) under the
 * transformation [1 0 0 -1 0 H] × objectMatrix, so rotation, scaling and skew match the editor exactly.
 */

export interface OverlayPage {
  width: number
  height: number
  objects: FabricObject[]
}

export interface OverlayResult {
  bytes: Uint8Array
  objectCount: number
  /** Characters that the standard PDF fonts cannot encode (they were replaced by "?"). */
  unsupportedCharacters: string[]
}

type Matrix = [number, number, number, number, number, number]
const FLIP: Matrix = [1, 0, 0, -1, 0, 0]

type FontKey = 'helvetica' | 'times' | 'courier'
const FONT_FILES: Record<FontKey, [StandardFonts, StandardFonts, StandardFonts, StandardFonts]> = {
  helvetica: [StandardFonts.Helvetica, StandardFonts.HelveticaBold, StandardFonts.HelveticaOblique, StandardFonts.HelveticaBoldOblique],
  times: [StandardFonts.TimesRoman, StandardFonts.TimesRomanBold, StandardFonts.TimesRomanItalic, StandardFonts.TimesRomanBoldItalic],
  courier: [StandardFonts.Courier, StandardFonts.CourierBold, StandardFonts.CourierOblique, StandardFonts.CourierBoldOblique],
}

export function fontKey(cssFamily: string): FontKey {
  const family = cssFamily.toLowerCase()
  if (family.includes('times') || family.includes('serif') && !family.includes('sans')) return 'times'
  if (family.includes('courier') || family.includes('mono')) return 'courier'
  return 'helvetica'
}

function color(value: unknown) {
  if (typeof value !== 'string' || !value || value === 'transparent') return undefined
  const hex = value.trim().replace('#', '')
  if (/^[0-9a-f]{3}$/i.test(hex)) {
    return rgb(...([0, 1, 2].map((i) => parseInt(hex[i]! + hex[i]!, 16) / 255) as [number, number, number]))
  }
  if (/^[0-9a-f]{6}/i.test(hex)) {
    return rgb(...([0, 2, 4].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255) as [number, number, number]))
  }
  const m = /rgba?\(([^)]+)\)/.exec(value)
  if (m) {
    const [r, g, b] = m[1]!.split(',').map((n) => Number.parseFloat(n))
    return rgb((r ?? 0) / 255, (g ?? 0) / 255, (b ?? 0) / 255)
  }
  return undefined
}

class FontCache {
  private fonts = new Map<string, PDFFont>()
  private supported = new Map<string, boolean>()
  readonly unsupported = new Set<string>()

  private readonly doc: PDFDocument

  constructor(doc: PDFDocument) {
    this.doc = doc
  }

  async get(cssFamily: string, bold: boolean, italic: boolean): Promise<PDFFont> {
    const file = FONT_FILES[fontKey(cssFamily)][(bold ? 1 : 0) + (italic ? 2 : 0)]
    let font = this.fonts.get(file)
    if (!font) {
      font = await this.doc.embedFont(file)
      this.fonts.set(file, font)
    }
    return font
  }

  /** Standard fonts use WinAnsi (Western European); other characters are replaced. */
  sanitize(font: PDFFont, text: string): string {
    let out = ''
    for (const char of text) {
      const key = `${font.name}:${char}`
      let ok = this.supported.get(key)
      if (ok === undefined) {
        try {
          font.encodeText(char)
          ok = true
        } catch {
          ok = false
        }
        this.supported.set(key, ok)
      }
      if (ok) out += char
      else {
        out += '?'
        this.unsupported.add(char)
      }
    }
    return out
  }
}

function withMatrix(page: PDFPage, matrix: Matrix, draw: () => void) {
  page.pushOperators(pushGraphicsState(), concatTransformationMatrix(...matrix))
  draw()
  page.pushOperators(popGraphicsState())
}

async function drawObject(page: PDFPage, doc: PDFDocument, fonts: FontCache, object: FabricObject, pageHeight: number) {
  const objectMatrix = object.calcTransformMatrix() as Matrix
  const matrix = util.multiplyTransformMatrices([1, 0, 0, -1, 0, pageHeight], objectMatrix) as Matrix
  const opacity = object.opacity ?? 1
  const kind = (object as FabricObject & { kind?: string }).kind
  const blendMode = kind === 'highlight' ? BlendMode.Multiply : undefined
  const stroke = color(object.stroke)
  const strokeWidth = stroke ? object.strokeWidth ?? 0 : 0
  const fill = color(object.fill)
  const w = object.width ?? 0
  const h = object.height ?? 0

  switch (object.type) {
    case 'rect':
      withMatrix(page, matrix, () =>
        page.drawRectangle({
          x: -w / 2, y: -h / 2, width: w, height: h,
          color: fill, opacity, borderColor: stroke, borderWidth: strokeWidth, borderOpacity: opacity, blendMode,
        }),
      )
      break

    case 'ellipse': {
      const e = object as FabricObject & { rx: number; ry: number }
      withMatrix(page, matrix, () =>
        page.drawEllipse({ x: 0, y: 0, xScale: e.rx, yScale: e.ry, color: fill, opacity, borderColor: stroke, borderWidth: strokeWidth, borderOpacity: opacity }),
      )
      break
    }

    case 'line': {
      const p = (object as Line).calcLinePoints()
      if (!stroke) break
      withMatrix(page, matrix, () =>
        page.drawLine({ start: { x: p.x1, y: p.y1 }, end: { x: p.x2, y: p.y2 }, thickness: strokeWidth, color: stroke, opacity, lineCap: LineCapStyle.Round }),
      )
      break
    }

    case 'path': {
      const path = object as Path
      const d = (path.path as unknown as (string | number)[][]).map((cmd) => cmd.join(' ')).join(' ')
      const offset = path.pathOffset
      withMatrix(page, util.multiplyTransformMatrices(matrix, FLIP) as Matrix, () =>
        page.drawSvgPath(d, {
          x: -offset.x, y: offset.y,
          color: fill, opacity,
          borderColor: stroke, borderWidth: strokeWidth, borderOpacity: opacity, borderLineCap: LineCapStyle.Round,
        }),
      )
      break
    }

    case 'textbox':
    case 'i-text':
    case 'text': {
      const text = object as Textbox
      const fontSize = text.fontSize ?? 16
      const font = await fonts.get(text.fontFamily ?? 'Helvetica', String(text.fontWeight) === 'bold' || Number(text.fontWeight) >= 600, text.fontStyle === 'italic')
      const textColor = color(text.fill) ?? rgb(0, 0, 0)
      const background = color(text.backgroundColor)
      const lineImpl = fontSize * (text as unknown as { _fontSizeMult: number })._fontSizeMult

      withMatrix(page, matrix, () => {
        if (background) page.drawRectangle({ x: -w / 2, y: -h / 2, width: w, height: h, color: background, opacity })
      })
      withMatrix(page, util.multiplyTransformMatrices(matrix, FLIP) as Matrix, () => {
        let top = -h / 2
        text.textLines.forEach((rawLine, i) => {
          const line = fonts.sanitize(font, rawLine)
          const baseline = top + lineImpl * (1 - 0.222)
          const lineWidth = font.widthOfTextAtSize(line, fontSize)
          const align = text.textAlign ?? 'left'
          const x = align === 'center' ? -lineWidth / 2 : align === 'right' ? w / 2 - lineWidth : -w / 2
          if (line.trim()) page.drawText(line, { x, y: -baseline, size: fontSize, font, color: textColor, opacity })
          if (text.underline && line.trim()) {
            page.drawLine({ start: { x, y: -baseline - fontSize * 0.12 }, end: { x: x + lineWidth, y: -baseline - fontSize * 0.12 }, thickness: Math.max(0.5, fontSize / 15), color: textColor, opacity })
          }
          if (text.linethrough && line.trim()) {
            page.drawLine({ start: { x, y: -baseline + fontSize * 0.3 }, end: { x: x + lineWidth, y: -baseline + fontSize * 0.3 }, thickness: Math.max(0.5, fontSize / 15), color: textColor, opacity })
          }
          top += text.getHeightOfLine(i)
        })
      })
      break
    }

    case 'image': {
      const image = object as FabricImage
      const src = image.getSrc()
      const bytes = await fetch(src).then((r) => r.arrayBuffer())
      const embedded = src.startsWith('data:image/png') || src.endsWith('.png') ? await doc.embedPng(bytes) : await doc.embedJpg(bytes)
      withMatrix(page, util.multiplyTransformMatrices(matrix, FLIP) as Matrix, () =>
        page.drawImage(embedded, { x: -w / 2, y: -h / 2, width: w, height: h, opacity }),
      )
      break
    }

    case 'group': {
      for (const child of (object as unknown as { getObjects(): FabricObject[] }).getObjects()) {
        await drawObject(page, doc, fonts, child, pageHeight)
      }
      break
    }
  }
}

export async function buildOverlay(pages: OverlayPage[]): Promise<OverlayResult> {
  const doc = await PDFDocument.create()
  doc.setProducer('Advanced PDF')
  const fonts = new FontCache(doc)
  let objectCount = 0

  for (const source of pages) {
    const page = doc.addPage([source.width, source.height])
    for (const object of source.objects) {
      if (object.visible === false) continue
      await drawObject(page, doc, fonts, object, source.height)
      objectCount++
    }
  }

  return { bytes: await doc.save(), objectCount, unsupportedCharacters: [...fonts.unsupported] }
}
