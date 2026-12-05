import { useState } from 'react'
import { useMe } from '@/lib/session'
import { useArea } from '@/context/area-provider'
import { FeedbackDialog } from '@/features/tools/feedback-dialog'

/** Unread "What's new" posts, for a dot on the menu button (school area only). */
export function useWhatsNewUnread(): number {
  const area = useArea()
  const me = useMe()
  return area === 'school' && me?.school != null ? (me.whats_new ?? 0) : 0
}

/** The feedback dialog with its open state, for the two person menus. */
export function useFeedbackDialog() {
  const [open, setOpen] = useState(false)
  return {
    open: () => setOpen(true),
    dialog: <FeedbackDialog open={open} onOpenChange={setOpen} />,
  }
}
