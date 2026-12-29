import { createFileRoute } from '@tanstack/react-router'
import { MyPayslipsPage } from '@/modules/payroll/mine'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/payslips/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'payroll', 'payroll.own'),
  component: MyPayslipsPage,
})
