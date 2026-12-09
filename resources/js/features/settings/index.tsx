import { Outlet } from '@tanstack/react-router'
import {
  Bell,
  BellRing,
  CreditCard,
  Layers,
  Palette,
  School,
  Shield,
  ShieldCheck,
  UserCog,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { moduleOn, useCan, useMe } from '@/lib/session'
import { Separator } from '@/components/ui/separator'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { SidebarNav } from './components/sidebar-nav'

export function Settings() {
  const { t } = useTranslation()
  const can = useCan()
  const me = useMe()
  const school = can('school.settings.manage')
  const notifications = moduleOn(me, 'notifications')

  const items = [
    ...(school
      ? [
          {
            title: t('settings.schoolTitle'),
            href: '/settings',
            icon: <School size={18} />,
          },
          {
            title: t('settings.levelsTitle'),
            href: '/settings/levels',
            icon: <Layers size={18} />,
          },
          {
            title: t('settings.securityTitle'),
            href: '/settings/school-security',
            icon: <Shield size={18} />,
          },
        ]
      : []),
    ...(me?.access?.is_owner
      ? [
          {
            title: t('billing.title'),
            href: '/settings/billing',
            icon: <CreditCard size={18} />,
          },
        ]
      : []),
    ...(notifications && can('notifications.manage')
      ? [
          {
            title: t('notifications.school.title'),
            href: '/settings/school-notifications',
            icon: <BellRing size={18} />,
          },
        ]
      : []),
    {
      title: t('settings.accountTitle'),
      href: '/settings/account',
      icon: <UserCog size={18} />,
    },
    {
      title: t('settings.mySecurityTitle'),
      href: '/settings/security',
      icon: <ShieldCheck size={18} />,
    },
    ...(notifications
      ? [
          {
            title: t('notifications.settings.title'),
            href: '/settings/notifications',
            icon: <Bell size={18} />,
          },
        ]
      : []),
    {
      title: t('settings.appearanceTitle'),
      href: '/settings/appearance',
      icon: <Palette size={18} />,
    },
  ]

  return (
    <>
      <AppHeader fixed={false} />
      <Main fixed>
        <div className='space-y-0.5'>
          <h1 className='text-2xl font-bold tracking-tight md:text-3xl'>
            {t('settings.title')}
          </h1>
          <p className='text-muted-foreground'>{t('settings.description')}</p>
        </div>
        <Separator className='my-4 lg:my-6' />
        <div className='flex flex-1 flex-col space-y-2 overflow-hidden md:space-y-2 lg:flex-row lg:space-y-0 lg:space-x-12'>
          <aside className='top-0 lg:sticky lg:w-1/5'>
            <SidebarNav items={items} />
          </aside>
          <div className='flex w-full overflow-y-hidden p-1'>
            <Outlet />
          </div>
        </div>
      </Main>
    </>
  )
}
