import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Printer, RefreshCw } from 'lucide-react'
import QRCode from 'qrcode'
import { useTranslation } from 'react-i18next'
import { toast } from 'sonner'
import { ApiError } from '@/lib/api'
import { moduleOn, useMe } from '@/lib/session'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { attendanceApi, type Card } from './api'

function QrImage({ text, alt }: { text: string; alt: string }) {
  const image = useQuery({
    queryKey: ['qr-image', text],
    queryFn: () =>
      QRCode.toDataURL(text, {
        margin: 1,
        width: 240,
        errorCorrectionLevel: 'M',
      }),
    staleTime: Infinity,
    networkMode: 'always',
  })
  return image.data ? (
    <img src={image.data} alt={alt} className='size-32' />
  ) : (
    <div className='size-32' />
  )
}

/** Cards to print for a class or for the staff; a new code for a lost card. */
export function AttendanceCards() {
  const { t } = useTranslation()
  const me = useMe()
  const client = useQueryClient()
  const staffOn = moduleOn(me, 'attendance.staff')
  const sections = useQuery({
    queryKey: ['attendance', 'sections', 'cards'],
    queryFn: attendanceApi.sections,
  })
  const [choice, setChoice] = useState('')
  const chosen = choice || sections.data?.data[0]?.id || ''
  const isStaff = chosen === 'staff'
  const cards = useQuery({
    queryKey: ['attendance', 'cards', chosen, isStaff],
    queryFn: async (): Promise<{ title: string; data: Card[] }> => {
      if (isStaff)
        return {
          title: t('attendance.cards.staff'),
          data: (await attendanceApi.staffCards()).data,
        }
      const list = await attendanceApi.studentCards(chosen)
      return { title: list.section.label, data: list.data }
    },
    enabled: chosen !== '',
  })

  async function renew(card: Card) {
    try {
      await attendanceApi.renewCard(isStaff ? 'staff' : 'student', card.id)
      await client.invalidateQueries({
        queryKey: ['attendance', 'cards', chosen, isStaff],
      })
      toast.success(t('attendance.cards.renewed'))
    } catch (e) {
      toast.error(e instanceof ApiError ? e.message : t('app.error'))
    }
  }

  return (
    <div className='grid gap-4'>
      {/* Printing shows the cards only. */}
      <style>{`@media print { body * { visibility: hidden; } .attendance-cards, .attendance-cards * { visibility: visible; } .attendance-cards { position: absolute; inset: 0; } }`}</style>
      <p className='text-sm text-muted-foreground'>
        {t('attendance.cards.help')}
      </p>
      <div className='flex flex-wrap items-end gap-3'>
        <div className='grid gap-1'>
          <Label htmlFor='cards-for'>{t('attendance.cards.class')}</Label>
          <Select value={chosen} onValueChange={setChoice}>
            <SelectTrigger id='cards-for' className='w-56'>
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              {sections.data?.data.map((s) => (
                <SelectItem key={s.id} value={s.id}>
                  {s.label}
                </SelectItem>
              ))}
              {staffOn && (
                <SelectItem value='staff'>
                  {t('attendance.cards.staff')}
                </SelectItem>
              )}
            </SelectContent>
          </Select>
        </div>
        <Button
          variant='outline'
          onClick={() => window.print()}
          disabled={!cards.data}
        >
          <Printer />
          {t('attendance.cards.print')}
        </Button>
      </div>
      {cards.data && (
        <ul className='attendance-cards grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3 print:grid-cols-3'>
          {cards.data.data.map((card) => (
            <li
              key={card.id}
              className='flex break-inside-avoid items-center gap-3 rounded-md border p-3'
            >
              <QrImage text={card.qr} alt={card.name ?? ''} />
              <div className='grid min-w-0 flex-1 gap-1'>
                <p className='font-semibold'>{card.name}</p>
                <p className='text-sm text-muted-foreground'>
                  {cards.data.title}
                </p>
                {card.number && (
                  <p className='text-xs text-muted-foreground'>{card.number}</p>
                )}
                <Button
                  variant='ghost'
                  size='sm'
                  className='w-fit print:hidden'
                  aria-label={t('attendance.cards.renew', {
                    name: card.name ?? '',
                  })}
                  onClick={() => void renew(card)}
                >
                  <RefreshCw />
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}
