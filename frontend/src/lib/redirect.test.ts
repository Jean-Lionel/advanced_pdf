import { describe, expect, it } from 'vitest'
import { safeRedirect } from './redirect'

describe('safeRedirect', () => {
  it('keeps local paths', () => expect(safeRedirect('/tools/merge-pdf?document=a,b')).toBe('/tools/merge-pdf?document=a,b'))
  it.each(['//evil.test', '/\\evil.test', 'https://evil.test', 'tools', undefined, ['/a']])('rejects %s', (value) => {
    expect(safeRedirect(value)).toBe('/dashboard')
  })
})
