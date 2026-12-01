import { useNavigate } from '@tanstack/react-router'
import { Check, ChevronsUpDown } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Logo } from '@/assets/logo'
import { useMe, useSessionActions } from '@/lib/session'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import {
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
  useSidebar,
} from '@/components/ui/sidebar'

/** The "team switcher" of shadcn-admin: here it switches between the person's schools. */
export function SchoolSwitcher() {
  const { t } = useTranslation()
  const { isMobile } = useSidebar()
  const me = useMe()
  const navigate = useNavigate()
  const { chooseSchool } = useSessionActions()
  const schools = me?.schools ?? []
  const current = schools.find((s) => s.id === me?.current_school)

  const button = (
    <SidebarMenuButton
      size='lg'
      className='data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground'
    >
      <div className='flex aspect-square size-8 items-center justify-center'>
        <Logo className='size-8' />
      </div>
      <div className='grid flex-1 text-start text-sm leading-tight'>
        <span className='truncate font-semibold'>
          {current?.name ?? t('app.name')}
        </span>
        <span className='truncate text-xs'>{t('app.name')}</span>
      </div>
      {schools.length > 1 && <ChevronsUpDown className='ms-auto' />}
    </SidebarMenuButton>
  )

  return (
    <SidebarMenu>
      <SidebarMenuItem>
        {schools.length > 1 ? (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>{button}</DropdownMenuTrigger>
            <DropdownMenuContent
              className='w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg'
              align='start'
              side={isMobile ? 'bottom' : 'right'}
              sideOffset={4}
            >
              <DropdownMenuLabel className='text-xs text-muted-foreground'>
                {t('school.switch')}
              </DropdownMenuLabel>
              {schools.map((school) => (
                <DropdownMenuItem
                  key={school.id}
                  className='gap-2 p-2'
                  onClick={() =>
                    void chooseSchool(school.id).then(() =>
                      navigate({ to: '/' })
                    )
                  }
                >
                  <div className='flex size-6 items-center justify-center rounded-sm border text-xs font-semibold'>
                    {school.code.slice(0, 2)}
                  </div>
                  {school.name}
                  {school.id === me?.current_school && (
                    <Check className='ms-auto size-4' />
                  )}
                </DropdownMenuItem>
              ))}
            </DropdownMenuContent>
          </DropdownMenu>
        ) : (
          button
        )}
      </SidebarMenuItem>
    </SidebarMenu>
  )
}
