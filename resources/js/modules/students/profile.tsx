import { Suspense, useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import { Link, useNavigate, useParams } from '@tanstack/react-router'
import { ArrowLeft, MoreHorizontal } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, post, put } from '@/lib/api'
import { studentTabsFor } from '@/lib/extensions'
import { useCan, useMe } from '@/lib/session'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { ConfirmDialog } from '@/components/confirm-dialog'
import { EntityDialog, type FieldValue } from '@/components/entity-dialog'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { type Student, useFormOptions, useStudent } from './api'
import { Documents } from './documents'
import { Family } from './family'
import { cleanValues, useStudentFields, useToday } from './fields'
import { Guardians } from './guardians'
import { Health, MedicalAlert } from './health'
import { StatusBadge } from './list'
import { StudentPhoto } from './photo'

type Dialog =
  'edit' | 'move' | 'leave' | 'rejoin' | 'delete' | 'electives' | null

export function StudentProfilePage() {
  const { id } = useParams({ from: '/_authenticated/students/$id' })
  // A new key gives each student a fresh view (open dialogs and tabs reset).
  return <StudentProfile key={id} id={id} />
}

function StudentProfile({ id }: { id: string }) {
  const { t } = useTranslation()
  const student = useStudent(id)

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <Link
          to='/students'
          className='flex w-fit items-center gap-1 text-sm text-muted-foreground hover:text-foreground'
        >
          <ArrowLeft className='size-4' /> {t('students.title')}
        </Link>
        {student.isError ? (
          <p className='text-muted-foreground'>{t('students.notFound')}</p>
        ) : !student.data ? (
          <p className='text-muted-foreground'>{t('app.loading')}</p>
        ) : (
          <Profile student={student.data} />
        )}
      </Main>
    </>
  )
}

