import i18n from 'i18next'
import { initReactI18next } from 'react-i18next'
import en from './locales/en.json'
import { moduleTextFiles, withModuleTexts } from './module-texts'

/** Right-to-left languages: the page direction flips when one is chosen. */
const RTL = new Set(['ar', 'he', 'fa', 'ur', 'ps', 'sd', 'yi', 'dv'])

export function directionFor(locale: string): 'rtl' | 'ltr' {
  return RTL.has(locale.split('-')[0] ?? locale) ? 'rtl' : 'ltr'
}

export function applyLocale(locale: string): void {
  document.documentElement.lang = locale
  document.documentElement.dir = directionFor(locale)
}

void i18n.use(initReactI18next).init({
  resources: { en: { translation: withModuleTexts(en, moduleTextFiles) } },
  lng: 'en',
  fallbackLng: 'en',
  interpolation: { escapeValue: false },
  returnNull: false,
})

i18n.on('languageChanged', applyLocale)

export default i18n
