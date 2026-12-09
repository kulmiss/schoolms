import { Link } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'
import { useArea } from '@/context/area-provider'
import useDialogState from '@/hooks/use-dialog-state'
import { useFeedbackDialog, useWhatsNewUnread } from '@/hooks/use-school-tools'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { useAccountLinks } from '@/components/layout/data/use-area-nav'
import { UserAvatar } from '@/components/layout/user-avatar'
import { SchoolToolsMenu } from '@/components/school-tools-menu'
import { SignOutDialog } from '@/components/sign-out-dialog'

export function ProfileDropdown() {
  const area = useArea()
  const links = useAccountLinks()
  const { t } = useTranslation()
  const [open, setOpen] = useDialogState()
  const me = useMe()
  const name = me?.user.name ?? ''
  const feedback = useFeedbackDialog()
  const unread = useWhatsNewUnread()

  return (
    <>
      <DropdownMenu modal={false}>
        <DropdownMenuTrigger asChild>
          <Button
            variant='ghost'
            className='relative h-8 w-8 rounded-full'
            aria-label={name}
          >
            <UserAvatar name={name} className='h-8 w-8' />
            {unread > 0 && (
              <span
                className='absolute -end-0.5 -top-0.5 size-2.5 rounded-full bg-primary ring-2 ring-background'
                aria-hidden
              />
            )}
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent className='w-56' align='end' forceMount>
          <DropdownMenuLabel className='font-normal'>
            <div className='flex flex-col gap-1.5'>
              <p className='text-sm leading-none font-medium'>{name}</p>
              <p className='text-xs leading-none text-muted-foreground'>
                {me?.user.email ?? me?.user.username}
              </p>
            </div>
          </DropdownMenuLabel>
          <DropdownMenuSeparator />
          <DropdownMenuGroup>
            {me?.user.platform_role && area === 'school' && (
              <DropdownMenuItem asChild>
                <Link to='/admin'>{t('admin.title')}</Link>
              </DropdownMenuItem>
            )}
            <DropdownMenuItem asChild>
              <Link to={links.account}>{t('nav.account')}</Link>
            </DropdownMenuItem>
            <DropdownMenuItem asChild>
              <Link to={links.security}>{t('nav.security')}</Link>
            </DropdownMenuItem>
            <DropdownMenuItem asChild>
              <Link to={links.appearance}>{t('nav.appearance')}</Link>
            </DropdownMenuItem>
          </DropdownMenuGroup>
          <SchoolToolsMenu onFeedback={feedback.open} />
          <DropdownMenuSeparator />
          <DropdownMenuItem variant='destructive' onClick={() => setOpen(true)}>
            {t('auth.signOut')}
          </DropdownMenuItem>
        </DropdownMenuContent>
      </DropdownMenu>

      <SignOutDialog open={!!open} onOpenChange={setOpen} />
      {feedback.dialog}
    </>
  )
}
