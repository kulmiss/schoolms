import { useTranslation } from 'react-i18next'
import { useNavGroups } from '@/components/layout/data/use-nav-groups'

/** The menu places the tour shows first, in this order (each person sees only theirs). */
const ORDER = [
  '/',
  '/today',
  '/portal',
  '/portal/me',
  '/students',
  '/members',
  '/attendance',
  '/exams',
  '/timetable',
  '/fees',
  '/messages',
  '/notices',
  '/reports',
  '/settings',
]
const MOST = 6

export type TourStep = { key: string; title: string; selector: string }

/** "/portal/me" → "portal_me", "/" → "dashboard": the text key of a menu place. */
export function tourKey(url: string): string {
  return url === '/' ? 'dashboard' : url.slice(1).replace(/[/-]/g, '_')
}

/** The steps for this person: their main menu places, then where help is. */
export function useTourSteps(): TourStep[] {
  const { t } = useTranslation()
  const items = useNavGroups().flatMap((g) => g.items)
  const steps: TourStep[] = []

  for (const url of ORDER) {
    const item = items.find((i) => 'url' in i && i.url === url)
    if (item && steps.length < MOST) {
      steps.push({
        key: tourKey(url),
        title: item.title,
        selector: `[data-sidebar="sidebar"] a[href="${url}"]`,
      })
    }
  }
  steps.push({
    key: 'help',
    title: t('tour.helpTitle'),
    selector: '[data-sidebar="footer"] [data-sidebar="menu-button"]',
  })
  return steps
}
