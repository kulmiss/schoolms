import { AuthenticatedLayout } from './authenticated-layout'

/** The shadcn-admin shell with the Super Admin menu. */
export function AdminLayout() {
  return <AuthenticatedLayout area='admin' />
}
