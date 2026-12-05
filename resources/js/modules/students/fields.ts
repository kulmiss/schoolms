import { useMemo } from 'react'
import { useTranslation } from 'react-i18next'
import { zonedParts } from '@/lib/dates'
import { useSchoolFormat } from '@/lib/session'
import { type EntityField, type FieldValue } from '@/components/entity-dialog'
import { useFormOptions } from './api'

const pad = (n: number, w = 2) => String(n).padStart(w, '0')

export function useToday(): string {
  const { timezone } = useSchoolFormat()
  return useMemo(() => {
    const p = zonedParts(new Date().toISOString(), timezone)
    return `${pad(p.year, 4)}-${pad(p.month)}-${pad(p.day)}`
  }, [timezone])
}

/** Fields of the student form (add and edit share them). */
export function useStudentFields(withPlacement: boolean): EntityField[] {
  const { t } = useTranslation()
  const options = useFormOptions()
  const can = options.data?.can
  return [
    ...(options.data?.id_mode === 'manual'
      ? [{ name: 'student_no', label: t('students.number') }]
      : []),
    { name: 'first_name', label: t('students.firstName'), autoComplete: 'off' },
    { name: 'middle_name', label: t('students.middleName') },
    { name: 'last_name', label: t('students.lastName') },
    {
      name: 'gender',
      label: t('students.gender'),
      type: 'select',
      optional: true,
      noneLabel: t('students.notGiven'),
      options: [
        { value: 'female', label: t('students.genders.female') },
        { value: 'male', label: t('students.genders.male') },
      ],
    },
    { name: 'date_of_birth', label: t('students.dateOfBirth'), type: 'date' },
    { name: 'admitted_on', label: t('students.admittedOn'), type: 'date' },
    ...(withPlacement && options.data?.current_year
      ? [
          {
            name: 'section',
            label: t('students.sectionIn', {
              year: options.data.current_year.name,
            }),
            type: 'select' as const,
            optional: true,
            noneLabel: t('students.later'),
            options: options.data.sections.map((s) => ({
              value: s.id,
              label: s.branch ? `${s.name} · ${s.branch}` : s.name,
            })),
          },
        ]
      : []),
    ...(can?.edit_contact
      ? [
          { name: 'phone', label: t('students.phone') },
          { name: 'email', label: t('students.email') },
          {
            name: 'address',
            label: t('students.address'),
            type: 'textarea' as const,
          },
        ]
      : []),
    ...(can?.edit_identity
      ? [{ name: 'national_id', label: t('students.nationalId') }]
      : []),
  ]
}

/** Values without the empty ones (protected fields the person may not fill are never sent). */
export function cleanValues(
  values: Record<string, FieldValue | null>,
  fields: EntityField[]
): Record<string, FieldValue | null> {
  const allowed = new Set(fields.map((f) => f.name))
  return Object.fromEntries(
    Object.entries(values).filter(([k]) => allowed.has(k))
  )
}
