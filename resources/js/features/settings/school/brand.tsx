import { useRef, useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError, del, getBlob, upload } from '@/lib/api'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { type SchoolData } from '../use-school'

const DEFAULT_COLOR = '#4F46E5'

/** The logo's picture address in this tab; the old one is freed when a new logo comes. */
const logoUrl: { current: string | null } = { current: null }

/** The school's logo and main colour: shown on report cards, ID cards and certificates. */
export function SchoolBrand({
  school,
  save,
}: {
  school: SchoolData
  save: (v: Partial<SchoolData>) => Promise<unknown>
}) {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [color, setColor] = useState(school.brand_color ?? DEFAULT_COLOR)
  const [busy, setBusy] = useState(false)
  const input = useRef<HTMLInputElement>(null)
  const logo = useQuery({
    queryKey: ['school', 'logo', school.logo],
    queryFn: async () => {
      const made = URL.createObjectURL(await getBlob('/school/logo'))
      if (logoUrl.current) URL.revokeObjectURL(logoUrl.current)
      logoUrl.current = made
      return made
    },
    enabled: school.logo,
  })
  const url = school.logo ? (logo.data ?? null) : null

  const failed = (e: unknown) =>
    toast.error(e instanceof ApiError ? e.message : t('app.error'))

  async function send(file: File) {
    const form = new FormData()
    form.append('logo', file)
    setBusy(true)
    try {
      await upload('/school/logo', form)
      await client.invalidateQueries({ queryKey: ['school'] })
      toast.success(t('settings.brand.saved'))
    } catch (e) {
      failed(e)
    } finally {
      setBusy(false)
      if (input.current) input.current.value = ''
    }
  }

  return (
    <section className='grid gap-4 border-t pt-6' aria-labelledby='brand-title'>
      <div>
        <h2 id='brand-title' className='text-lg font-medium'>
          {t('settings.brand.title')}
        </h2>
        <p className='text-sm text-muted-foreground'>
          {t('settings.brand.help')}
        </p>
      </div>
      <div className='flex flex-wrap items-center gap-4'>
        <div className='grid h-20 w-40 place-items-center rounded-md border bg-white'>
          {school.logo && url ? (
            <img
              src={url}
              alt={t('settings.brand.logoOf', { name: school.name })}
              className='max-h-16 max-w-36 object-contain'
            />
          ) : (
            <span className='text-sm text-muted-foreground'>
              {t('settings.brand.noLogo')}
            </span>
          )}
        </div>
        <div className='grid gap-2'>
          <Label htmlFor='school-logo'>{t('settings.brand.logo')}</Label>
          <Input
            ref={input}
            id='school-logo'
            type='file'
            accept='image/png,image/jpeg,image/webp'
            disabled={busy}
            onChange={(e) => {
              const file = e.target.files?.[0]
              if (file) void send(file)
            }}
          />
          {school.logo && (
            <Button
              variant='outline'
              size='sm'
              className='w-fit'
              disabled={busy}
              onClick={() =>
                void del('/school/logo')
                  .then(() =>
                    client.invalidateQueries({ queryKey: ['school'] })
                  )
                  .catch(failed)
              }
            >
              {t('settings.brand.removeLogo')}
            </Button>
          )}
        </div>
      </div>
      <form
        className='flex flex-wrap items-end gap-2'
        onSubmit={(e) => {
          e.preventDefault()
          void save({ brand_color: color })
            .then(() => toast.success(t('settings.brand.saved')))
            .catch(failed)
        }}
      >
        <div className='grid gap-1'>
          <Label htmlFor='school-color'>{t('settings.brand.color')}</Label>
          <div className='flex items-center gap-2'>
            <input
              id='school-color'
              type='color'
              className='h-9 w-14 cursor-pointer rounded-md border bg-background p-1'
              value={color}
              onChange={(e) => setColor(e.target.value.toUpperCase())}
            />
            <span className='font-mono text-sm'>{color}</span>
          </div>
        </div>
        <Button type='submit'>{t('app.save')}</Button>
      </form>
    </section>
  )
}
