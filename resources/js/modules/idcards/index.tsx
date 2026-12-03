import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { useDates } from '@/lib/use-dates'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { AppHeader } from '@/components/layout/app-header'
import { Main } from '@/components/layout/main'
import { PageTitle } from '@/components/layout/page-title'
import { SchoolDateField } from '@/components/school-date-field'
import {
  type CardLayout,
  type CardSetup,
  type CardTemplate,
  idCardsApi,
  openPdf,
} from './api'

const STAFF = 'staff'
const LAYOUTS: CardLayout[] = ['card', 'A4', 'Letter']
const TEMPLATES: CardTemplate[] = ['classic', 'vertical', 'minimal']

/** ID cards: choose who, print; and the card design. */
export function IdCardsPage() {
  const { t } = useTranslation()
  const setup = useQuery({
    queryKey: ['idcards', 'setup'],
    queryFn: idCardsApi.setup,
  })

  return (
    <>
      <AppHeader />
      <Main className='flex flex-1 flex-col gap-4 sm:gap-6'>
        <PageTitle
          title={t('idcards.title')}
          description={t('idcards.description')}
        />
        {setup.data && (
          <div className='grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]'>
            <PrintCard setup={setup.data} />
            <DesignCard setup={setup.data} />
          </div>
        )}
      </Main>
    </>
  )
}

