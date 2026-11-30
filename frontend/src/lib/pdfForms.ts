import type { PDFDocumentProxy } from 'pdfjs-dist'
import {
  degrees, PDFCheckBox, PDFDocument, PDFDropdown, PDFName, PDFOptionList, PDFRadioGroup, PDFString, PDFTextField,
  rgb, StandardFonts, type PDFField, type PDFPage, type PDFWidgetAnnotation,
} from 'pdf-lib'

/** Rectangle in PDF points, in the page orientation the user sees (origin top-left, y down). */
export interface DisplayRect {
  x: number
  y: number
  w: number
  h: number
}

export type FieldKind = 'text' | 'multiline' | 'checkbox' | 'radio' | 'dropdown' | 'list' | 'other'
export type FieldValue = string | boolean | string[]

export interface ExistingField {
  name: string
  kind: FieldKind
  readOnly: boolean
  required: boolean
  options: string[]
  widgets: { page: number; rect: DisplayRect; option?: string }[]
}

export type NewFieldKind = 'text' | 'multiline' | 'checkbox' | 'radio' | 'dropdown' | 'date' | 'link'

export interface NewField {
  id: number
  kind: NewFieldKind
  page: number
  rect: DisplayRect
  name: string
  required: boolean
  fontSize: number
  options: string
  defaultValue: string
  radioValue: string
  url: string
  targetPage: number | null
}

export const DEFAULT_SIZES: Record<NewFieldKind, { w: number; h: number }> = {
  text: { w: 160, h: 22 },
  multiline: { w: 240, h: 64 },
  checkbox: { w: 14, h: 14 },
  radio: { w: 14, h: 14 },
  dropdown: { w: 150, h: 22 },
  date: { w: 100, h: 22 },
  link: { w: 120, h: 18 },
}

function kindOf(field: PDFField): FieldKind {
  if (field instanceof PDFTextField) return field.isMultiline() ? 'multiline' : 'text'
  if (field instanceof PDFCheckBox) return 'checkbox'
  if (field instanceof PDFRadioGroup) return 'radio'
  if (field instanceof PDFDropdown) return 'dropdown'
  if (field instanceof PDFOptionList) return 'list'
  return 'other'
}

/** Index of the page holding a widget (by its /P entry, or by searching the pages' /Annots). */
function pageIndexOf(doc: PDFDocument, widget: PDFWidgetAnnotation): number {
  const pages = doc.getPages()
  const parent = widget.P()
  if (parent) {
    const index = pages.findIndex((p) => p.ref.toString() === parent.toString())
    if (index >= 0) return index
  }
  for (let i = 0; i < pages.length; i++) {
    const annots = pages[i]!.node.Annots()
    if (annots?.asArray().some((ref) => doc.context.lookup(ref) === widget.dict)) return i
  }
  return -1
}

/** Converts a rectangle from PDF user space to the displayed page (rotation and crop box included). */
async function toDisplay(pdf: PDFDocumentProxy, pageIndex: number, r: { x: number; y: number; width: number; height: number }): Promise<DisplayRect> {
  const viewport = (await pdf.getPage(pageIndex + 1)).getViewport({ scale: 1 })
  const [x1, y1] = viewport.convertToViewportPoint(r.x, r.y) as [number, number]
  const [x2, y2] = viewport.convertToViewportPoint(r.x + r.width, r.y + r.height) as [number, number]
  return { x: Math.min(x1, x2), y: Math.min(y1, y2), w: Math.abs(x2 - x1), h: Math.abs(y2 - y1) }
}

/** Converts a displayed rectangle back to PDF user space. */
async function toPdf(pdf: PDFDocumentProxy, pageIndex: number, r: DisplayRect) {
  const viewport = (await pdf.getPage(pageIndex + 1)).getViewport({ scale: 1 })
  const [ax, ay] = viewport.convertToPdfPoint(r.x, r.y) as [number, number]
  const [bx, by] = viewport.convertToPdfPoint(r.x + r.w, r.y + r.h) as [number, number]
  return { x: Math.min(ax, bx), y: Math.min(ay, by), width: Math.abs(bx - ax), height: Math.abs(by - ay) }
}

export async function readFields(bytes: ArrayBuffer, pdf: PDFDocumentProxy): Promise<{ fields: ExistingField[]; values: Record<string, FieldValue> }> {
  const doc = await PDFDocument.load(bytes)
  const fields: ExistingField[] = []
  const values: Record<string, FieldValue> = {}

  for (const field of doc.getForm().getFields()) {
    const kind = kindOf(field)
    const name = field.getName()
    const options = field instanceof PDFRadioGroup || field instanceof PDFDropdown || field instanceof PDFOptionList ? field.getOptions() : []
    const widgets: ExistingField['widgets'] = []
    const raw = field.acroField.getWidgets()
    for (let i = 0; i < raw.length; i++) {
      const page = pageIndexOf(doc, raw[i]!)
      if (page < 0) continue
      widgets.push({ page, rect: await toDisplay(pdf, page, raw[i]!.getRectangle()), option: kind === 'radio' ? options[i] : undefined })
    }
    fields.push({ name, kind, readOnly: field.isReadOnly(), required: field.isRequired(), options, widgets })

    if (field instanceof PDFTextField) values[name] = field.getText() ?? ''
    else if (field instanceof PDFCheckBox) values[name] = field.isChecked()
    else if (field instanceof PDFRadioGroup) values[name] = field.getSelected() ?? ''
    else if (field instanceof PDFDropdown) values[name] = field.getSelected()[0] ?? ''
    else if (field instanceof PDFOptionList) values[name] = field.getSelected()
  }
  return { fields, values }
}

