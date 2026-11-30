// Copies PDF.js runtime assets (standard fonts, CMaps, WASM decoders, ICC profiles) to public/pdfjs.
// PDF.js fetches them at runtime to render non-embedded fonts, CJK text and some image formats.
import { cpSync, existsSync, mkdirSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = join(dirname(fileURLToPath(import.meta.url)), '..')
const source = join(root, 'node_modules', 'pdfjs-dist')
const target = join(root, 'public', 'pdfjs')

mkdirSync(target, { recursive: true })
for (const dir of ['standard_fonts', 'cmaps', 'wasm', 'iccs']) {
  if (existsSync(join(source, dir))) cpSync(join(source, dir), join(target, dir), { recursive: true })
}
console.log('pdfjs assets copied to public/pdfjs')
