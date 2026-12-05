import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Link, useParams } from '@tanstack/react-router'
import { ArrowLeft, Plus, Trash2 } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, put } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { EntityDialog, type FieldValue } from '@/components/entity-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PrivateDocuments } from '@/components/private-documents'
import {
  EMPLOYMENT_TYPES,
  type Qualification,
  STAFF_DOCUMENT_TYPES,
  type StaffMember,
  useStaffMember,
} from './api'
import { Teaching } from './teaching'

export function StaffProfilePage() {
  const { id } = useParams({ from: '/_authenticated/staff/$id' })
  return <StaffProfile key={id} id={id} />
}

function StaffProfile({ id }: { id: string }) {
  const { t } = useTranslation()
  const member = useStaffMember(id)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <Link
          to='/staff'
          className='flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground'
        >
          <ArrowLeft className='size-4' /> {t('staff.title')}
        </Link>
        {member.isError ? (
          <p className='text-muted-foreground'>{t('staff.notFound')}</p>
        ) : !member.data ? (
          <p className='text-muted-foreground'>{t('app.loading')}</p>
        ) : (
          <Profile member={member.data} />
        )}
      </Main>
    </>
  )
}

type Dialogs = 'work' | 'personal' | 'bank' | 'qualifications' | null

function Profile({ member }: { member: StaffMember }) {
  const { t } = useTranslation()
  const { day } = useDates()
  const client = useQueryClient()
  const [dialog, setDialog] = useState<Dialogs>(null)

  const refresh = async (fresh?: StaffMember) => {
    if (fresh) client.setQueryData(['staff', 'one', member.id], fresh)
    await client.invalidateQueries({ queryKey: ['staff'] })
  }
  const save = async (
    path: string,
    values: Record<string, FieldValue | null>
  ) => refresh(await put<StaffMember>(path, values))

  const close = (o: boolean) => !o && setDialog(null)
  const dash = (v: string | null | undefined) => (v ? v : '—')

  return (
    <>
      <div>
        <h1 className='text-2xl font-bold tracking-tight'>{member.name}</h1>
        <p className='flex flex-wrap items-center gap-2 text-muted-foreground'>
          <span>{member.staff_no}</span>
          {member.job_title && (
            <>
              <span>·</span>
              <span>{member.job_title}</span>
            </>
          )}
          {member.roles.map((r) => (
            <Badge key={r} variant='secondary'>
              {r}
            </Badge>
          ))}
        </p>
      </div>

      <Tabs defaultValue='details' className='gap-4'>
        <TabsList className='max-w-full justify-start overflow-x-auto'>
          <TabsTrigger value='details'>{t('staff.tabs.details')}</TabsTrigger>
          <TabsTrigger value='teaching'>{t('staff.tabs.teaching')}</TabsTrigger>
          {member.bank && (
            <TabsTrigger value='bank'>{t('staff.tabs.bank')}</TabsTrigger>
          )}
          {member.documents && (
            <TabsTrigger value='documents'>
              {t('staff.tabs.documents')}
            </TabsTrigger>
          )}
        </TabsList>

        <TabsContent value='details' className='grid gap-4 md:grid-cols-2'>
          <Card>
            <CardHeader className='flex flex-row items-center justify-between gap-2'>
              <CardTitle>{t('staff.work')}</CardTitle>
              {member.can.manage && (
                <Button
                  variant='outline'
                  size='sm'
                  onClick={() => setDialog('work')}
                >
                  {t('app.edit')}
                </Button>
              )}
            </CardHeader>
            <CardContent>
              <dl className='grid gap-3 sm:grid-cols-2'>
                <Item label={t('staff.jobTitle')}>
                  {dash(member.job_title)}
                </Item>
                <Item label={t('staff.department')}>
                  {dash(member.department)}
                </Item>
                <Item label={t('staff.employment')}>
                  {member.employment_type
                    ? t(`staff.employments.${member.employment_type}`)
                    : '—'}
                </Item>
                <Item label={t('staff.gender')}>
                  {member.gender ? t(`students.genders.${member.gender}`) : '—'}
                </Item>
                <Item label={t('staff.startedOn')}>
                  {member.started_on ? day(member.started_on) : '—'}
                </Item>
                <Item label={t('staff.endedOn')}>
                  {member.ended_on ? day(member.ended_on) : '—'}
                </Item>
                {(member.email ?? member.phone) && (
                  <>
                    <Item label={t('students.email')}>
                      {dash(member.email)}
                    </Item>
                    <Item label={t('students.phone')}>
                      {dash(member.phone)}
                    </Item>
                  </>
                )}
              </dl>
            </CardContent>
          </Card>

          {member.personal && (
            <Card>
              <CardHeader className='flex flex-row items-center justify-between gap-2'>
                <CardTitle>{t('staff.personal')}</CardTitle>
                {member.can.edit_personal && (
                  <Button
                    variant='outline'
                    size='sm'
                    onClick={() => setDialog('personal')}
                  >
                    {t('app.edit')}
                  </Button>
                )}
              </CardHeader>
              <CardContent>
                <dl className='grid gap-3 sm:grid-cols-2'>
                  <Item label={t('students.dateOfBirth')}>
                    {member.personal.date_of_birth
                      ? day(member.personal.date_of_birth)
                      : '—'}
                  </Item>
                  <Item label={t('students.nationalId')}>
                    {dash(member.personal.national_id)}
                  </Item>
                  <Item label={t('students.address')}>
                    {dash(member.personal.address)}
                  </Item>
                  <Item label={t('staff.emergency')}>
                    {member.personal.emergency_name
                      ? `${member.personal.emergency_name}${member.personal.emergency_relation ? ` (${member.personal.emergency_relation})` : ''}`
                      : '—'}
                    {member.personal.emergency_phone && (
                      <a
                        href={`tel:${member.personal.emergency_phone}`}
                        className='block underline-offset-4 hover:underline'
                      >
                        {member.personal.emergency_phone}
                      </a>
                    )}
                  </Item>
                </dl>
              </CardContent>
            </Card>
          )}

          <Card>
            <CardHeader className='flex flex-row items-center justify-between gap-2'>
              <CardTitle>{t('staff.qualifications')}</CardTitle>
              {member.can.manage && (
                <Button
                  variant='outline'
                  size='sm'
                  onClick={() => setDialog('qualifications')}
                >
                  {t('app.edit')}
                </Button>
              )}
            </CardHeader>
            <CardContent>
              {member.qualifications.length === 0 ? (
                <p className='text-muted-foreground'>
                  {t('staff.noQualifications')}
                </p>
              ) : (
                <ul className='space-y-2'>
                  {member.qualifications.map((q, i) => (
                    <li key={`${q.title}-${i}`}>
                      <p className='font-medium'>{q.title}</p>
                      <p className='text-sm text-muted-foreground'>
                        {[q.institution, q.year].filter(Boolean).join(' · ')}
                      </p>
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value='teaching'>
          <Teaching id={member.id} canManage={member.can.manage_teaching} />
        </TabsContent>

        {member.bank && (
          <TabsContent value='bank'>
            <Card className='max-w-xl'>
              <CardHeader className='flex flex-row items-center justify-between gap-2'>
                <CardTitle>{t('staff.bank.title')}</CardTitle>
                {member.can.edit_bank && (
                  <Button
                    variant='outline'
                    size='sm'
                    onClick={() => setDialog('bank')}
                  >
                    {t('app.edit')}
                  </Button>
                )}
              </CardHeader>
              <CardContent>
                <dl className='grid gap-3 sm:grid-cols-2'>
                  <Item label={t('staff.bank.bank_name')}>
                    {dash(member.bank.bank_name)}
                  </Item>
                  <Item label={t('staff.bank.branch_name')}>
                    {dash(member.bank.branch_name)}
                  </Item>
                  <Item label={t('staff.bank.account_name')}>
                    {dash(member.bank.account_name)}
                  </Item>
                  <Item label={t('staff.bank.account_number')}>
                    {dash(member.bank.account_number)}
                  </Item>
                  <Item label={t('staff.bank.mobile_money')}>
                    {dash(member.bank.mobile_money)}
                  </Item>
                </dl>
                <p className='mt-4 text-xs text-muted-foreground'>
                  {t('staff.bank.private')}
                </p>
              </CardContent>
            </Card>
          </TabsContent>
        )}

        {member.documents && (
          <TabsContent value='documents'>
            <PrivateDocuments
              documents={member.documents}
              canEdit={member.can.edit_documents}
              types={STAFF_DOCUMENT_TYPES}
              typeLabel={(type) => t(`staff.documentTypes.${type}`)}
              uploadPath={`/staff/${member.id}/documents`}
              downloadPath={(id) => `/staff-documents/${id}/download`}
              deletePath={(id) => `/staff-documents/${id}`}
              datedTypes={['contract']}
              onChanged={() => refresh()}
            />
          </TabsContent>
        )}
      </Tabs>

      <EntityDialog
        open={dialog === 'work'}
        onOpenChange={close}
        title={t('staff.work')}
        fields={[
          { name: 'job_title', label: t('staff.jobTitle') },
          { name: 'department', label: t('staff.department') },
          {
            name: 'employment_type',
            label: t('staff.employment'),
            type: 'select',
            optional: true,
            noneLabel: t('students.notGiven'),
            options: EMPLOYMENT_TYPES.map((e) => ({
              value: e,
              label: t(`staff.employments.${e}`),
            })),
          },
          {
            name: 'gender',
            label: t('staff.gender'),
            type: 'select',
            optional: true,
            noneLabel: t('students.notGiven'),
            options: [
              { value: 'female', label: t('students.genders.female') },
              { value: 'male', label: t('students.genders.male') },
            ],
          },
          { name: 'started_on', label: t('staff.startedOn'), type: 'date' },
          { name: 'ended_on', label: t('staff.endedOn'), type: 'date' },
        ]}
        initial={{
          job_title: member.job_title ?? '',
          department: member.department ?? '',
          employment_type: member.employment_type ?? '',
          gender: member.gender ?? '',
          started_on: member.started_on ?? '',
          ended_on: member.ended_on ?? '',
        }}
        submitText={t('app.save')}
        onSubmit={(values) => save(`/staff/${member.id}`, values)}
      />
      {member.personal && (
        <EntityDialog
          open={dialog === 'personal'}
          onOpenChange={close}
          title={t('staff.personal')}
          fields={[
            {
              name: 'date_of_birth',
              label: t('students.dateOfBirth'),
              type: 'date',
            },
            { name: 'national_id', label: t('students.nationalId') },
            { name: 'address', label: t('students.address'), type: 'textarea' },
            { name: 'emergency_name', label: t('staff.emergencyName') },
            { name: 'emergency_relation', label: t('staff.emergencyRelation') },
            { name: 'emergency_phone', label: t('staff.emergencyPhone') },
          ]}
          initial={{
            date_of_birth: member.personal.date_of_birth ?? '',
            national_id: member.personal.national_id ?? '',
            address: member.personal.address ?? '',
            emergency_name: member.personal.emergency_name ?? '',
            emergency_relation: member.personal.emergency_relation ?? '',
            emergency_phone: member.personal.emergency_phone ?? '',
          }}
          submitText={t('app.save')}
          onSubmit={(values) => save(`/staff/${member.id}`, values)}
        />
      )}
      {member.bank && (
        <EntityDialog
          open={dialog === 'bank'}
          onOpenChange={close}
          title={t('staff.bank.title')}
          description={t('staff.bank.private')}
          fields={(
            [
              'bank_name',
              'branch_name',
              'account_name',
              'account_number',
              'mobile_money',
            ] as const
          ).map((k) => ({
            name: k,
            label: t(`staff.bank.${k}`),
            autoComplete: 'off',
          }))}
          initial={{
            bank_name: member.bank.bank_name ?? '',
            branch_name: member.bank.branch_name ?? '',
            account_name: member.bank.account_name ?? '',
            account_number: member.bank.account_number ?? '',
            mobile_money: member.bank.mobile_money ?? '',
          }}
          submitText={t('app.save')}
          onSubmit={(values) => save(`/staff/${member.id}/bank`, values)}
        />
      )}
      {dialog === 'qualifications' && (
        <QualificationsDialog
          member={member}
          onClose={() => setDialog(null)}
          onSaved={refresh}
        />
      )}
    </>
  )
}

function QualificationsDialog({
  member,
  onClose,
  onSaved,
}: {
  member: StaffMember
  onClose: () => void
  onSaved: (fresh: StaffMember) => Promise<void>
}) {
  const { t } = useTranslation()
  const [rows, setRows] = useState<
    { title: string; institution: string; year: string }[]
  >(
    member.qualifications.map((q: Qualification) => ({
      title: q.title,
      institution: q.institution ?? '',
      year: q.year === null ? '' : String(q.year),
    }))
  )
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  const set = (
    i: number,
    key: 'title' | 'institution' | 'year',
    value: string
  ) =>
    setRows((r) =>
      r.map((row, j) => (j === i ? { ...row, [key]: value } : row))
    )

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    setBusy(true)
    setErrors({})
    // Empty rows are dropped first, so error messages line up with the rows on screen.
    const kept = rows.filter(
      (r) =>
        r.title.trim() !== '' || r.institution.trim() !== '' || r.year !== ''
    )
    setRows(kept)
    try {
      const fresh = await put<StaffMember>(`/staff/${member.id}`, {
        qualifications: kept.map((r) => ({
          title: r.title,
          institution: r.institution === '' ? null : r.institution,
          year: r.year === '' ? null : Number(r.year),
        })),
      })
      await onSaved(fresh)
      onClose()
    } catch (err) {
      if (err instanceof ApiError && Object.keys(err.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(err.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      } else {
        toast.error(err instanceof ApiError ? err.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className='max-h-[90svh] overflow-y-auto'>
        <form
          onSubmit={(e) => void submit(e)}
          noValidate
          className='grid gap-4'
        >
          <DialogHeader>
            <DialogTitle>{t('staff.qualifications')}</DialogTitle>
            <DialogDescription>
              {t('staff.qualificationsHelp')}
            </DialogDescription>
          </DialogHeader>
          {rows.map((row, i) => (
            <fieldset key={i} className='grid gap-2 rounded-md border p-3'>
              <legend className='sr-only'>
                {t('staff.qualificationN', { n: i + 1 })}
              </legend>
              <div className='grid gap-1'>
                <Label htmlFor={`q-title-${i}`}>
                  {t('staff.qualificationTitle')}
                </Label>
                <Input
                  id={`q-title-${i}`}
                  value={row.title}
                  maxLength={120}
                  onChange={(e) => set(i, 'title', e.target.value)}
                />
                {errors[`qualifications.${i}.title`] && (
                  <p className='text-sm text-destructive'>
                    {errors[`qualifications.${i}.title`]}
                  </p>
                )}
              </div>
              <div className='grid gap-2 sm:grid-cols-[1fr_7rem]'>
                <div className='grid gap-1'>
                  <Label htmlFor={`q-inst-${i}`}>
                    {t('staff.institution')}
                  </Label>
                  <Input
                    id={`q-inst-${i}`}
                    value={row.institution}
                    maxLength={120}
                    onChange={(e) => set(i, 'institution', e.target.value)}
                  />
                </div>
                <div className='grid gap-1'>
                  <Label htmlFor={`q-year-${i}`}>{t('staff.year')}</Label>
                  <Input
                    id={`q-year-${i}`}
                    inputMode='numeric'
                    value={row.year}
                    maxLength={4}
                    onChange={(e) =>
                      set(i, 'year', e.target.value.replace(/\D/g, ''))
                    }
                  />
                  {errors[`qualifications.${i}.year`] && (
                    <p className='text-sm text-destructive'>
                      {errors[`qualifications.${i}.year`]}
                    </p>
                  )}
                </div>
              </div>
              <Button
                type='button'
                variant='ghost'
                size='sm'
                className='justify-self-start'
                onClick={() => setRows((r) => r.filter((_, j) => j !== i))}
              >
                <Trash2 /> {t('staff.removeQualification')}
              </Button>
            </fieldset>
          ))}
          <Button
            type='button'
            variant='outline'
            className='justify-self-start'
            disabled={rows.length >= 20}
            onClick={() =>
              setRows((r) => [...r, { title: '', institution: '', year: '' }])
            }
          >
            <Plus /> {t('staff.addQualification')}
          </Button>
          <DialogFooter>
            <Button type='button' variant='outline' onClick={onClose}>
              {t('app.cancel')}
            </Button>
            <Button type='submit' disabled={busy}>
              {t('app.save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}

function Item({
  label,
  children,
}: {
  label: string
  children: React.ReactNode
}) {
  return (
    <div>
      <dt className='text-sm text-muted-foreground'>{label}</dt>
      <dd className='break-words'>{children}</dd>
    </div>
  )
}
