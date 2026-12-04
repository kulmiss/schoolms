import { Link } from '@tanstack/react-router'
import { Megaphone, MessageSquare } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useMe } from '@/lib/session'
import { useArea } from '@/context/area-provider'
import { useWhatsNewUnread } from '@/hooks/use-school-tools'
import {
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu'

/**
 * "What's new" and "Send feedback" in the person's menu (brief). Only in a school.
 * The feedback dialog is opened by the caller, outside the menu, so it stays open.
 */
export function SchoolToolsMenu({ onFeedback }: { onFeedback: () => void }) {
  const { t } = useTranslation()
  const area = useArea()
  const me = useMe()
  const unread = useWhatsNewUnread()

  if (area !== 'school' || me?.school == null) return null

  return (
    <>
      <DropdownMenuSeparator />
      <DropdownMenuGroup>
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
