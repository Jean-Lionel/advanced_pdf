/**
 * Page selections such as "1-3, 5, 8-end". Mirrors App\Pdf\PageRange on the server.
 */
export function parsePageRange(expression: string, pageCount: number): number[] | null {
  const tokens = expression.toLowerCase().trim().split(/[\s,;]+/).filter(Boolean)
  if (!tokens.length) return null
  const pages: number[] = []
  const toNumber = (token: string) => (['z', 'end', 'last', 'fin'].includes(token) ? pageCount : Number(token))
  for (const token of tokens) {
    const match = /^(\d+|z|end|last|fin)(?:-(\d+|z|end|last|fin))?$/.exec(token)
    if (!match) return null
    const from = toNumber(match[1]!)
    const to = match[2] ? toNumber(match[2]) : from
    if (from < 1 || to < 1 || from > pageCount || to > pageCount) return null
    const step = from <= to ? 1 : -1
    for (let p = from; step > 0 ? p <= to : p >= to; p += step) pages.push(p)
  }
  return pages
}

/** Compact text for a list of pages: [1,2,3,5] → "1-3, 5". Keeps the given order. */
export function formatPageRange(pages: number[]): string {
  const parts: string[] = []
  for (let i = 0; i < pages.length; i++) {
    const start = pages[i]!
    while (i + 1 < pages.length && pages[i + 1] === pages[i]! + 1) i++
    parts.push(start === pages[i] ? String(start) : `${start}-${pages[i]}`)
  }
  return parts.join(', ')
}
