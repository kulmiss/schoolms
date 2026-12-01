import { useTranslation } from 'react-i18next'
import { Badge } from '@/components/ui/badge'
import { type SchoolStatus } from './types'

export function StatusBadge({ status }: { status: SchoolStatus }) {
  const { t } = useTranslation()
  const variant =
    status === 'active'
      ? 'secondary'
      : status === 'read_only'
        ? 'outline'
        : 'destructive'
  return <Badge variant={variant}>{t(`admin.status.${status}`)}</Badge>
}
