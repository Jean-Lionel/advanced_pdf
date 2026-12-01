export function comparePixelData(
  first: Uint8ClampedArray,
  second: Uint8ClampedArray,
  tolerance = 36,
): { changedPixels: number; totalPixels: number; differencePercent: number } {
  if (first.length !== second.length || first.length % 4 !== 0) {
    throw new RangeError('Pixel buffers must have identical RGBA dimensions.')
  }

  const totalPixels = first.length / 4
  let changedPixels = 0
  for (let offset = 0; offset < first.length; offset += 4) {
    const difference =
      Math.abs(first[offset]! - second[offset]!)
      + Math.abs(first[offset + 1]! - second[offset + 1]!)
      + Math.abs(first[offset + 2]! - second[offset + 2]!)
    if (difference > tolerance * 3) changedPixels++
  }

  return {
    changedPixels,
    totalPixels,
    differencePercent: totalPixels === 0 ? 0 : Math.round(changedPixels / totalPixels * 1000) / 10,
  }
}
