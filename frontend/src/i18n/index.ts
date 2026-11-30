import { createI18n } from 'vue-i18n'
import { setApiLocale } from '@/api/http'
import type { Locale } from '@/types'
import en from './en'
import fr from './fr'

const STORAGE_KEY = 'apdf.locale'
export const SUPPORTED_LOCALES: Locale[] = ['fr', 'en']

function initialLocale(): Locale {
  try {
    const saved = localStorage.getItem(STORAGE_KEY)
    if (saved === 'fr' || saved === 'en') return saved
  } catch {
    /* storage unavailable */
  }
  return navigator.language?.toLowerCase().startsWith('en') ? 'en' : 'fr'
}

export const i18n = createI18n({
  legacy: false,
  locale: initialLocale(),
  fallbackLocale: 'fr',
  messages: { fr, en },
})

export function setLocale(locale: Locale) {
  i18n.global.locale.value = locale
  document.documentElement.lang = locale
  setApiLocale(locale)
  try {
    localStorage.setItem(STORAGE_KEY, locale)
  } catch {
    /* storage unavailable */
  }
}

setLocale(i18n.global.locale.value as Locale)