function Profile({ student }: { student: Student }) {
  const { t } = useTranslation()
  const { day } = useDates()
  const canManage = useCan()('students.manage')
  const extraTabs = studentTabsFor(useMe())
  const client = useQueryClient()
  const navigate = useNavigate()
  const today = useToday()
  const options = useFormOptions()
  const editFields = useStudentFields(false)
  const [dialog, setDialog] = useState<Dialog>(null)

  const refresh = (fresh?: Student) => {
    if (fresh) client.setQueryData(['students', 'one', student.id], fresh)
    return client.invalidateQueries({ queryKey: ['students'] })
  }

  const run = (work: () => Promise<unknown>) =>
    work().catch((e: unknown) =>
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    )

  const sections = (options.data?.sections ?? []).map((s) => ({
    value: s.id,
    label: s.branch ? `${s.name} · ${s.branch}` : s.name,
  }))

  return (
    <>
      <div className='flex flex-wrap items-start justify-between gap-2'>
        <div className='flex items-center gap-4'>
          <StudentPhoto
            student={student}
            canManage={canManage}
            onChanged={refresh}
          />
          <div>
            <h1 className='text-2xl font-bold tracking-tight'>
              {student.name}
            </h1>
            <p className='flex flex-wrap items-center gap-2 text-muted-foreground'>
              <span>{student.student_no}</span>
              <span>·</span>
              <span>{student.section?.name ?? t('students.noSection')}</span>
              <StatusBadge status={student.status} />
              <MedicalAlert medical={student.medical} />
            </p>
          </div>
        </div>
        {canManage && (
          <div className='flex gap-2'>
            <Button variant='outline' onClick={() => setDialog('edit')}>
              {t('app.edit')}
            </Button>
            <DropdownMenu modal={false}>
              <DropdownMenuTrigger asChild>
                <Button
                  variant='outline'
                  size='icon'
                  aria-label={t('students.more')}
                >
                  <MoreHorizontal />
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent align='end'>
                {student.status === 'active' ? (
                  <>
                    <DropdownMenuItem onSelect={() => setDialog('move')}>
                      {student.section
                        ? t('students.move')
                        : t('students.place')}
                    </DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => setDialog('leave')}>
                      {t('students.leave')}
                    </DropdownMenuItem>
                  </>
                ) : (
                  <DropdownMenuItem onSelect={() => setDialog('rejoin')}>
                    {t('students.rejoin')}
                  </DropdownMenuItem>
                )}
                <DropdownMenuSeparator />
                <DropdownMenuItem
                  variant='destructive'
                  onSelect={() => setDialog('delete')}
                >
                  {t('app.delete')}
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        )}
      </div>

      <Tabs defaultValue='details' className='gap-4'>
        <TabsList className='max-w-full justify-start overflow-x-auto'>
          <TabsTrigger value='details'>
            {t('students.tabs.details')}
          </TabsTrigger>
          <TabsTrigger value='guardians'>
            {t('students.tabs.guardians')}
          </TabsTrigger>
          <TabsTrigger value='classes'>
            {t('students.tabs.classes')}
          </TabsTrigger>
          <TabsTrigger value='family'>{t('students.tabs.family')}</TabsTrigger>
          {student.can.see_documents && (
            <TabsTrigger value='documents'>
              {t('students.tabs.documents')}
            </TabsTrigger>
          )}
          {extraTabs.map((tab) => (
            <TabsTrigger key={tab.key} value={tab.key}>
              {t(tab.label)}
            </TabsTrigger>
          ))}
        </TabsList>

        <TabsContent value='details' className='flex flex-col gap-4'>
          <Card>
            <CardContent>
              <dl className='grid gap-x-6 gap-y-3 sm:grid-cols-2'>
                <Item label={t('students.gender')}>
                  {student.gender
                    ? t(`students.genders.${student.gender}`)
                    : '—'}
                </Item>
                <Item label={t('students.dateOfBirth')}>
                  {student.date_of_birth ? day(student.date_of_birth) : '—'}
                </Item>
                <Item label={t('students.admittedOn')}>
                  {day(student.admitted_on)}
                </Item>
                {student.left_on && (
                  <Item label={t('students.leftOn')}>
                    {day(student.left_on)} · {student.left_reason}
                  </Item>
                )}
                {student.contact && (
                  <>
                    <Item label={t('students.phone')}>
                      {student.contact.phone ?? '—'}
                    </Item>
                    <Item label={t('students.email')}>
                      {student.contact.email ?? '—'}
                    </Item>
                    <Item label={t('students.address')}>
                      {student.contact.address ?? '—'}
                    </Item>
                  </>
                )}
                {student.can.see_identity && (
                  <Item label={t('students.nationalId')}>
                    {student.national_id ?? '—'}
                  </Item>
                )}
              </dl>
            </CardContent>
          </Card>
          <Health student={student} onChanged={refresh} />
        </TabsContent>

        {student.can.see_documents && (
          <TabsContent value='documents'>
            <Documents student={student} onChanged={refresh} />
          </TabsContent>
        )}

        <TabsContent value='guardians'>
          <Guardians
            student={student}
            canManage={canManage}
            onChanged={refresh}
          />
        </TabsContent>

        <TabsContent value='classes' className='grid gap-4 md:grid-cols-2'>
          <Card>
            <CardHeader>
              <CardTitle>{t('students.history')}</CardTitle>
            </CardHeader>
            <CardContent>
              {student.enrollments.length === 0 ? (
                <p className='text-muted-foreground'>
                  {t('students.noHistory')}
                </p>
              ) : (
                <ul className='space-y-2'>
                  {student.enrollments.map((e) => (
                    <li key={`${e.starts_on}-${e.section}`}>
                      <p className='font-medium'>
                        {e.section}
                        {e.branch && ` · ${e.branch}`}
                        {e.year && (
                          <span className='text-muted-foreground'>
                            {' '}
                            · {e.year}
                          </span>
                        )}
                      </p>
                      <p className='text-sm text-muted-foreground'>
                        {day(e.starts_on)} –{' '}
                        {e.ends_on ? day(e.ends_on) : t('students.now')}
                      </p>
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
          <Card>
            <CardHeader className='flex flex-row items-center justify-between'>
              <CardTitle>{t('students.electives')}</CardTitle>
              {canManage && student.electives_offered.length > 0 && (
                <Button
                  variant='outline'
                  size='sm'
                  onClick={() => setDialog('electives')}
                >
                  {t('app.edit')}
                </Button>
              )}
            </CardHeader>
            <CardContent>
              {student.electives.length === 0 ? (
                <p className='text-muted-foreground'>
                  {student.electives_offered.length === 0
                    ? t('students.noElectivesOffered')
                    : t('students.noElectives')}
                </p>
              ) : (
                <ul className='list-disc ps-5'>
                  {student.electives.map((s) => (
                    <li key={s.id}>{s.name}</li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value='family'>
          <Family student={student} canManage={canManage} onChanged={refresh} />
        </TabsContent>

        {/* Tabs other modules add (for example attendance). */}
        {extraTabs.map((tab) => (
          <TabsContent key={tab.key} value={tab.key}>
            <Suspense
              fallback={
                <p className='text-muted-foreground'>{t('app.loading')}</p>
              }
            >
              <tab.component id={student.id} />
            </Suspense>
          </TabsContent>
        ))}
      </Tabs>

      <EntityDialog
        open={dialog === 'edit'}
        onOpenChange={(o) => !o && setDialog(null)}
        title={t('students.edit')}
        fields={editFields}
        initial={editInitial(student)}
        submitText={t('app.save')}
        onSubmit={async (values) => {
          await refresh(
            await put<Student>(
              `/students/${student.id}`,
              cleanValues(values, editFields)
            )
          )
        }}
      />
      <EntityDialog
        open={dialog === 'move'}
        onOpenChange={(o) => !o && setDialog(null)}
        title={student.section ? t('students.move') : t('students.place')}
        description={t('students.moveHelp')}
        fields={[
          {
            name: 'section',
            label: t('students.section'),
            type: 'select',
            options: sections,
          },
          { name: 'starts_on', label: t('students.from'), type: 'date' },
        ]}
        initial={{ starts_on: today }}
        submitText={t('app.save')}
        onSubmit={async (values) => {
          await refresh(
            await post<Student>(`/students/${student.id}/enrollments`, values)
          )
        }}
      />
      <EntityDialog
        open={dialog === 'leave'}
        onOpenChange={(o) => !o && setDialog(null)}
        title={t('students.leave')}
        description={t('students.leaveHelp')}
        fields={[
          { name: 'left_on', label: t('students.leftOn'), type: 'date' },
          { name: 'reason', label: t('students.reason') },
          { name: 'alumni', label: t('students.graduated'), type: 'checkbox' },
        ]}
        initial={{ left_on: today, alumni: false }}
        submitText={t('students.leave')}
        onSubmit={async (values) => {
          await refresh(
            await post<Student>(`/students/${student.id}/leave`, values)
          )
        }}
      />
      <EntityDialog
        open={dialog === 'electives'}
        onOpenChange={(o) => !o && setDialog(null)}
        title={t('students.electives')}
        fields={student.electives_offered.map((s) => ({
          name: s.id,
          label: s.name,
          type: 'checkbox' as const,
        }))}
        initial={Object.fromEntries(
          student.electives_offered.map((s) => [
            s.id,
            student.electives.some((e) => e.id === s.id),
          ])
        )}
        submitText={t('app.save')}
        onSubmit={async (values) => {
          const subjects = Object.entries(values)
            .filter(([, on]) => on === true)
            .map(([key]) => key)
          await refresh(
            await put<Student>(`/students/${student.id}/subjects`, { subjects })
          )
        }}
      />
      <ConfirmDialog
        open={dialog === 'rejoin'}
        onOpenChange={(o) => !o && setDialog(null)}
        title={t('students.rejoin')}
        desc={t('students.rejoinText', { name: student.name })}
        confirmText={t('students.rejoin')}
        handleConfirm={() => {
          setDialog(null)
          void run(async () =>
            refresh(await post<Student>(`/students/${student.id}/rejoin`))
          )
        }}
      />
      <ConfirmDialog
        open={dialog === 'delete'}
        onOpenChange={(o) => !o && setDialog(null)}
        title={t('students.deleteTitle', { name: student.name })}
        desc={t('students.deleteText')}
        destructive
        confirmText={t('app.delete')}
        handleConfirm={() => {
          setDialog(null)
          void run(async () => {
            await del(`/students/${student.id}`)
            client.removeQueries({ queryKey: ['students', 'one', student.id] })
            await client.invalidateQueries({ queryKey: ['students'] })
            toast.success(t('students.deleted'))
            await navigate({ to: '/students' })
          })
        }}
      />
    </>
  )
}

function editInitial(s: Student): Record<string, FieldValue> {
  const out: Record<string, FieldValue> = {
    student_no: s.student_no,
    first_name: s.first_name,
    middle_name: s.middle_name ?? '',
    last_name: s.last_name,
    gender: s.gender ?? '',
    date_of_birth: s.date_of_birth ?? '',
    admitted_on: s.admitted_on,
    phone: s.contact?.phone ?? '',
    email: s.contact?.email ?? '',
    address: s.contact?.address ?? '',
    national_id: s.national_id ?? '',
  }
  return out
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
