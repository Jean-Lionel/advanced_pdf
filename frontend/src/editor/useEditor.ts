import { reactive, shallowReactive } from 'vue'
import {
  ActiveSelection, Canvas, Ellipse, FabricImage, type FabricObject, Line, Path, PencilBrush, Rect, Textbox, util,
  type TPointerEventInfo,
} from 'fabric'
import type { OverlayPage } from '@/lib/overlayExport'

export type ToolId =
  | 'select' | 'edit-text' | 'text' | 'note' | 'highlight' | 'underline' | 'strike'
  | 'whiteout' | 'rect' | 'ellipse' | 'line' | 'arrow' | 'draw' | 'image' | 'signature'

export type FontFamily = 'Helvetica' | 'Times' | 'Courier'

export interface EditorStyle {
  color: string
  fill: string
  highlight: string
  strokeWidth: number
  fontSize: number
  fontFamily: FontFamily
  opacity: number
}

/** Editable properties of the current selection (null values = mixed or not applicable). */
export interface SelectionInfo {
  count: number
  kind: string
  isText: boolean
  hasFill: boolean
  hasStroke: boolean
  color: string
  fill: string
  strokeWidth: number
  opacity: number
  fontFamily: FontFamily
  fontSize: number
  bold: boolean
  italic: boolean
  underline: boolean
  align: string
  left: number
  top: number
  width: number
  height: number
  angle: number
}

export interface PageSize {
  width: number
  height: number
}

/** Serialized editor work (autosave draft). Object coordinates are PDF points. */
export interface EditorState {
  version: 1
  pages: { objects: Record<string, unknown>[] }[]
}

type Kinded = FabricObject & { kind?: string }

const CSS_FONTS: Record<FontFamily, string> = {
  Helvetica: 'Helvetica, Arial, sans-serif',
  Times: '"Times New Roman", Times, serif',
  Courier: '"Courier New", Courier, monospace',
}

export function fontFamilyOf(css: string | undefined): FontFamily {
  const value = (css ?? '').toLowerCase()
  if (value.includes('times')) return 'Times'
  if (value.includes('courier')) return 'Courier'
  return 'Helvetica'
}

const SELECTION_STYLE = {
  transparentCorners: false,
  cornerColor: '#ffffff',
  cornerStrokeColor: '#2453F0',
  borderColor: '#3B6CFF',
  cornerSize: 9,
  cornerStyle: 'circle' as const,
  padding: 2,
  borderScaleFactor: 1.5,
}

const DRAG_TOOLS: ToolId[] = ['highlight', 'underline', 'strike', 'whiteout', 'rect', 'ellipse', 'line', 'arrow']
const HISTORY_LIMIT = 40

function arrowPath(x1: number, y1: number, x2: number, y2: number, size: number): string {
  const angle = Math.atan2(y2 - y1, x2 - x1)
  const head = Math.max(8, size * 4)
  const a1 = angle + Math.PI - Math.PI / 7
  const a2 = angle + Math.PI + Math.PI / 7
  return `M ${x1} ${y1} L ${x2} ${y2} M ${x2 + head * Math.cos(a1)} ${y2 + head * Math.sin(a1)} L ${x2} ${y2} L ${x2 + head * Math.cos(a2)} ${y2 + head * Math.sin(a2)}`
}

/**
 * The PDF editor: one Fabric.js canvas per page, layered over the PDF.js rendering.
 * Objects are stored in PDF points (the canvas zoom maps them to pixels).
 */
