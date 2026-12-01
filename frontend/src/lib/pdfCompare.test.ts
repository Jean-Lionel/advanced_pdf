import { describe, expect, it } from 'vitest'
import { comparePixelData } from './pdfCompare'

describe('comparePixelData', () => {
  it('counts changed pixels while ignoring small rendering noise', () => {
    const first = new Uint8ClampedArray([255, 255, 255, 255, 0, 0, 0, 255])
    const second = new Uint8ClampedArray([250, 250, 250, 255, 240, 0, 0, 255])

    expect(comparePixelData(first, second)).toEqual({
      changedPixels: 1,
      totalPixels: 2,
      differencePercent: 50,
    })
  })

  it('rejects buffers with different dimensions', () => {
    expect(() => comparePixelData(new Uint8ClampedArray(4), new Uint8ClampedArray(8))).toThrow(RangeError)
  })
})
