import { Link } from '@tanstack/react-router'
import {
  Compass,
  LifeBuoy,
  ListChecks,
  Megaphone,
  MessageCircle,
  MessageSquare,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'
import { useArea } from '@/context/area-provider'
import { useWhatsNewUnread } from '@/hooks/use-school-tools'
import {
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu'
import {
  startTour,
  useOnboarding,
  useSaveOnboarding,
} from '@/features/onboarding/onboarding-api'

/**
 * Help (brief §3), "What's new" and "Send feedback" in the person's menu. Only in a school.
 * The feedback dialog is opened by the caller, outside the menu, so it stays open.
 */
export function SchoolToolsMenu({ onFeedback }: { onFeedback: () => void }) {
  const { t } = useTranslation()
  const area = useArea()
  const me = useMe()
  const unread = useWhatsNewUnread()
  const inSchool = area === 'school' && me?.school != null
  const onboarding = useOnboarding(inSchool)
  const save = useSaveOnboarding()
  const whatsapp = me?.support?.whatsapp ?? ''

  if (!inSchool) return null

  return (
    <>
      <DropdownMenuSeparator />
      <DropdownMenuGroup>
        <DropdownMenuItem asChild>
          <a href='/help' target='_blank' rel='noopener'>
            <LifeBuoy />
            {t('help.centre')}
          </a>
        </DropdownMenuItem>
        <DropdownMenuItem onClick={startTour}>
          <Compass />
          {t('help.tour')}
        </DropdownMenuItem>
        {onboarding.data?.hidden && (
          <DropdownMenuItem onClick={() => save.mutate({ hidden: false })}>
            <ListChecks />
            {t('onboarding.showAgain')}
          </DropdownMenuItem>
        )}
        {whatsapp !== '' && (
          <DropdownMenuItem asChild>
            <a
              href={`https://wa.me/${whatsapp}`}
              target='_blank'
              rel='noopener'
            >
              <MessageCircle />
              {t('help.whatsapp')}
            </a>
          </DropdownMenuItem>
        )}
        <DropdownMenuItem asChild>
          <Link to='/whats-new'>
            <Megaphone />
            {t('whatsNew.title')}
            {unread > 0 && (
              <span className='ms-auto rounded-full bg-primary px-1.5 text-xs text-primary-foreground'>
                {unread}
              </span>
            )}
          </Link>
        </DropdownMenuItem>
        <DropdownMenuItem onClick={onFeedback}>
          <MessageSquare />
          {t('feedback.title')}
        </DropdownMenuItem>
      </DropdownMenuGroup>
    </>
  )
}
