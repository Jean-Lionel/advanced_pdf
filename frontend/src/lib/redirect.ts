/** Where to go after signing in: only paths of this site, never another address. */
export function safeRedirect(value: unknown): string {
  return typeof value === 'string' && /^\/(?![/\\])[^\s\\]*$/.test(value) ? value : '/dashboard'
}
