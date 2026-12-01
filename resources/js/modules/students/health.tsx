import { useState } from 'react'
import { HeartPulse } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { put } from '@/lib/api'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { EntityDialog } from '@/components/entity-dialog'
import { BLOOD_GROUPS, type Medical, type Student } from './api'

const TEXTS = ['allergies', 'conditions', 'medications', 'notes'] as const

/** A small red sign next to the name when there are allergies or conditions. */
export function MedicalAlert({ medical }: { medical: Medical | null }) {
  const { t } = useTranslation()
  if (!medical?.has_alert) return null
  return (
    <Badge variant='destructive'>
      <HeartPulse /> {t('health.alert')}
    </Badge>
  )
}

export function Health({
  student,
  onChanged,
}: {
  student: Student
  onChanged: (fresh?: Student) => Promise<unknown>
}) {
  const { t } = useTranslation()
  const [editing, setEditing] = useState(false)
  const medical = student.medical
  if (!medical) return null
  const alertOnly = student.can.medical_alert_only

  return (
    <Card>
      <CardHeader className='flex flex-row items-center justify-between gap-2'>
        <CardTitle className='flex items-center gap-2'>
          {t('health.title')} <MedicalAlert medical={medical} />
        </CardTitle>
        {student.can.edit_medical && (
          <Button variant='outline' size='sm' onClick={() => setEditing(true)}>
            {t('app.edit')}
          </Button>
        )}
      </CardHeader>
      <CardContent>
        <dl className='grid gap-x-6 gap-y-3 sm:grid-cols-2'>
          {!alertOnly && (
            <div>
              <dt className='text-sm text-muted-foreground'>
                {t('health.blood_group')}
              </dt>
              <dd>{medical.blood_group ?? '—'}</dd>
            </div>
          )}
          {(alertOnly ? (['allergies', 'conditions'] as const) : TEXTS).map(
            (key) => (
              <div key={key}>
                <dt className='text-sm text-muted-foreground'>
                  {t(`health.${key}`)}
                </dt>
                <dd className='break-words whitespace-pre-line'>
                  {medical[key] ?? '—'}
                </dd>
              </div>
            )
          )}
        </dl>
        <p className='mt-4 text-xs text-muted-foreground'>
          {alertOnly ? t('health.alertOnly') : t('health.private')}
        </p>
      </CardContent>
      <EntityDialog
        open={editing}
        onOpenChange={setEditing}
        title={t('health.edit', { name: student.name })}
        description={t('health.private')}
        fields={[
          {
            name: 'blood_group',
            label: t('health.blood_group'),
            type: 'select',
            optional: true,
            noneLabel: t('health.unknown'),
            options: BLOOD_GROUPS.map((g) => ({ value: g, label: g })),
          },
          ...TEXTS.map((key) => ({
            name: key,
            label: t(`health.${key}`),
            type: 'textarea' as const,
            hint: key === 'allergies' ? t('health.allergiesHint') : undefined,
          })),
        ]}
        initial={{
          blood_group: medical.blood_group ?? '',
          allergies: medical.allergies ?? '',
          conditions: medical.conditions ?? '',
          medications: medical.medications ?? '',
          notes: medical.notes ?? '',
        }}
        submitText={t('app.save')}
        onSubmit={async (values) => {
          await put(`/students/${student.id}/medical`, values)
          await onChanged()
        }}
      />
    </Card>
  )
}
