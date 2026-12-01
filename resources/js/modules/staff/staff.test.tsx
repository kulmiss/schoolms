import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { type StaffMember } from './api'

const member: StaffMember = {
  id: 'm1',
  name: 'Tigist Haile',
  email: null,
  phone: null,
  roles: ['Teacher'],
  staff_no: 'HS-S0002',
  job_title: 'Maths teacher',
  department: 'Sciences',
  employment_type: 'full_time',
  started_on: '2024-09-01',
  ended_on: null,
  gender: 'female' as const,
  qualifications: [
    { title: 'BSc Mathematics', institution: 'AAU', year: 2012 },
  ],
  personal: null,
  bank: null,
  documents: null,
  can: {
    manage: true,
    edit_personal: false,
    edit_bank: false,
    edit_documents: false,
    manage_teaching: true,
  },
}

const teaching = {
  class_teacher_of: [{ id: 's1', name: 'Grade 1 A' }],
  assignments: [
    {
      section: { id: 's2', name: 'Grade 2 A' },
      subject: { id: 'math', name: 'Mathematics' },
    },
  ],
}

const classes = {
  data: [
    {
      id: 'c2',
      name: 'Grade 2',
      sections: [
        { id: 's2', name: 'A' },
        { id: 's3', name: 'B' },
      ],
      subjects: [{ subject: 'math', name: 'Mathematics' }],
    },
  ],
}

type Call = { path: string; method: string; body: Record<string, unknown> }

function person(permissions: string[]) {
  const base = me()
  return {
    ...base,
    modules: ['academic', 'staff'],
    access: { ...base.access, is_owner: false, permissions },
  }
}

function api(p: unknown, override: Partial<StaffMember> = {}) {
  const calls: Call[] = []
  mockApi((path, init) => {
    calls.push({
      path,
      method: init.method ?? 'GET',
      body: init.body
        ? (JSON.parse(String(init.body)) as Record<string, unknown>)
        : {},
    })
    if (path === '/auth/session') return { status: 200, body: { me: p } }
    if (path.startsWith('/staff?'))
      return {
        status: 200,
        body: {
          data: [
            {
              id: 'm1',
              name: 'Tigist Haile',
              staff_no: 'HS-S0002',
              job_title: 'Maths teacher',
              department: null,
              roles: ['Teacher'],
            },
          ],
          meta: { current_page: 1, last_page: 1, total: 1 },
        },
      }
    if (path === '/staff/m1')
      return { status: 200, body: { ...member, ...override } }
    if (path === '/academic/teachers/m1/assignments')
      return { status: 200, body: teaching }
    if (path === '/academic/classes') return { status: 200, body: classes }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

describe('staff', () => {
  it('lists staff with their number and job', async () => {
    api(person(['staff.view']))
    renderApp('/staff')
    expect(
      await screen.findByRole('link', { name: 'Tigist Haile' })
    ).toBeInTheDocument()
    expect(screen.getByText('1 staff member')).toBeInTheDocument()
    expect(screen.getByText(/HS-S0002/)).toBeInTheDocument()
  })

  it('does not exist for people without the right', async () => {
    api(person([]))
    renderApp('/staff')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('shows bank and document tabs only when the server sends them', async () => {
    api(person(['staff.view']))
    renderApp('/staff/m1')
    expect(
      await screen.findByRole('heading', { name: 'Tigist Haile' })
    ).toBeInTheDocument()
    expect(screen.getByText('BSc Mathematics')).toBeInTheDocument()
    expect(screen.queryByRole('tab', { name: 'Bank' })).toBeNull()
    expect(screen.queryByRole('tab', { name: 'Documents' })).toBeNull()
    expect(screen.queryByText('Personal details')).toBeNull()
  })

  it('shows bank details to the accountant', async () => {
    const user = userEvent.setup()
    api(person(['staff.view']), {
      bank: {
        bank_name: 'Awash Bank',
        branch_name: null,
        account_name: 'Tigist Haile',
        account_number: '1000 2233',
        mobile_money: null,
      },
      can: { ...member.can, manage: false, edit_bank: true },
    })
    renderApp('/staff/m1')
    await user.click(await screen.findByRole('tab', { name: 'Bank' }))
    expect(screen.getByText('1000 2233')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Edit' })).toBeInTheDocument()
  })

  it('adds a section to what a teacher teaches, keeping the others', async () => {
    const user = userEvent.setup()
    const calls = api(
      person(['staff.view', 'staff.manage', 'academic.view', 'academic.manage'])
    )
    renderApp('/staff/m1')
    await user.click(await screen.findByRole('tab', { name: 'Teaching' }))
    expect(await screen.findByText('Grade 1 A')).toBeInTheDocument()

    await user.click(screen.getByRole('combobox', { name: 'Class' }))
    await user.click(await screen.findByRole('option', { name: 'Grade 2' }))
    await user.click(screen.getByRole('combobox', { name: 'Section' }))
    await user.click(await screen.findByRole('option', { name: 'B' }))
    await user.click(screen.getByRole('button', { name: 'Add' }))

    await waitFor(() =>
      expect(
        calls.some(
          (c) =>
            c.method === 'PUT' && c.path === '/academic/teachers/m1/assignments'
        )
      ).toBe(true)
    )
    const sent = calls.find((c) => c.method === 'PUT')
    expect(sent?.body.assignments).toEqual([
      { section: 's2', subject: 'math' },
      { section: 's3', subject: null },
    ])
  })
})
