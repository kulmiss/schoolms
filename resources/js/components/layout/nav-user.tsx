import { Link } from '@tanstack/react-router'
import {
  ChevronsUpDown,
  Gauge,
  LogOut,
  Palette,
  ShieldCheck,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'
import { useArea } from '@/context/area-provider'
import useDialogState from '@/hooks/use-dialog-state'
import { useFeedbackDialog } from '@/hooks/use-school-tools'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from '@/components/ui/sidebar'
import { SchoolToolsMenu } from '@/components/school-tools-menu'
import { SignOutDialog } from '@/components/sign-out-dialog'
import { useAccountLinks } from './data/use-area-nav'
import { UserAvatar } from './user-avatar'

export function NavUser() {
  const area = useArea()
  const links = useAccountLinks()
  const { t } = useTranslation()
  const { isMobile } = useSidebar()
  const [open, setOpen] = useDialogState()
  const me = useMe()
  const name = me?.user.name ?? ''
  const detail = me?.user.email ?? me?.user.username ?? me?.user.phone ?? ''
  const feedback = useFeedbackDialog()

  return (
    <>
      <SidebarMenu>
        <SidebarMenuItem>
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <SidebarMenuButton
                size='lg'
                className='data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground'
              >
                <UserAvatar name={name} />
                <div className='grid flex-1 text-start text-sm leading-tight'>
                  <span className='truncate font-semibold'>{name}</span>
                  <span className='truncate text-xs'>{detail}</span>
                </div>
                <ChevronsUpDown className='ms-auto size-4' />
              </SidebarMenuButton>
            </DropdownMenuTrigger>
            <DropdownMenuContent
              className='w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg'
              side={isMobile ? 'bottom' : 'right'}
              align='end'
              sideOffset={4}
            >
              <DropdownMenuLabel className='p-0 font-normal'>
                <div className='flex items-center gap-2 px-1 py-1.5 text-start text-sm'>
                  <UserAvatar name={name} />
                  <div className='grid flex-1 text-start text-sm leading-tight'>
                    <span className='truncate font-semibold'>{name}</span>
                    <span className='truncate text-xs'>{detail}</span>
                  </div>
                </div>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuGroup>
                {me?.user.platform_role && area === 'school' && (
                  <DropdownMenuItem asChild>
                    <Link to='/admin'>
                      <Gauge />
                      {t('admin.title')}
                    </Link>
                  </DropdownMenuItem>
                )}
                <DropdownMenuItem asChild>
                  <Link to={links.security}>
                    <ShieldCheck />
                    {t('nav.security')}
                  </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                  <Link to={links.appearance}>
                    <Palette />
                    {t('nav.appearance')}
                  </Link>
                </DropdownMenuItem>
              </DropdownMenuGroup>
              <SchoolToolsMenu onFeedback={feedback.open} />
              <DropdownMenuSeparator />
              <DropdownMenuItem
                variant='destructive'
                onClick={() => setOpen(true)}
              >
                <LogOut />
                {t('auth.signOut')}
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </SidebarMenuItem>
      </SidebarMenu>

      <SignOutDialog open={!!open} onOpenChange={setOpen} />
      {feedback.dialog}
    </>
  )
}
