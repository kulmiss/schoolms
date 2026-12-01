import {
  Building2,
  History,
  KeyRound,
  LayoutDashboard,
  Palette,
  School,
  ShieldCheck,
  Trash2,
  UserCog,
  Users,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useCan } from '@/lib/session'
import { type NavGroup, type NavItem } from '../types'

/**
 * Sidebar + Ctrl+K menu for the school portal, filtered by the person's rights.
 * Modules will add their own groups here.
 */
export function useNavGroups(): NavGroup[] {
  const { t } = useTranslation()
  const can = useCan()

  const groups: NavGroup[] = [
    {
      title: t('nav.general'),
      items: [
        { title: t('nav.dashboard'), url: '/', icon: LayoutDashboard },
        {
          title: t('nav.members'),
          url: '/members',
          icon: Users,
          permission: 'members.view',
        },
      ],
    },
    {
      title: t('nav.school'),
      items: [
        {
          title: t('nav.settings'),
          url: '/settings',
          icon: School,
          permission: 'school.settings.manage',
        },
        {
          title: t('nav.branches'),
          url: '/branches',
          icon: Building2,
          permission: 'branches.manage',
        },
        {
          title: t('nav.roles'),
          url: '/roles',
          icon: KeyRound,
          permission: 'roles.manage',
        },
        {
          title: t('nav.activity'),
          url: '/activity',
          icon: History,
          permission: 'activity.view',
        },
        {
          title: t('nav.recycle'),
          url: '/recycle-bin',
          icon: Trash2,
          permission: 'recycle.view',
        },
      ],
    },
    {
      title: t('nav.me'),
      items: [
        {
          title: t('nav.account'),
          url: '/settings/account',
          icon: UserCog,
        },
        {
          title: t('nav.security'),
          url: '/settings/security',
          icon: ShieldCheck,
        },
        {
          title: t('nav.appearance'),
          url: '/settings/appearance',
          icon: Palette,
        },
      ],
    },
  ]

  const allowed = (item: { permission?: string }) =>
    !item.permission || can(item.permission)

  return groups
    .map((group) => ({
      ...group,
      items: group.items
        .filter(allowed)
        .map((item): NavItem =>
          item.items ? { ...item, items: item.items.filter(allowed) } : item
        ),
    }))
    .filter((group) => group.items.length > 0)
}
