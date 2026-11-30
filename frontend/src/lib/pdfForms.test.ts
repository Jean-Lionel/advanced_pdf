import { describe, expect, it } from 'vitest'
import { duplicateNames, type ExistingField, type NewField } from './pdfForms'

const field = (id: number, kind: NewField['kind'], name: string): NewField => ({
  id, kind, name, page: 0, rect: { x: 0, y: 0, w: 10, h: 10 }, required: false, fontSize: 11,
  options: '', defaultValue: '', radioValue: '', url: '', targetPage: null,
})
const existing = (name: string): ExistingField => ({ name, kind: 'text', readOnly: false, required: false, options: [], widgets: [] })

describe('duplicateNames', () => {
  it('flags names already used by existing or new fields', () => {
    expect(duplicateNames([existing('nom')], [field(1, 'text', 'nom')])).toEqual(['nom'])
    expect(duplicateNames([], [field(1, 'text', 'a'), field(2, 'checkbox', 'a')])).toEqual(['a'])
  })

  it('lets radio options share their group name, and ignores links', () => {
    expect(duplicateNames([], [field(1, 'radio', 'choix'), field(2, 'radio', 'choix'), field(3, 'link', 'choix')])).toEqual([])
    expect(duplicateNames([existing('choix')], [field(1, 'radio', 'choix')])).toEqual(['choix'])
  })
})
