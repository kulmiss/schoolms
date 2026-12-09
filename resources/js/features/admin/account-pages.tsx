import { SettingsAccount } from '@/features/settings/account'
import { SettingsAppearance } from '@/features/settings/appearance'
import { SettingsSecurity } from '@/features/settings/security'
import { AdminPage } from './admin-page'

/** "My account" pages inside Super Admin (staff may not belong to any school). */
export function AdminAccount() {
  return (
    <AdminPage>
      <SettingsAccount />
    </AdminPage>
  )
}

export function AdminSecurity() {
  return (
    <AdminPage>
      <SettingsSecurity />
    </AdminPage>
  )
}

export function AdminAppearance() {
  return (
    <AdminPage>
      <SettingsAppearance />
    </AdminPage>
  )
}
