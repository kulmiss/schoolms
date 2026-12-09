import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'

const reports = {
  data: [
    {
      key: 'fees.collection',
      title: 'Collected vs owed',
      description: 'Fees per class.',
      filters: [],
    },
    {
      key: 'attendance.classes',
      title: 'Attendance by class',
      description: 'Days per class.',
      filters: ['range'],
    },
  ],
  sections: [],
}

describe('reports page', () => {
  it('shows a report on screen and downloads it', async () => {
    const asked: string[] = []
    mockApi((path) => {
      asked.push(path)
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/notifications/unread')
        return { status: 200, body: { unread: 0 } }
      if (path === '/reports') return { status: 200, body: reports }
      if (path === '/reports/fees.collection')
        return {
          status: 200,
          body: {
            title: 'Collected vs owed',
            subtitle: '2026/2027',
            columns: [
              { label: 'Class', type: 'text' },
              { label: 'Collected', type: 'money' },
            ],
            rows: [['Grade 1', '60,000.00 ETB']],
            totals: ['Total', '60,000.00 ETB'],
          },
        }
      if (path.startsWith('/reports/fees.collection/download'))
        return { status: 200, body: 'Class,Collected' }
      return { status: 404, body: {} }
    })
    const create = vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:x')
    renderApp('/reports')

    await userEvent.click(
      await screen.findByRole('combobox', { name: 'Choose a report' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Collected vs owed' })
    )
    expect(screen.getByText('Fees per class.')).toBeInTheDocument()
    expect(screen.queryByLabelText('From')).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Show report' }))
    const result = await screen.findByRole('region', {
      name: 'Collected vs owed',
    })
    const rows = within(result).getAllByRole('row')
    expect(rows.map((r) => r.textContent)).toEqual([
      'ClassCollected',
      'Grade 160,000.00 ETB',
      'Total60,000.00 ETB',
    ])

    await userEvent.click(screen.getByRole('button', { name: 'Excel' }))
    await waitFor(() =>
      expect(asked).toContain('/reports/fees.collection/download?format=xlsx')
    )
    create.mockRestore()
  })

  it('asks for dates when the report covers a period', async () => {
    mockApi((path) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/notifications/unread')
        return { status: 200, body: { unread: 0 } }
      if (path === '/reports') return { status: 200, body: reports }
      return { status: 404, body: {} }
    })
    renderApp('/reports')
    await userEvent.click(
      await screen.findByRole('combobox', { name: 'Choose a report' })
    )
    await userEvent.click(
      await screen.findByRole('option', { name: 'Attendance by class' })
    )
    expect(screen.getByText('From')).toBeInTheDocument()
    expect(screen.getByText('To')).toBeInTheDocument()
  })

  it('says so when there are no reports', async () => {
    mockApi((path) => {
      if (path === '/auth/session') return { status: 200, body: { me: me() } }
      if (path === '/notifications/unread')
        return { status: 200, body: { unread: 0 } }
      if (path === '/reports')
        return { status: 200, body: { data: [], sections: [] } }
      return { status: 404, body: {} }
    })
    renderApp('/reports')
    expect(
      await screen.findByText('No reports for you here yet.')
    ).toBeInTheDocument()
  })
})
