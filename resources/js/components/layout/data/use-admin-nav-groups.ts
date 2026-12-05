import {
  Building,
  CreditCard,
  Gauge,
  Layers,
  Palette,
  School,
  ScrollText,
  ShieldCheck,
  ToggleRight,
  UserCog,
  MessageSquareWarning,
  DoorClosed,
  Megaphone,
  Wrench,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { platformCan } from '@/lib/platform'
import { useMe } from '@/lib/session'
import { type NavGroup } from '../types'

/** Sidebar + Ctrl+K menu for Super Admin, filtered by the staff member's platform role. */
export function useAdminNavGroups(): NavGroup[] {
  const { t } = useTranslation()
  const me = useMe()
  const can = (ability: string) => platformCan(me, ability)

  const platform = [
    {
      title: t('admin.nav.overview'),
      url: '/admin',
      icon: Gauge,
      ability: 'overview',
    },
    {
      title: t('admin.nav.schools'),
      url: '/admin/schools',
      icon: Building,
      ability: 'schools.view',
    },
    {
      title: t('admin.nav.billing'),
      url: '/admin/billing',
      icon: CreditCard,
      ability: 'billing.manage',
    },
    {
      title: t('admin.nav.plans'),
      url: '/admin/plans',
      icon: Layers,
      ability: 'plans.manage',
    },
    {
      title: t('admin.nav.features'),
      url: '/admin/features',
      icon: ToggleRight,
      ability: 'features.manage',
    },
    {
      title: t('admin.nav.feedback'),
      url: '/admin/feedback',
      icon: MessageSquareWarning,
      ability: 'feedback.view',
    },
    {
      title: t('admin.nav.closures'),
      url: '/admin/closures',
      icon: DoorClosed,
      ability: 'schools.status',
    },
    {
      title: t('admin.nav.whatsNew'),
      url: '/admin/whats-new',
      icon: Megaphone,
      ability: 'posts.manage',
    },
    {
      title: t('admin.nav.maintenance'),
      url: '/admin/maintenance',
      icon: Wrench,
      ability: 'maintenance.manage',
    },
    {
      title: t('admin.nav.staff'),
      url: '/admin/staff',
      icon: UserCog,
      ability: 'staff.manage',
    },
    {
      title: t('admin.nav.log'),
      url: '/admin/log',
      icon: ScrollText,
      ability: 'audit.view',
    },
  ]
    .filter((item) => can(item.ability))
    .map(({ ability: _ability, ...item }) => item)

  const groups: NavGroup[] = [
    { title: t('admin.nav.platform'), items: platform },
    {
      title: t('nav.me'),
      items: [
        { title: t('nav.account'), url: '/admin/account', icon: UserCog },
        { title: t('nav.security'), url: '/admin/security', icon: ShieldCheck },
        { title: t('nav.appearance'), url: '/admin/appearance', icon: Palette },
      ],
    },
  ]

  if ((me?.schools.length ?? 0) > 0) {
    groups.push({
      title: t('admin.nav.schoolArea'),
      items: [{ title: t('admin.nav.backToSchool'), url: '/', icon: School }],
    })
  }

  return groups.filter((group) => group.items.length > 0)
}
