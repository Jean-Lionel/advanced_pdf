import type { Component } from 'vue'
import {
  Bookmark, ClipboardList, Code, Combine, Contrast, Crop, Eraser, EyeOff, FileImage, FileMinus,
  FileOutput, FilePen, FileSpreadsheet, FileText, FileType, Gauge, GitCompare, Grid2x2, Hash,
  Highlighter, ImagePlus, Images, Layers, LayoutGrid, Link, ListOrdered, Lock, LockOpen, Minimize2,
  PanelTop, PenLine, Presentation, RotateCw, Scaling, ScanText, Scissors, ShieldCheck, Signature,
  Stamp, Tags, Type, Wrench, Sparkles, ArrowLeftRight, Layers2,
} from 'lucide-vue-next'
import type { DocumentKind, ToolCategory } from '@/types'

/** Icon per tool slug (names and descriptions live in the i18n files). */
export const TOOL_ICONS: Record<string, Component> = {
  'edit-pdf': FilePen,
  'sign-pdf': Signature,
  'fill-forms': ClipboardList,
  'annotate-pdf': Highlighter,
  'add-text': Type,
  'add-images': ImagePlus,
  'add-links': Link,
  'merge-pdf': Combine,
  'split-pdf': Scissors,
  'organize-pages': LayoutGrid,
  'extract-pages': FileOutput,
  'delete-pages': FileMinus,
  'rotate-pages': RotateCw,
  'crop-pdf': Crop,
  'pdf-to-word': FileText,
  'pdf-to-excel': FileSpreadsheet,
  'pdf-to-powerpoint': Presentation,
  'pdf-to-jpg': FileImage,
  'pdf-to-png': FileImage,
  'pdf-to-text': FileType,
  'word-to-pdf': FileText,
  'excel-to-pdf': FileSpreadsheet,
  'powerpoint-to-pdf': Presentation,
  'image-to-pdf': Images,
  'html-to-pdf': Code,
  'compress-pdf': Minimize2,
  'optimize-pdf': Gauge,
  'repair-pdf': Wrench,
  'ocr-pdf': ScanText,
  'flatten-pdf': Layers,
  'protect-pdf': Lock,
  'unlock-pdf': LockOpen,
  'redact-pdf': EyeOff,
  'add-watermark': Stamp,
  'remove-annotations': Eraser,
  'add-page-numbers': ListOrdered,
  'header-footer': PanelTop,
  'resize-pages': Scaling,
  'compare-pdf': GitCompare,
  'extract-images': Images,
  'extract-text': FileType,
  'edit-metadata': Tags,
  'grayscale-pdf': Contrast,
  'create-bookmarks': Bookmark,
  'bates-numbering': Hash,
  'n-up-pdf': Grid2x2,
}

/** Category icon and accent (used only on the icon chip, never as a card background). */
export const CATEGORY_META: Record<ToolCategory, { icon: Component; chip: string }> = {
  'edit-sign': { icon: PenLine, chip: 'bg-primary-50 text-primary-600' },
  organize: { icon: Layers2, chip: 'bg-accent-50 text-accent-600' },
  convert: { icon: ArrowLeftRight, chip: 'bg-orange-50 text-orange-600' },
  optimize: { icon: Sparkles, chip: 'bg-emerald-50 text-emerald-600' },
  security: { icon: ShieldCheck, chip: 'bg-rose-50 text-rose-600' },
  other: { icon: Wrench, chip: 'bg-slate-100 text-slate-600' },
}

/** Quick actions on the dashboard, in display order. */
export const QUICK_ACTIONS = ['edit-pdf', 'sign-pdf', 'merge-pdf', 'compress-pdf', 'pdf-to-word', 'split-pdf']

const NEXT_FOR_KIND: Partial<Record<DocumentKind, string[]>> = {
  pdf: ['edit-pdf', 'sign-pdf', 'compress-pdf', 'pdf-to-word', 'split-pdf', 'organize-pages', 'protect-pdf', 'pdf-to-jpg'],
  image: ['image-to-pdf'],
  word: ['word-to-pdf'],
  excel: ['excel-to-pdf'],
  powerpoint: ['powerpoint-to-pdf'],
}

/** Tools to offer for files brought on the home page. Several files can only be combined. */
export function suggestedTools(kinds: DocumentKind[]): string[] {
  if (kinds.length === 1) return NEXT_FOR_KIND[kinds[0]!] ?? []
  if (!kinds.length || !kinds.every((kind) => kind === 'pdf' || kind === 'image')) return []
  return kinds.every((kind) => kind === 'image') ? ['image-to-pdf', 'merge-pdf'] : ['merge-pdf']
}
