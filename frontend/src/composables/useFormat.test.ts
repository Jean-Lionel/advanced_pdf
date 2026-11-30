import { describe, expect, it } from 'vitest'
import { formatBytes } from './useFormat'

describe('formatBytes', () => {
  it('uses French units by default', () => {
    expect(formatBytes(0, 'fr')).toBe('0 o')
    expect(formatBytes(1536, 'fr')).toBe('1,5 Ko')
    expect(formatBytes(25 * 1024 ** 2, 'fr')).toBe('25 Mo')
  })

  it('uses English units for English', () => {
    expect(formatBytes(1536, 'en')).toBe('1.5 KB')
    expect(formatBytes(20 * 1024 ** 3, 'en')).toBe('20 GB')
  })
})