export function createEditor() {
  const canvases = new Map<number, Canvas>()
  const sizes = new Map<number, PageSize>()

  const state = reactive({
    tool: 'select' as ToolId,
    style: {
      color: '#1F2937',
      fill: 'transparent',
      highlight: '#FFE14D',
      strokeWidth: 2,
      fontSize: 14,
      fontFamily: 'Helvetica',
      opacity: 1,
    } as EditorStyle,
    scale: 1,
    currentPage: 0,
    activePage: null as number | null,
    selection: null as SelectionInfo | null,
    canUndo: false,
    canRedo: false,
    revision: 0,
    objectCount: 0,
  })
  const listeners = shallowReactive({ onChange: null as null | (() => void) })

  // ---------------------------------------------------------------- history
  let past: string[] = []
  let future: string[] = []
  let current = ''
  let restoring = false
  let historyTimer: ReturnType<typeof setTimeout> | undefined

  function snapshot(): string {
    return JSON.stringify(serialize())
  }

  function recordNow() {
    if (restoring) return
    const next = snapshot()
    if (next === current) return
    past.push(current)
    if (past.length > HISTORY_LIMIT) past.shift()
    future = []
    current = next
    afterChange()
  }

  function record() {
    clearTimeout(historyTimer)
    historyTimer = setTimeout(recordNow, 150)
  }

  function afterChange() {
    state.canUndo = past.length > 0
    state.canRedo = future.length > 0
    state.objectCount = [...canvases.values()].reduce((n, c) => n + c.getObjects().length, 0)
    state.revision++
    listeners.onChange?.()
  }

  async function restore(json: string) {
    restoring = true
    try {
      await load(JSON.parse(json) as EditorState, false)
      current = json
    } finally {
      restoring = false
    }
    afterChange()
  }

  async function undo() {
    clearTimeout(historyTimer)
    recordNow()
    const previous = past.pop()
    if (previous === undefined) return
    future.push(current)
    await restore(previous)
  }

  async function redo() {
    const next = future.pop()
    if (next === undefined) return
    past.push(current)
    await restore(next)
  }

  function resetHistory() {
    past = []
    future = []
    current = snapshot()
    afterChange()
  }

  // ---------------------------------------------------------------- selection info
  function activeCanvas(): Canvas | null {
    return state.activePage !== null ? canvases.get(state.activePage) ?? null : null
  }

  function activeObjects(): Kinded[] {
    return (activeCanvas()?.getActiveObjects() ?? []) as Kinded[]
  }

  function refreshSelection() {
    const canvas = activeCanvas()
    const objects = activeObjects()
    const active = canvas?.getActiveObject() as Kinded | undefined
    if (!canvas || !active || !objects.length) {
      state.selection = null
      return
    }
    const first = objects[0]!
    const isText = objects.every((o) => o instanceof Textbox)
    const rect = active.getBoundingRect()
    state.selection = {
      count: objects.length,
      kind: objects.length === 1 ? first.kind ?? first.type : 'multiple',
      isText,
      hasFill: objects.some((o) => o instanceof Rect || o instanceof Ellipse),
      hasStroke: objects.some((o) => !(o instanceof Textbox) && !(o instanceof FabricImage)),
      color: String((first instanceof Textbox ? first.fill : first.stroke) ?? state.style.color),
      fill: String(first.fill ?? 'transparent'),
      strokeWidth: first.strokeWidth ?? 0,
      opacity: active.opacity ?? 1,
      fontFamily: first instanceof Textbox ? fontFamilyOf(first.fontFamily) : state.style.fontFamily,
      fontSize: first instanceof Textbox ? Math.round((first.fontSize ?? 14) * (first.scaleY ?? 1) * 10) / 10 : state.style.fontSize,
      bold: first instanceof Textbox && String(first.fontWeight) === 'bold',
      italic: first instanceof Textbox && first.fontStyle === 'italic',
      underline: first instanceof Textbox && !!first.underline,
      align: first instanceof Textbox ? first.textAlign ?? 'left' : 'left',
      left: Math.round(rect.left),
      top: Math.round(rect.top),
      width: Math.round(rect.width),
      height: Math.round(rect.height),
      angle: Math.round(active.angle ?? 0),
    }
  }

  // ---------------------------------------------------------------- object factories
  function decorate<T extends FabricObject>(object: T, kind: string): T {
    object.set({ ...SELECTION_STYLE, originX: 'left', originY: 'top' })
    ;(object as Kinded).kind = kind
    if (kind === 'highlight') object.set({ globalCompositeOperation: 'multiply' })
    return object
  }

  function textbox(kind: 'text' | 'note', x: number, y: number, content: string, overrides: Partial<Textbox> = {}): Textbox {
    const note = kind === 'note'
    return decorate(
      new Textbox(content, {
        left: x,
        top: y,
        width: note ? 170 : 220,
        fontSize: note ? 11 : state.style.fontSize,
        fontFamily: CSS_FONTS[note ? 'Helvetica' : state.style.fontFamily],
        fill: note ? '#1F2937' : state.style.color,
        backgroundColor: note ? '#FFF4A3' : '',
        opacity: state.style.opacity,
        lineHeight: 1.2,
        splitByGrapheme: false,
        ...overrides,
      }),
      kind,
    )
  }

  function dragShape(tool: ToolId, x: number, y: number): FabricObject {
    const { color, fill, strokeWidth, opacity, highlight } = state.style
    switch (tool) {
      case 'highlight':
        return decorate(new Rect({ left: x, top: y, width: 1, height: 1, fill: highlight, opacity: 0.45, strokeWidth: 0 }), 'highlight')
      case 'whiteout':
        return decorate(new Rect({ left: x, top: y, width: 1, height: 1, fill: '#FFFFFF', strokeWidth: 0 }), 'whiteout')
      case 'rect':
        return decorate(new Rect({ left: x, top: y, width: 1, height: 1, fill, stroke: color, strokeWidth, opacity, strokeUniform: true }), 'rect')
      case 'ellipse':
        return decorate(new Ellipse({ left: x, top: y, rx: 1, ry: 1, fill, stroke: color, strokeWidth, opacity, strokeUniform: true }), 'ellipse')
      case 'underline':
      case 'strike':
        return decorate(new Line([x, y, x + 1, y], { stroke: tool === 'strike' ? '#E5484D' : color, strokeWidth: Math.max(1, strokeWidth * 0.75), opacity, strokeLineCap: 'round' }), tool)
      case 'line':
        return decorate(new Line([x, y, x + 1, y + 1], { stroke: color, strokeWidth, opacity, strokeLineCap: 'round' }), 'line')
      default:
        return decorate(new Path(arrowPath(x, y, x + 1, y + 1, strokeWidth), { stroke: color, strokeWidth, fill: '', opacity, strokeLineCap: 'round', strokeLineJoin: 'round' }), 'arrow')
    }
  }

  // ---------------------------------------------------------------- canvases
  function applyToolMode(canvas: Canvas) {
    const select = state.tool === 'select'
    canvas.isDrawingMode = state.tool === 'draw'
    canvas.selection = select
    canvas.skipTargetFind = !select
    canvas.defaultCursor = select ? 'default' : state.tool === 'edit-text' ? 'text' : 'crosshair'
    canvas.hoverCursor = select ? 'move' : canvas.defaultCursor
    if (canvas.isDrawingMode) {
      const brush = new PencilBrush(canvas)
      brush.color = state.style.color
      brush.width = Math.max(1, state.style.strokeWidth)
      canvas.freeDrawingBrush = brush
    }
  }

  function register(page: number, element: HTMLCanvasElement, size: PageSize): Canvas {
    unregister(page)
    sizes.set(page, size)
    const canvas = new Canvas(element, {
      width: size.width * state.scale,
      height: size.height * state.scale,
      preserveObjectStacking: true,
      selectionColor: 'rgba(59,108,255,0.08)',
      selectionBorderColor: '#3B6CFF',
      selectionLineWidth: 1,
      enablePointerEvents: true,
    })
    canvas.setZoom(state.scale)
    canvases.set(page, canvas)
    applyToolMode(canvas)

    let drawing: { object: FabricObject; x: number; y: number } | null = null

    canvas.on('mouse:down', (event: TPointerEventInfo) => {
      setActivePage(page)
      state.currentPage = page
      const { x, y } = event.scenePoint
      const tool = state.tool
      if (tool === 'text' || tool === 'note') {
        const box = textbox(tool, x, y, tool === 'note' ? 'Note' : 'Texte')
        canvas.add(box)
        canvas.setActiveObject(box)
        box.enterEditing()
        box.selectAll()
        setTool('select')
        record()
      } else if (DRAG_TOOLS.includes(tool)) {
        const object = dragShape(tool, x, y)
        canvas.add(object)
        drawing = { object, x, y }
      }
    })

    canvas.on('mouse:move', (event: TPointerEventInfo) => {
      if (!drawing) return
      const { x, y } = event.scenePoint
      const { object, x: x0, y: y0 } = drawing
      if (object instanceof Rect) {
        object.set({ left: Math.min(x0, x), top: Math.min(y0, y), width: Math.abs(x - x0), height: Math.abs(y - y0) })
      } else if (object instanceof Ellipse) {
        object.set({ left: Math.min(x0, x), top: Math.min(y0, y), rx: Math.abs(x - x0) / 2, ry: Math.abs(y - y0) / 2 })
      } else if (object instanceof Line) {
        const horizontal = ['underline', 'strike'].includes((object as Kinded).kind ?? '')
        object.set({ x2: x, y2: horizontal ? y0 : y })
      } else if (object instanceof Path) {
        canvas.remove(object)
        const replaced = new Path(arrowPath(x0, y0, x, y, state.style.strokeWidth), {
          stroke: state.style.color, strokeWidth: state.style.strokeWidth, fill: '', opacity: state.style.opacity, strokeLineCap: 'round', strokeLineJoin: 'round',
        })
        decorate(replaced, 'arrow')
        drawing.object = replaced
        canvas.add(replaced)
      }
      object.setCoords()
      canvas.requestRenderAll()
    })

    canvas.on('mouse:up', () => {
      if (!drawing) return
      const { object } = drawing
      drawing = null
      const bounds = object.getBoundingRect()
      // A simple click creates an object with a sensible default size.
      if (bounds.width < 4 && bounds.height < 4) {
        if (object instanceof Rect) object.set({ width: (object as Kinded).kind === 'highlight' ? 120 : 100, height: (object as Kinded).kind === 'highlight' ? 14 : 60 })
        else if (object instanceof Ellipse) object.set({ rx: 40, ry: 28 })
        else if (object instanceof Line) object.set({ x2: (object.x1 ?? 0) + 100 })
      }
      object.setCoords()
      setTool('select')
      canvas.setActiveObject(object)
      canvas.requestRenderAll()
      record()
    })

    canvas.on('path:created', (event) => {
      decorate((event as unknown as { path: Path }).path, 'draw')
      record()
    })
    canvas.on('object:modified', record)
    canvas.on('text:changed', record)
    canvas.on('selection:created', () => { setActivePage(page); refreshSelection() })
    canvas.on('selection:updated', refreshSelection)
    canvas.on('selection:cleared', () => { if (state.activePage === page) refreshSelection() })
    canvas.on('object:moving', refreshSelection)
    canvas.on('object:scaling', refreshSelection)
    canvas.on('object:rotating', refreshSelection)
    canvas.on('text:editing:exited', (event) => {
      const box = (event as unknown as { target: Textbox }).target
      if (box && !box.text?.trim()) {
        canvas.remove(box)
        record()
      }
    })
    return canvas
  }

  function unregister(page: number) {
    const canvas = canvases.get(page)
    if (canvas) {
      void canvas.dispose()
      canvases.delete(page)
    }
  }

  /** Only one page holds the selection at a time. */
  function setActivePage(page: number) {
    if (state.activePage === page) return
    for (const [index, canvas] of canvases) {
      if (index !== page && canvas.getActiveObject()) {
        canvas.discardActiveObject()
        canvas.requestRenderAll()
      }
    }
    state.activePage = page
  }

  function setScale(scale: number) {
    state.scale = scale
    for (const [page, canvas] of canvases) {
      const size = sizes.get(page)!
      canvas.setDimensions({ width: size.width * scale, height: size.height * scale })
      canvas.setZoom(scale)
      canvas.requestRenderAll()
    }
  }

  function setTool(tool: ToolId) {
    state.tool = tool
    if (tool !== 'select') {
      for (const canvas of canvases.values()) {
        canvas.discardActiveObject()
      }
      state.selection = null
    }
    for (const canvas of canvases.values()) {
      applyToolMode(canvas)
      canvas.requestRenderAll()
    }
  }

  // ---------------------------------------------------------------- editing commands
  function applyProps(patch: Partial<SelectionInfo>) {
    const canvas = activeCanvas()
    if (!canvas) return
    for (const object of activeObjects()) {
      const isText = object instanceof Textbox
      if (patch.color !== undefined) object.set(isText ? { fill: patch.color } : { stroke: patch.color })
      if (patch.fill !== undefined && (object instanceof Rect || object instanceof Ellipse)) object.set({ fill: patch.fill })
      if (patch.strokeWidth !== undefined && !isText) object.set({ strokeWidth: patch.strokeWidth })
      if (patch.opacity !== undefined) object.set({ opacity: patch.opacity })
      if (isText) {
        if (patch.fontFamily) object.set({ fontFamily: CSS_FONTS[patch.fontFamily] })
        if (patch.fontSize) object.set({ fontSize: patch.fontSize / (object.scaleY ?? 1) })
        if (patch.bold !== undefined) object.set({ fontWeight: patch.bold ? 'bold' : 'normal' })
        if (patch.italic !== undefined) object.set({ fontStyle: patch.italic ? 'italic' : 'normal' })
        if (patch.underline !== undefined) object.set({ underline: patch.underline })
        if (patch.align) object.set({ textAlign: patch.align })
        if (patch.fontFamily || patch.fontSize || patch.bold !== undefined || patch.italic !== undefined) object.initDimensions()
      }
      object.setCoords()
    }
    const active = canvas.getActiveObject()
    if (active && activeObjects().length >= 1) {
      if (patch.angle !== undefined) active.rotate(patch.angle)
      if (patch.left !== undefined || patch.top !== undefined) {
        const rect = active.getBoundingRect()
        active.set({
          left: (active.left ?? 0) + (patch.left !== undefined ? patch.left - rect.left : 0),
          top: (active.top ?? 0) + (patch.top !== undefined ? patch.top - rect.top : 0),
        })
      }
      active.setCoords()
    }
    canvas.requestRenderAll()
    refreshSelection()
    record()
  }

  function deleteSelection() {
    const canvas = activeCanvas()
    const objects = activeObjects()
    if (!canvas || !objects.length) return
    if (objects.some((o) => o instanceof Textbox && o.isEditing)) return
    canvas.discardActiveObject()
    canvas.remove(...objects)
    canvas.requestRenderAll()
    refreshSelection()
    record()
  }

  let clipboard: FabricObject[] = []
  let clipboardPage = 0

  async function copy() {
    const objects = activeObjects()
    if (!objects.length || objects.some((o) => o instanceof Textbox && o.isEditing)) return false
    clipboard = await Promise.all(objects.map((o) => o.clone(['kind'])))
    clipboardPage = state.activePage ?? 0
    return true
  }

  async function paste(page = state.currentPage) {
    const canvas = canvases.get(page)
    if (!canvas || !clipboard.length) return
    const offset = page === clipboardPage ? 12 : 0
    const clones = await Promise.all(clipboard.map((o) => o.clone(['kind'])))
    canvas.discardActiveObject()
    for (const clone of clones) {
      clone.set({ ...SELECTION_STYLE, left: (clone.left ?? 0) + offset, top: (clone.top ?? 0) + offset })
      canvas.add(clone)
    }
    clipboard = clones
    clipboardPage = page
    setActivePage(page)
    canvas.setActiveObject(clones.length === 1 ? clones[0]! : new ActiveSelection(clones, { canvas }))
    canvas.requestRenderAll()
    record()
  }

  async function duplicate() {
    if (await copy()) await paste(state.activePage ?? state.currentPage)
  }

  function nudge(dx: number, dy: number) {
    const canvas = activeCanvas()
    const active = canvas?.getActiveObject()
    if (!canvas || !active || (active instanceof Textbox && active.isEditing)) return false
    active.set({ left: (active.left ?? 0) + dx, top: (active.top ?? 0) + dy })
    active.setCoords()
    canvas.requestRenderAll()
    refreshSelection()
    record()
    return true
  }

  function arrange(direction: 'front' | 'back') {
    const canvas = activeCanvas()
    if (!canvas) return
    for (const object of activeObjects()) {
      if (direction === 'front') canvas.bringObjectToFront(object)
      else canvas.sendObjectToBack(object)
    }
    canvas.requestRenderAll()
    record()
  }

  function deselect() {
    const canvas = activeCanvas()
    canvas?.discardActiveObject()
    canvas?.requestRenderAll()
    refreshSelection()
  }

  function isEditingText() {
    return activeObjects().some((o) => o instanceof Textbox && o.isEditing)
  }

  /** Centre of the visible part of a page, so new objects appear where the user is looking. */
  function placementCenter(page: number): { x: number; y: number } {
    const size = sizes.get(page)!
    const element = canvases.get(page)?.getElement().closest('[data-page]') as HTMLElement | null
    const scroller = element?.closest('.overflow-auto') as HTMLElement | null
    if (!element || !scroller) return { x: size.width / 2, y: size.height / 2 }
    const pageRect = element.getBoundingClientRect()
    const viewRect = scroller.getBoundingClientRect()
    const top = Math.max(pageRect.top, viewRect.top)
    const bottom = Math.min(pageRect.bottom, viewRect.bottom)
    const y = bottom > top ? ((top + bottom) / 2 - pageRect.top) / state.scale : size.height / 2
    return { x: size.width / 2, y: Math.min(Math.max(y, 40), size.height - 40) }
  }

  /**
   * Adds an image (data URL) in the visible area of a page, scaled to at most `maxWidthRatio`
   * of the page width. Signatures use kind "signature".
   */
  async function addImage(dataUrl: string, page = state.currentPage, options: { kind?: string; maxWidthRatio?: number } = {}) {
    const canvas = canvases.get(page)
    const size = sizes.get(page)
    if (!canvas || !size) return
    const image = await FabricImage.fromURL(dataUrl)
    const ratio = options.maxWidthRatio ?? 0.4
    const scale = Math.min(1, (size.width * ratio) / (image.width || 1), (size.height * 0.4) / (image.height || 1))
    const center = placementCenter(page)
    decorate(image, options.kind ?? 'image')
    image.set({
      scaleX: scale,
      scaleY: scale,
      left: center.x - (image.width * scale) / 2,
      top: center.y - (image.height * scale) / 2,
    })
    canvas.add(image)
    setActivePage(page)
    setTool('select')
    canvas.setActiveObject(image)
    canvas.requestRenderAll()
    record()
  }

  /** Adds a ready-made text (date, name, job title…) in the visible area of a page. */
  function addText(content: string, page = state.currentPage) {
    const canvas = canvases.get(page)
    if (!canvas) return
    // Stamps go under the last signature (or stamp) of the page, else in the visible area.
    const anchor = [...canvas.getObjects()].reverse().find((o) => ['signature', 'stamp'].includes((o as Kinded).kind ?? ''))
    let x: number
    let y: number
    if (anchor) {
      const bounds = anchor.getBoundingRect()
      x = bounds.left
      y = bounds.top + bounds.height + 4
    } else {
      const center = placementCenter(page)
      x = center.x - 100
      y = center.y
    }
    const box = textbox('text', x, y, content, { width: 200, fontSize: 11 })
    ;(box as Kinded).kind = 'stamp'
    canvas.add(box)
    setActivePage(page)
    setTool('select')
    canvas.setActiveObject(box)
    canvas.requestRenderAll()
    record()
  }

  /**
   * "Edit text" on existing PDF content: the original words are covered with white and retyped
   * in an editable box at the same place. The original font may differ (only standard fonts).
   */
  function replaceText(page: number, item: { x: number; baseline: number; width: number; fontSize: number; text: string }) {
    const canvas = canvases.get(page)
    if (!canvas) return
    const fs = Math.max(4, item.fontSize)
    const cover = decorate(new Rect({ left: item.x - 1, top: item.baseline - fs * 0.95, width: item.width + 2, height: fs * 1.25, fill: '#FFFFFF', strokeWidth: 0 }), 'whiteout')
    const box = textbox('text', item.x, item.baseline - fs * 1.13 * (1 - 0.222), item.text, {
      fontSize: fs,
      // Room to type longer text without wrapping: up to the right margin of the page.
      width: Math.max(item.width + 6, (sizes.get(page)?.width ?? item.x + 200) - item.x - 36, 24),
      fill: '#000000',
      fontFamily: CSS_FONTS.Helvetica,
    })
    canvas.add(cover, box)
    setActivePage(page)
    setTool('select')
    canvas.setActiveObject(box)
    box.enterEditing()
    box.selectAll()
    canvas.requestRenderAll()
    record()
  }

  // ---------------------------------------------------------------- persistence
  function serialize(): EditorState {
    const count = Math.max(0, ...sizes.keys()) + 1
    const pages = Array.from({ length: sizes.size ? count : 0 }, (_, i) => ({
      objects: (canvases.get(i)?.toObject(['kind']).objects ?? []) as Record<string, unknown>[],
    }))
    return { version: 1, pages }
  }

  async function load(data: EditorState, record = true) {
    for (const [page, canvas] of canvases) {
      const objects = data.pages[page]?.objects ?? []
      canvas.discardActiveObject()
      await canvas.loadFromJSON({ objects })
      for (const object of canvas.getObjects()) {
        object.set(SELECTION_STYLE)
        if ((object as Kinded).kind === 'highlight') object.set({ globalCompositeOperation: 'multiply' })
      }
      canvas.requestRenderAll()
    }
    state.selection = null
    if (record) resetHistory()
  }

  function clear() {
    for (const canvas of canvases.values()) {
      canvas.discardActiveObject()
      canvas.remove(...canvas.getObjects())
      canvas.requestRenderAll()
    }
    state.selection = null
    resetHistory()
  }

  function overlayPages(): OverlayPage[] {
    const count = Math.max(0, ...sizes.keys()) + 1
    return Array.from({ length: count }, (_, i) => ({
      width: sizes.get(i)!.width,
      height: sizes.get(i)!.height,
      objects: canvases.get(i)?.getObjects() ?? [],
    }))
  }

  function dispose() {
    clearTimeout(historyTimer)
    for (const page of [...canvases.keys()]) unregister(page)
  }

  return {
    state, listeners,
    register, unregister, setScale, setTool, setActivePage,
    applyProps, deleteSelection, duplicate, copy, paste, nudge, arrange, deselect, isEditingText,
    addImage, addText, replaceText,
    undo, redo, resetHistory, serialize, load, clear, overlayPages, dispose,
    canvasCount: () => canvases.size,
    util,
  }
}

export type Editor = ReturnType<typeof createEditor>
