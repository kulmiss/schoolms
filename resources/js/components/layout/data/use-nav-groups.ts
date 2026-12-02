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
import { useCan, useMe } from '@/lib/session'
import { type NavGroup, type NavItem } from '../types'
import { moduleIcon } from './module-icons'

/**
 * Sidebar + Ctrl+K menu for the school portal, filtered by the person's rights.
 * Modules will add their own groups here.
 */
export function useNavGroups(): NavGroup[] {
  const { t } = useTranslation()
  const can = useCan()
  const me = useMe()

  const groups: (NavGroup & { id: string })[] = [
    {
      id: 'general',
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
    { id: 'people', title: t('nav.groups.people'), items: [] },
    { id: 'teaching', title: t('nav.groups.teaching'), items: [] },
    { id: 'money', title: t('nav.groups.money'), items: [] },
    {
      id: 'school',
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
      id: 'me',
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

  // Menu items of modules that are ON (the server already checked the rights).
  for (const item of me?.menu ?? []) {
    const group =
      groups.find((g) => g.id === item.group) ??
      groups.find((g) => g.id === 'school')
    group?.items.push({
      title: t(item.label),
      url: item.path,
      icon: moduleIcon(item.icon),
    })
  }

  const allowed = (item: { permission?: string }) =>
    !item.permission || can(item.permission)

  return groups
    .map(({ id: _id, ...group }) => ({
      ...group,
      items: group.items
        .filter(allowed)
        .map((item): NavItem =>
          item.items ? { ...item, items: item.items.filter(allowed) } : item
        ),
    }))
    .filter((group) => group.items.length > 0)
}
