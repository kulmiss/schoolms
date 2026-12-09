import { z } from 'zod'
import { createFileRoute } from '@tanstack/react-router'
import { AttendancePage } from '@/modules/attendance'
import { requireModule } from '@/lib/route-guards'

const id = z
  .string()
  .regex(/^[0-9a-z]{26}$/i)
  .optional()
  .catch(undefined)

export const Route = createFileRoute('/_authenticated/attendance/')({
  // Opened from "Today" with the class (and lesson) already chosen.
  validateSearch: z.object({
    section: id,
    lesson: id,
    date: z
      .string()
      .regex(/^\d{4}-\d{2}-\d{2}$/)
      .optional()
      .catch(undefined),
  }),
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'attendance', 'attendance.view'),
  component: AttendancePage,
})