export interface BuildResult {
  bytes: Uint8Array
  fields: number
  links: number
}

/**
 * Applies the user's work to a fresh copy of the document: values of existing fields, new fields,
 * links, and optional flattening. Throws Error(message key) on invalid input.
 */
export async function buildFormPdf(
  bytes: ArrayBuffer,
  pdf: PDFDocumentProxy,
  values: Record<string, FieldValue>,
  newFields: NewField[],
  flatten: boolean,
): Promise<BuildResult> {
  const doc = await PDFDocument.load(bytes)
  const form = doc.getForm()
  const font = await doc.embedFont(StandardFonts.Helvetica)

  for (const field of form.getFields()) {
    const value = values[field.getName()]
    if (value === undefined || field.isReadOnly()) continue
    if (field instanceof PDFTextField) field.setText(String(value) || undefined)
    else if (field instanceof PDFCheckBox) (value ? field.check() : field.uncheck())
    else if (field instanceof PDFRadioGroup) (value ? field.select(String(value)) : field.clear())
    else if (field instanceof PDFDropdown) (value ? field.select(String(value)) : field.clear())
    else if (field instanceof PDFOptionList && Array.isArray(value)) (value.length ? field.select(value) : field.clear())
  }

  const radios = new Map<string, PDFRadioGroup>()
  let links = 0
  let created = 0
  for (const spec of newFields) {
    const page: PDFPage = doc.getPage(spec.page)
    const rect = await toPdf(pdf, spec.page, spec.rect)
    const rotate = degrees(page.getRotation().angle)
    const look = { ...rect, font, rotate, borderColor: rgb(0.55, 0.6, 0.7), borderWidth: 1, backgroundColor: rgb(1, 1, 1) }

    if (spec.kind === 'link') {
      const action = spec.targetPage !== null
        ? { S: 'GoTo', D: [doc.getPage(spec.targetPage).ref, PDFName.of('Fit')] }
        : { S: 'URI', URI: PDFString.of(spec.url) }
      const annot = doc.context.obj({
        Type: 'Annot', Subtype: 'Link',
        Rect: [rect.x, rect.y, rect.x + rect.width, rect.y + rect.height],
        Border: [0, 0, 0],
        A: { Type: 'Action', ...action },
      })
      page.node.addAnnot(doc.context.register(annot))
      links++
      continue
    }

    if (spec.kind === 'text' || spec.kind === 'multiline' || spec.kind === 'date') {
      const field = form.createTextField(spec.name)
      if (spec.kind === 'multiline') field.enableMultiline()
      field.addToPage(page, look)
      field.setFontSize(spec.fontSize)
      if (spec.defaultValue) field.setText(spec.defaultValue)
      if (spec.required) field.enableRequired()
    } else if (spec.kind === 'checkbox') {
      const field = form.createCheckBox(spec.name)
      field.addToPage(page, { ...look, font: undefined })
      if (spec.defaultValue === 'true') field.check()
      if (spec.required) field.enableRequired()
    } else if (spec.kind === 'radio') {
      let group = radios.get(spec.name)
      if (!group) {
        group = form.createRadioGroup(spec.name)
        radios.set(spec.name, group)
      }
      group.addOptionToPage(spec.radioValue || `option${group.getOptions().length + 1}`, page, { ...look, font: undefined })
      if (spec.required) group.enableRequired()
    } else if (spec.kind === 'dropdown') {
      const field = form.createDropdown(spec.name)
      field.addOptions(spec.options.split(',').map((o) => o.trim()).filter(Boolean))
      field.addToPage(page, look)
      field.setFontSize(spec.fontSize)
      if (spec.defaultValue) field.select(spec.defaultValue)
      if (spec.required) field.enableRequired()
    }
    created++
  }

  form.updateFieldAppearances(font)
  if (flatten) form.flatten()

  return { bytes: await doc.save(), fields: created, links }
}

/** Field names must be unique in a PDF form (radio options share their group's name). */
export function duplicateNames(existing: ExistingField[], newFields: NewField[]): string[] {
  const seen = new Map<string, string>()
  const duplicates = new Set<string>()
  for (const field of existing) seen.set(field.name, 'existing')
  for (const field of newFields) {
    if (field.kind === 'link') continue
    const owner = field.kind === 'radio' ? `radio:${field.name}` : `field:${field.id}`
    const previous = seen.get(field.name)
    if (previous && previous !== owner) duplicates.add(field.name)
    else seen.set(field.name, owner)
  }
  return [...duplicates]
}
