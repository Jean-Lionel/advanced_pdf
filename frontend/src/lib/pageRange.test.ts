import { describe, expect, it } from 'vitest'
import { formatPageRange, parsePageRange } from './pageRange'

describe('parsePageRange', () => {
  it('parses lists, ranges and keywords', () => {
    expect(parsePageRange('1-3, 5', 10)).toEqual([1, 2, 3, 5])
    expect(parsePageRange('8-end', 10)).toEqual([8, 9, 10])
    expect(parsePageRange('9-fin', 10)).toEqual([9, 10])
    expect(parsePageRange('3-1', 10)).toEqual([3, 2, 1])
  })

  it('rejects invalid input', () => {
    expect(parsePageRange('', 5)).toBeNull()
    expect(parsePageRange('0', 5)).toBeNull()
    expect(parsePageRange('2-9', 5)).toBeNull()
    expect(parsePageRange('abc', 5)).toBeNull()
  })
})

describe('formatPageRange', () => {
  it('compresses consecutive runs', () => {
    expect(formatPageRange([1, 2, 3, 5, 7, 8])).toBe('1-3, 5, 7-8')
    expect(formatPageRange([4])).toBe('4')
    expect(formatPageRange([])).toBe('')
  })
})
