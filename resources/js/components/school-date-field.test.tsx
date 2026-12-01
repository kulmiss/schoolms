import { useState } from 'react'
import { me, renderWithSession } from '@/test/render'
import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { SchoolDateField } from './school-date-field'

function Harness({
  onChange,
  value = '',
}: {
  onChange: (v: string) => void
  value?: string
}) {
  const [v, setV] = useState(value)
  return (
    <SchoolDateField
      id='d'
      value={v}
      onChange={(next) => {
        setV(next)
        onChange(next)
      }}
    />
  )
}

const school = (
  calendar: 'gregorian' | 'ethiopian',
  date_format = 'DD/MM/YYYY'
) => {
  const base = me()
  return { ...base, school: { ...base.school, calendar, date_format } }
}

async function pick(label: string, option: string) {
  await userEvent.click(screen.getByRole('combobox', { name: label }))
  await userEvent.click(await screen.findByRole('option', { name: option }))
}

describe('school date field', () => {
  it('builds a Gregorian date from day, month name and year', async () => {
    const onChange = vi.fn()
    renderWithSession(school('gregorian'), <Harness onChange={onChange} />)
    await pick('Day', '31')
    await pick('Month', 'December')
    await userEvent.type(screen.getByLabelText('Year'), '2026')
    expect(onChange).toHaveBeenLastCalledWith('2026-12-31')
  })

  it('follows the school date format order and shows a saved date', () => {
    renderWithSession(
      school('gregorian', 'MM/DD/YYYY'),
      <Harness onChange={vi.fn()} value='2026-03-07' />
    )
    const parts = screen.getByRole('group').children
    expect(parts[0]).toHaveTextContent('March')
    expect(parts[1]).toHaveTextContent('7')
    expect(screen.getByLabelText('Year')).toHaveValue('2026')
  })

  it('clears the date when the day does not exist in the month', async () => {
    const onChange = vi.fn()
    renderWithSession(
      school('gregorian'),
      <Harness onChange={onChange} value='2026-03-31' />
    )
    await pick('Month', 'April')
    expect(onChange).toHaveBeenLastCalledWith('')
  })

  it('turns an Ethiopian date into the right ISO date', async () => {
    const onChange = vi.fn()
    renderWithSession(school('ethiopian'), <Harness onChange={onChange} />)
    await pick('Day', '1')
    await pick('Month', 'Meskerem')
    await userEvent.type(screen.getByLabelText('Year (E.C.)'), '2019')
    // 1 Meskerem 2019 E.C. = 11 September 2026.
    expect(onChange).toHaveBeenLastCalledWith('2026-09-11')
  })

  it('offers only the days that exist in Pagume', async () => {
    const onChange = vi.fn()
    renderWithSession(school('ethiopian'), <Harness onChange={onChange} />)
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
