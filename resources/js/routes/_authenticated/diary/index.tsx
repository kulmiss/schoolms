import { z } from 'zod'
import { createFileRoute } from '@tanstack/react-router'
import { DiaryPage } from '@/modules/diary'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/diary/')({
  // Opened from "Today" with the lesson already chosen.
  validateSearch: z.object({
    lesson: z
      .string()
      .regex(/^[0-9a-z]{26}$/i)
      .optional()
      .catch(undefined),
    date: z
      .string()
      .regex(/^\d{4}-\d{2}-\d{2}$/)
      .optional()
      .catch(undefined),
  }),
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'diary', 'diary.write'),
  component: DiaryPage,
})
