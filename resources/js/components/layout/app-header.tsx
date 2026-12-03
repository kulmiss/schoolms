import { NotificationBell } from '@/modules/notifications'
import { ConfigDrawer } from '@/components/config-drawer'
import { ProfileDropdown } from '@/components/profile-dropdown'
import { Search } from '@/components/search'
import { ThemeSwitch } from '@/components/theme-switch'
import { Header } from './header'

/** The standard shadcn-admin page header: search, notifications, theme, settings drawer, profile. */
export function AppHeader({ fixed = true }: { fixed?: boolean }) {
  return (
    <Header fixed={fixed}>
      <Search className='me-auto' />
      <NotificationBell />
      <ThemeSwitch />
      <ConfigDrawer />
      <ProfileDropdown />
    </Header>
  )
}
