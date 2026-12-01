import { me, mockApi, renderApp } from '@/test/render'
import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'

const options = {
  id_mode: 'auto',
  current_year: { id: 'y1', name: '2019 E.C.' },
  sections: [{ id: 's1', name: 'Grade 1 A', branch: null }],
  can: { edit_contact: true, edit_identity: false },
}

const student = {
  id: 'st1',
  student_no: 'STU-2019-0001',
  first_name: 'Amina',
  middle_name: null,
  last_name: 'Yusuf',
  name: 'Amina Yusuf',
  gender: 'female',
  date_of_birth: '2019-03-10',
  status: 'active',
  admitted_on: '2026-09-11',
  left_on: null,
  left_reason: null,
  contact: { address: null, phone: '+251911000000', email: null },
  national_id: null,
  can: {
    edit_contact: true,
    edit_identity: false,
    see_contact: true,
    see_identity: false,
  },
  family: null,
  section: { id: 's1', name: 'Grade 1 A', branch: null, since: '2026-09-11' },
  enrollments: [
    {
      year: '2019 E.C.',
      section: 'Grade 1 A',
      branch: null,
      starts_on: '2026-09-11',
      ends_on: null,
    },
  ],
  electives: [],
  electives_offered: [],
  guardians: [],
}

function person(permissions: string[]) {
  const base = me()
  return {
    ...base,
    modules: ['academic', 'students'],
    access: { ...base.access, is_owner: false, permissions },
  }
}

type Call = { path: string; method: string; body: Record<string, unknown> }

function api(
  p: unknown,
  extra: (c: Call) => { status: number; body: unknown } | null = () => null
) {
  const calls: Call[] = []
  mockApi((path, init) => {
    const call = {
      path,
      method: init.method ?? 'GET',
      body: init.body
        ? (JSON.parse(String(init.body)) as Record<string, unknown>)
        : {},
    }
    calls.push(call)
    const answer = extra(call)
    if (answer) return answer
    if (path === '/auth/session') return { status: 200, body: { me: p } }
    if (path === '/students/form-options') return { status: 200, body: options }
    if (path.startsWith('/students?'))
      return {
        status: 200,
        body: {
          data: [
            {
              id: 'st1',
              student_no: 'STU-2019-0001',
              name: 'Amina Yusuf',
              gender: 'female',
              status: 'active',
              section: { id: 's1', name: 'Grade 1 A' },
            },
          ],
          meta: { current_page: 1, last_page: 1, total: 1 },
        },
      }
    if (path === '/students/st1') return { status: 200, body: student }
    return { status: 200, body: { data: [] } }
  })
  return calls
}

describe('students', () => {
  it('lists students and lets managers add', async () => {
    api(person(['students.view', 'students.manage']))
    renderApp('/students')
    expect(
      await screen.findByRole('link', { name: 'Amina Yusuf' })
    ).toBeInTheDocument()
    expect(screen.getByText('1 student')).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Add student' })
    ).toBeInTheDocument()
  })

  it('is read-only for people who may only look', async () => {
    api(person(['students.view']))
    renderApp('/students/st1')
    expect(
      await screen.findByRole('heading', { name: 'Amina Yusuf' })
    ).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Edit' })).toBeNull()
    expect(screen.queryByRole('button', { name: 'More actions' })).toBeNull()
  })

  it('does not exist when the person may not see it', async () => {
    api(person([]))
    renderApp('/students')
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
  })

  it('asks before adding a possible duplicate, then sends a second yes', async () => {
    const user = userEvent.setup()
    const calls = api(person(['students.view', 'students.manage']), (c) => {
      if (c.method !== 'POST' || c.path !== '/students') return null
      return c.body.allow_duplicate
        ? { status: 201, body: { id: 'st1' } }
        : {
            status: 409,
            body: {
              message:
                'A student with the same name and birth date already exists.',
              code: 'possible_duplicate',
              matches: [
                { id: 'st1', name: 'Amina Yusuf', student_no: 'STU-2019-0001' },
              ],
            },
          }
    })
    renderApp('/students')
    await user.click(await screen.findByRole('button', { name: 'Add student' }))
    await user.type(screen.getByLabelText('First name'), 'Amina')
    await user.type(screen.getByLabelText('Last name'), 'Yusuf')
    await user.click(
      screen.getAllByRole('button', { name: 'Add student' }).at(-1)!
    )

    expect(
      await screen.findByText('Maybe this student is already here')
    ).toBeInTheDocument()
    expect(screen.getByText('Amina Yusuf (STU-2019-0001)')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Add anyway' }))

    // The second try carries the "yes", and the new profile opens.
    expect(
      await screen.findByRole('heading', { name: 'Amina Yusuf' })
    ).toBeInTheDocument()
    const posts = calls.filter(
      (c) => c.method === 'POST' && c.path === '/students'
    )
    expect(posts).toHaveLength(2)
    expect(posts[0]?.body.allow_duplicate).toBeUndefined()
    expect(posts[1]?.body).toMatchObject({
      first_name: 'Amina',
      last_name: 'Yusuf',
      allow_duplicate: true,
    })
    // Fields the person may not fill are never sent.
    expect(posts[1]?.body).not.toHaveProperty('national_id')
  })

  it('never removes a family when the new family name is empty', async () => {
    const user = userEvent.setup()
    const calls = api(person(['students.view', 'students.manage']))
    renderApp('/students/st1')
    await user.click(await screen.findByRole('tab', { name: 'Family' }))
    await user.click(screen.getByRole('button', { name: 'Start a new family' }))
    await user.clear(screen.getByLabelText('Family name'))
    await user.click(screen.getByRole('button', { name: 'Save' }))

    expect(await screen.findByText('Type a family name.')).toBeInTheDocument()
    expect(calls.some((c) => c.path === '/students/st1/family')).toBe(false)
  })

  it('offers to link the existing guardian when the phone is already used', async () => {
    const user = userEvent.setup()
    const calls = api(person(['students.view', 'students.manage']), (c) => {
      if (c.method !== 'POST' || c.path !== '/students/st1/guardians')
        return null
      return c.body.guardian
        ? { status: 201, body: {} }
        : {
            status: 409,
            body: {
              message: 'A guardian with this phone number already exists.',
              code: 'possible_duplicate',
              matches: [{ id: 'g1', name: 'Fatuma Ali' }],
            },
          }
    })
    renderApp('/students/st1')
    await user.click(await screen.findByRole('tab', { name: 'Guardians' }))
    await user.click(screen.getByRole('button', { name: 'Add new guardian' }))
    await user.type(screen.getByLabelText('First name'), 'Fatuma')
    await user.type(screen.getByLabelText('Last name'), 'Ali')
    await user.type(screen.getByLabelText('Phone'), '0911 000 000')
    await user.click(screen.getByRole('button', { name: 'Add' }))

    expect(
      await screen.findByText(/Fatuma Ali already has this phone number/)
    ).toBeInTheDocument()
    await user.click(
      screen.getByRole('button', { name: 'Link the existing guardian' })
    )

    await waitFor(() => {
      const posts = calls.filter((c) => c.path === '/students/st1/guardians')
      expect(posts).toHaveLength(2)
    })
    const second = calls.filter((c) => c.path === '/students/st1/guardians')[1]
    expect(second?.body).toMatchObject({ guardian: 'g1', relation: 'guardian' })
    // Linking an existing person sends no personal details again.
    expect(second?.body).not.toHaveProperty('phone')
  })
})