function PrintCard({ setup }: { setup: CardSetup }) {
  const { t } = useTranslation()
  const [who, setWho] = useState('')
  const [layout, setLayout] = useState<CardLayout>('card')
  const [left, setLeft] = useState<string[]>([])
  const [busy, setBusy] = useState(false)
  const people = useQuery({
    queryKey: ['idcards', 'people', who],
    queryFn: async () =>
      who === STAFF
        ? (await idCardsApi.staff()).data.map((p) => ({
            id: p.id,
            name: p.name,
            number: p.number,
            note: p.job_title,
            // Staff cards always show initials: no "no photo" warning.
            photo: true,
          }))
        : (await idCardsApi.students(who)).data.map((s) => ({
            id: s.id,
            name: s.name,
            number: s.number,
            note: null,
            photo: s.photo,
          })),
    enabled: who !== '',
  })
  const list = people.data ?? []
  // Everyone is picked until taken out.
  const picked = list.filter((p) => !left.includes(p.id))

  async function print() {
    setBusy(true)
    try {
      const only =
        picked.length === list.length ? null : picked.map((p) => p.id)
      await openPdf(
        idCardsApi.pdfPath(
          who === STAFF ? { staff: true } : { section: who },
          layout,
          only
        )
      )
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className='grid content-start gap-4 rounded-lg border p-4'>
      <h2 className='font-medium'>{t('idcards.print')}</h2>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='cards-who'>{t('idcards.who')}</Label>
          <Select
            value={who}
            onValueChange={(v) => {
              setWho(v)
              setLeft([])
            }}
          >
            <SelectTrigger id='cards-who' className='w-48'>
              <SelectValue placeholder={t('idcards.choose')} />
            </SelectTrigger>
            <SelectContent>
              {setup.staff && (
                <SelectItem value={STAFF}>
                  {t('idcards.staffOption')}
                </SelectItem>
              )}
              {setup.sections.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
        <div className='grid gap-1'>
          <Label htmlFor='cards-layout'>{t('idcards.layout')}</Label>
          <Select
            value={layout}
            onValueChange={(v) => setLayout(v as CardLayout)}
          >
            <SelectTrigger id='cards-layout' className='w-72 max-w-full'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {LAYOUTS.map((l) => (
                <SelectItem key={l} value={l}>
                  {t(`idcards.layouts.${l}`)}
                </SelectItem>
              ))}
            </SelectContent>
          </Select>
        </div>
      </div>
      {who !== '' && people.data && (
        <div className='grid gap-2 rounded-md border p-3'>
          {list.length === 0 ? (
            <p className='text-sm text-muted-foreground'>{t('idcards.none')}</p>
          ) : (
            <>
              {list.some((p) => !p.photo) && (
                <p className='text-sm text-muted-foreground'>
                  {t('idcards.noPhoto', {
                    count: list.filter((p) => !p.photo).length,
                  })}
                </p>
              )}
              <label className='flex items-center gap-2 text-sm font-medium'>
                <Checkbox
                  checked={left.length === 0}
                  onCheckedChange={(c) =>
                    setLeft(c === true ? [] : list.map((p) => p.id))
                  }
                />
                {t('idcards.pickAll')}
              </label>
              <ul className='grid gap-1 sm:grid-cols-2'>
                {list.map((p) => (
                  <li key={p.id}>
                    <label className='flex flex-wrap items-center gap-2 text-sm'>
                      <Checkbox
                        checked={!left.includes(p.id)}
                        onCheckedChange={(c) =>
                          setLeft((l) =>
                            c === true
                              ? l.filter((id) => id !== p.id)
                              : [...l, p.id]
                          )
                        }
                      />
                      <span>{p.name}</span>
                      <span className='text-xs text-muted-foreground'>
                        {p.note ?? p.number}
                      </span>
                    </label>
                  </li>
                ))}
              </ul>
            </>
          )}
        </div>
      )}
      <p className='text-sm text-muted-foreground'>{t('idcards.qrHelp')}</p>
      <Button
        className='w-fit'
        disabled={busy || picked.length === 0}
        onClick={() => void print()}
      >
        {t('idcards.printCount', { count: picked.length })}
      </Button>
    </section>
  )
}

function DesignCard({ setup }: { setup: CardSetup }) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const dates = useDates()
  const s = setup.settings
  const [template, setTemplate] = useState<CardTemplate>(s.template)
  const [validUntil, setValidUntil] = useState(s.valid_until ?? '')
  const [backText, setBackText] = useState(s.back_text ?? '')
  const [contact, setContact] = useState(s.contact ?? '')
  const [errors, setErrors] = useState<Record<string, string>>({})
  const [busy, setBusy] = useState(false)

  async function save() {
    setBusy(true)
    setErrors({})
    try {
      await idCardsApi.save({
        template,
        valid_until: validUntil === '' ? null : validUntil,
        back_text: backText,
        contact,
      })
      toast.success(t('idcards.saved'))
      await client.invalidateQueries({ queryKey: ['idcards', 'setup'] })
    } catch (e) {
      if (e instanceof ApiError && Object.keys(e.errors).length > 0) {
        setErrors(
          Object.fromEntries(
            Object.entries(e.errors).map(([k, m]) => [k, m[0] ?? ''])
          )
        )
      } else {
        toast.error(e instanceof ApiError ? e.message : t('app.error'))
      }
    } finally {
      setBusy(false)
    }
  }

  return (
    <form
      className='grid content-start gap-3 rounded-lg border p-4'
      onSubmit={(e) => {
        e.preventDefault()
        void save()
      }}
    >
      <h2 className='font-medium'>{t('idcards.design')}</h2>
      <div className='grid gap-1'>
        <Label htmlFor='cards-template'>{t('idcards.template')}</Label>
        <Select
          value={template}
          onValueChange={(v) => setTemplate(v as CardTemplate)}
        >
          <SelectTrigger id='cards-template' className='w-full'>
            <SelectValue />
          </SelectTrigger>
          <SelectContent>
            {TEMPLATES.map((x) => (
              <SelectItem key={x} value={x}>
                {t(`idcards.templates.${x}`)}
              </SelectItem>
            ))}
          </SelectContent>
        </Select>
      </div>
      <div className='grid gap-1'>
        <Label htmlFor='cards-valid'>{t('idcards.validUntil')}</Label>
        <SchoolDateField
          id='cards-valid'
          value={validUntil}
          onChange={setValidUntil}
          invalid={errors.valid_until !== undefined}
        />
        <p className='text-xs text-muted-foreground'>
          {t('idcards.validUntilHelp', {
            date: setup.default_valid_until
              ? dates.day(setup.default_valid_until)
              : '—',
          })}
        </p>
        {errors.valid_until && (
          <p className='text-sm text-destructive' role='alert'>
            {errors.valid_until}
          </p>
        )}
      </div>
      <div className='grid gap-1'>
        <Label htmlFor='cards-back'>{t('idcards.backText')}</Label>
        <Textarea
          id='cards-back'
          rows={3}
          maxLength={200}
          placeholder={t('idcards.backTextHint')}
          value={backText}
          onChange={(e) => setBackText(e.target.value)}
        />
      </div>
      <div className='grid gap-1'>
        <Label htmlFor='cards-contact'>{t('idcards.contact')}</Label>
        <Input
          id='cards-contact'
          maxLength={120}
          value={contact}
          onChange={(e) => setContact(e.target.value)}
        />
      </div>
      <Button type='submit' className='w-fit' disabled={busy}>
        {t('idcards.save')}
      </Button>
    </form>
  )
}
