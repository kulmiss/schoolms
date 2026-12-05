import { useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { ApiError, get } from '@/lib/api'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { type Person, type Week } from './api'
import { WeekGrid } from './week-grid'

/** A teacher's week: "me" by default; people who manage timetables can look at anyone. */
export function TeacherView({ canChoose }: { canChoose: boolean }) {
  const { t } = useTranslation()
  const [teacher, setTeacher] = useState('me')
  const people = useQuery({
    queryKey: ['timetable', 'teachers'],
    queryFn: () => get<{ data: Person[] }>('/timetable/teachers'),
    enabled: canChoose,
  })
  const week = useQuery({
    queryKey: ['timetable', 'teacher', teacher],
    queryFn: () =>
      get<Week & { teacher: { id: string; name: string } }>(
        `/timetable/teachers/${teacher}`
      ),
  })

  return (
    <div className='flex flex-col gap-4'>
      {canChoose && (
        <div className='grid gap-2 sm:max-w-xs'>
          <Label htmlFor='tt-teacher'>{t('timetable.teacher')}</Label>
          <Select value={teacher} onValueChange={setTeacher}>
            <SelectTrigger id='tt-teacher' className='w-full'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectItem value='me'>{t('timetable.me')}</SelectItem>
              {people.data?.data.map((p) => (
                <SelectItem key={p.id} value={p.id}>
                  {p.name}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      )}
      {week.isError && (
        <p className='text-muted-foreground'>
          {week.error instanceof ApiError ? week.error.message : t('app.error')}
        </p>
      )}
      {week.data &&
        (week.data.entries.length === 0 ? (
          <p className='text-muted-foreground'>{t('timetable.noLessons')}</p>
        ) : (
          <WeekGrid week={week.data} show='section' />
        ))}
    </div>
  )
}
