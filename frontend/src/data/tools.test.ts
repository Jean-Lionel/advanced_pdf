import { describe, expect, it } from 'vitest'
import { suggestedTools } from './tools'

describe('suggestedTools', () => {
  it('offers single-file tools for one PDF', () => expect(suggestedTools(['pdf'])).toContain('compress-pdf'))
  it('offers merging for several PDFs and images', () => expect(suggestedTools(['pdf', 'image'])).toEqual(['merge-pdf']))
  it('offers one PDF for several images', () => expect(suggestedTools(['image', 'image'])[0]).toBe('image-to-pdf'))
  it('offers nothing for files that cannot be combined', () => expect(suggestedTools(['pdf', 'word'])).toEqual([]))
})
