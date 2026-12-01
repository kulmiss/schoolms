import i18n from '@/i18n'

/**
 * Super Admin looks at many schools at once, so dates use the browser's
 * time zone and language, not one school's settings.
 */
export function adminDate(iso: string | null): string {
  if (!iso) return ''
  return new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium' }).format(
    new Date(iso)
  )
}

export function adminDateTime(iso: string): string {
  return new Intl.DateTimeFormat(i18n.language, {
    dateStyle: 'medium',
    timeStyle: 'short',
  }).format(new Date(iso))
}
