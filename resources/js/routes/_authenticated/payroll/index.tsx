import { createFileRoute } from '@tanstack/react-router'
import { PayrollPage } from '@/modules/payroll'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/payroll/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'payroll', 'payroll.manage'),
  component: PayrollPage,
})
