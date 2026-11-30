import { useI18n } from 'vue-i18n'

const UNITS = { fr: ['o', 'Ko', 'Mo', 'Go', 'To'], en: ['B', 'KB', 'MB', 'GB', 'TB'] } as const

export function formatBytes(bytes: number, locale: string): string {
  const units = locale === 'en' ? UNITS.en : UNITS.fr
  if (!bytes) return `0 ${units[0]}`
  const exp = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1)
  const value = bytes / 1024 ** exp
  const digits = exp === 0 || value >= 100 ? 0 : value >= 10 ? 1 : 1
  return `${new Intl.NumberFormat(locale, { maximumFractionDigits: digits }).format(value)} ${units[exp]}`
}

export function useFormat() {
  const { locale, t } = useI18n()

  function bytes(value: number) {
    return formatBytes(value, locale.value)
  }

  function date(iso: string | null, opts: Intl.DateTimeFormatOptions = { dateStyle: 'medium' }) {
    if (!iso) return '—'
    return new Intl.DateTimeFormat(locale.value, opts).format(new Date(iso))
  }

  function dateTime(iso: string | null) {
    return date(iso, { dateStyle: 'medium', timeStyle: 'short' })
  }

  /** "3 hours ago", falling back to a date after a week. */
  function relative(iso: string | null) {
    if (!iso) return '—'
    const diff = (new Date(iso).getTime() - Date.now()) / 1000
    const abs = Math.abs(diff)
    if (abs < 45) return t('time.justNow')
    const rtf = new Intl.RelativeTimeFormat(locale.value, { numeric: 'auto' })
    if (abs < 3600) return rtf.format(Math.round(diff / 60), 'minute')
    if (abs < 86400) return rtf.format(Math.round(diff / 3600), 'hour')
    if (abs < 604800) return rtf.format(Math.round(diff / 86400), 'day')
    return date(iso)
  }

  function number(value: number) {
    return new Intl.NumberFormat(locale.value).format(value)
  }

  return { bytes, date, dateTime, relative, number }
}
