import { Link, useNavigate } from '@tanstack/react-router'
import { useTranslation } from 'react-i18next'
import { useMe, useSessionActions } from '@/lib/session'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { AuthLayout } from '../auth-layout'

export function ChooseSchool() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const me = useMe()
  const { chooseSchool } = useSessionActions()
  const schools = me?.schools ?? []

  return (
    <AuthLayout>
      <Card className='gap-4'>
        <CardHeader>
          <CardTitle className='text-lg tracking-tight'>
            <h1>{t('school.choose')}</h1>
          </CardTitle>
          <CardDescription>
            {schools.length > 0 ? t('school.chooseHelp') : t('school.none')}
          </CardDescription>
        </CardHeader>
        <CardContent className='grid gap-2'>
          {schools.map((school) => (
            <Button
              key={school.id}
              variant='outline'
              className='justify-start'
              onClick={() =>
                void chooseSchool(school.id).then(() =>
                  navigate({ to: '/', replace: true })
                )
              }
            >
              {school.name}
            </Button>
          ))}
          {schools.length === 0 && (
            <Button asChild>
              <Link to='/invite'>{t('invite.code')}</Link>
            </Button>
          )}
        </CardContent>
      </Card>
    </AuthLayout>
  )
}
