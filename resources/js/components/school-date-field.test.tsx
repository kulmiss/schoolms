import { useState } from 'react'
import { me, renderWithSession } from '@/test/render'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { SchoolDateField } from './school-date-field'

function Harness({ onChange }: { onChange: (v: string) => void }) {
  const [value, setValue] = useState('')
  return (
    <SchoolDateField
      id='d'
      value={value}
      onChange={(v) => {
        setValue(v)
        onChange(v)
      }}
    />
  )
}

const withCalendar = (calendar: 'gregorian' | 'ethiopian') => {
  const base = me()
  return { ...base, school: { ...base.school, calendar } }
}

async function pick(label: string, option: string) {
  await userEvent.click(screen.getByRole('combobox', { name: label }))
  await userEvent.click(await screen.findByRole('option', { name: option }))
}

describe('school date field', () => {
  it('is a normal date input for Gregorian schools', () => {
    renderWithSession(withCalendar('gregorian'), <Harness onChange={vi.fn()} />)
    expect(document.querySelector('input[type="date"]')).not.toBeNull()
  })

  it('turns an Ethiopian date into the right ISO date', async () => {
    const onChange = vi.fn()
    renderWithSession(
      withCalendar('ethiopian'),
      <Harness onChange={onChange} />
    )
    await pick('Day', '1')
    await pick('Month', 'Meskerem')
    await userEvent.type(screen.getByLabelText('Year (E.C.)'), '2019')
    // 1 Meskerem 2019 E.C. = 11 September 2026.
    expect(onChange).toHaveBeenLastCalledWith('2026-09-11')
  })

  it('offers only the days that exist in Pagume', async () => {
    const onChange = vi.fn()
    renderWithSession(
      withCalendar('ethiopian'),
      <Harness onChange={onChange} />
    )
    await userEvent.type(screen.getByLabelText('Year (E.C.)'), '2018')
    await pick('Month', 'Pagume')
    await userEvent.click(screen.getByRole('combobox', { name: 'Day' }))
    // 2018 E.C. is not a leap year: Pagume has 5 days.
    expect(await screen.findByRole('option', { name: '5' })).toBeInTheDocument()
    expect(screen.queryByRole('option', { name: '6' })).toBeNull()
    await userEvent.click(screen.getByRole('option', { name: '5' }))
    expect(onChange).toHaveBeenLastCalledWith('2026-09-10')
  })
})
