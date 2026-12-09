import { useNavigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { useSessionActions } from '@/lib/session'
import { ConfirmDialog } from '@/components/confirm-dialog'

interface SignOutDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
}

export function SignOutDialog({ open, onOpenChange }: SignOutDialogProps) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { signOut } = useSessionActions()

  return (
    <ConfirmDialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('auth.signOut')}
      desc={t('auth.signOutConfirm')}
      confirmText={t('auth.signOut')}
      cancelBtnText={t('app.cancel')}
      destructive
      handleConfirm={() =>
        void signOut().then(() => navigate({ to: '/sign-in', replace: true }))
      }
      className='sm:max-w-sm'
    />
  )
}
