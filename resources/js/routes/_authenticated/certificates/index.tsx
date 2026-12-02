import { createFileRoute } from '@tanstack/react-router'
import { CertificatesPage } from '@/modules/certificates'
import { requireModule } from '@/lib/route-guards'

export const Route = createFileRoute('/_authenticated/certificates/')({
  beforeLoad: ({ context }) =>
    requireModule(context.queryClient, 'certificates', 'certificates.view'),
  component: CertificatesPage,
})
