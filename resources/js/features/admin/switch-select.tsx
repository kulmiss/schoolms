import { useTranslation } from 'react-i18next'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { type Switch } from './types'

/** ON / OFF / Default for one module or feature at one level. */
export function SwitchSelect({
  value,
  defaultOn,
  label,
  disabled,
  onChange,
}: {
  value: Switch
  defaultOn: boolean
  label: string
  disabled?: boolean
  onChange: (value: Switch) => void
}) {
  const { t } = useTranslation()
  const current = value === null ? 'default' : value ? 'on' : 'off'
  return (
    <Select
      value={current}
      disabled={disabled}
      onValueChange={(v) => onChange(v === 'default' ? null : v === 'on')}
    >
      <SelectTrigger className='w-36' aria-label={label}>
        <SelectValue />
      </SelectTrigger>
      <SelectContent>
        <SelectItem value='default'>
          {t('admin.switch.default', {
            state: defaultOn ? t('admin.switch.on') : t('admin.switch.off'),
          })}
        </SelectItem>
        <SelectItem value='on'>{t('admin.switch.on')}</SelectItem>
        <SelectItem value='off'>{t('admin.switch.off')}</SelectItem>
      </SelectContent>
    </Select>
  )
}
