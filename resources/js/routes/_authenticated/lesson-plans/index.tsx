import { createFileRoute } from '@tanstack/react-router'
import { LessonPlansPage } from '@/modules/lessonplans'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/lesson-plans/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'lessonplans', 'lessonplans.write'),
  component: LessonPlansPage,
})
