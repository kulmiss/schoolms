import { createFileRoute } from '@tanstack/react-router'
import { WhatsNewPage } from '@/features/tools/whats-new-page'

export const Route = createFileRoute('/_authenticated/whats-new')({
  component: WhatsNewPage,
})
