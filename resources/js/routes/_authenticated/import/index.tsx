import { createFileRoute } from '@tanstack/react-router'
import { ImportPage } from '@/modules/imports'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/import/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'imports', 'imports.use'),
  component: ImportPage,
})
