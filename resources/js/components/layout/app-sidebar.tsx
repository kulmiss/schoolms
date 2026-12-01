import { useArea } from '@/context/area-provider'
import { useLayout } from '@/context/layout-provider'
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarRail,
} from '@/components/ui/sidebar'
import { AdminBrand } from './admin-brand'
import { useAreaNav } from './data/use-area-nav'
import { NavGroup } from './nav-group'
import { NavUser } from './nav-user'
import { SchoolSwitcher } from './school-switcher'

export function AppSidebar() {
  const { collapsible, variant } = useLayout()
  const groups = useAreaNav()
  const area = useArea()

  return (
    <Sidebar collapsible={collapsible} variant={variant}>
      <SidebarHeader>
        {area === 'admin' ? <AdminBrand /> : <SchoolSwitcher />}
      </SidebarHeader>
      <SidebarContent>
        {groups.map((props) => (
          <NavGroup key={props.title} {...props} />
        ))}
      </SidebarContent>
      <SidebarFooter>
        <NavUser />
      </SidebarFooter>
      <SidebarRail />
    </Sidebar>
  )
}
