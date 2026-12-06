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
    edit_medical: true,
    see_medical: true,
    edit_documents: true,
    see_documents: true,
    medical_alert_only: false,
  },
  photo: null,
  medical: {
    has_alert: true,
    blood_group: 'O+',
    allergies: 'Peanuts',
    conditions: null,
    medications: null,
    notes: null,
  },
  documents: [
    {
      id: 'd1',
      type: 'birth_certificate',
      title: 'Birth certificate',
      mime: 'application/pdf',
      size: 250000,
      added_at: '2026-11-20T08:00:00Z',
    },
  ],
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
      body:
        init.body instanceof FormData
          ? Object.fromEntries(init.body.entries())
          : init.body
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
              medical_alert: true,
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
    api(person(['students.view']), (c) =>
      c.path === '/students/st1'
        ? {
            status: 200,
            body: {
              ...student,
              // The server never says "may edit" without the right to change students.
              can: {
                ...student.can,
                edit_contact: false,
                edit_medical: false,
                edit_documents: false,
              },
            },
          }
        : null
    )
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

  it('shows the medical alert and private documents to allowed staff', async () => {
    const user = userEvent.setup()
    api(person(['students.view', 'students.manage']))
    renderApp('/students/st1')
    expect(await screen.findAllByText('Medical alert')).not.toHaveLength(0)
    expect(screen.getByText('Peanuts')).toBeInTheDocument()
    await user.click(screen.getByRole('tab', { name: 'Documents' }))
    expect(screen.getByText('Birth certificate')).toBeInTheDocument()
    expect(screen.getByText(/244 KB/)).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Download Birth certificate' })
    ).toBeInTheDocument()
  })

  it('hides health and documents from people who may not see them', async () => {
    api(person(['students.view']), (c) =>
      c.path === '/students/st1'
        ? {
            status: 200,
            body: {
              ...student,
              medical: null,
              documents: null,
              can: {
                ...student.can,
                see_medical: false,
                see_documents: false,
                edit_medical: false,
                edit_documents: false,
              },
            },
          }
        : null
    )
    renderApp('/students/st1')
    expect(
      await screen.findByRole('heading', { name: 'Amina Yusuf' })
    ).toBeInTheDocument()
    expect(screen.queryByText('Medical alert')).toBeNull()
    expect(screen.queryByText('Health')).toBeNull()
    expect(screen.queryByRole('tab', { name: 'Documents' })).toBeNull()
  })

  it('uploads a document as a form with its kind and name', async () => {
    const user = userEvent.setup()
    const calls = api(person(['students.view', 'students.manage']), (c) =>
      c.method === 'POST' && c.path === '/students/st1/documents'
        ? { status: 201, body: {} }
        : null
    )
    renderApp('/students/st1')
    await user.click(await screen.findByRole('tab', { name: 'Documents' }))
    await user.click(screen.getByRole('button', { name: 'Add document' }))

    // Nothing is sent without a file.
    await user.click(
      screen.getAllByRole('button', { name: 'Add document' }).at(-1)!
    )
    expect(await screen.findByText('Choose a file.')).toBeInTheDocument()

    // A file that is too big is stopped before sending.
    const big = new File(['x'], 'big.pdf', { type: 'application/pdf' })
    Object.defineProperty(big, 'size', { value: 11 * 1024 * 1024 })
    await user.upload(screen.getByLabelText('File'), big)
    await user.click(
      screen.getAllByRole('button', { name: 'Add document' }).at(-1)!
    )
    expect(
      await screen.findByText('The file is too big. The most is 10 MB.')
    ).toBeInTheDocument()
    expect(calls.some((c) => c.path === '/students/st1/documents')).toBe(false)

    await user.upload(
      screen.getByLabelText('File'),
      new File(['%PDF'], 'scan.pdf', { type: 'application/pdf' })
    )
    await user.click(
      screen.getAllByRole('button', { name: 'Add document' }).at(-1)!
    )
    await waitFor(() =>
      expect(calls.map((c) => `${c.method} ${c.path}`).join(' | ')).toContain(
        'POST /students/st1/documents'
      )
    )
    const sent = calls.find((c) => c.path === '/students/st1/documents')
    expect(sent?.body.type).toBe('birth_certificate')
    expect(sent?.body.title).toBe('Birth certificate')
    expect((sent?.body.file as File).name).toBe('scan.pdf')
  })

  it('marks students with a medical alert in the list', async () => {
    api(person(['students.view']))
    renderApp('/students')
    expect(
      await screen.findByRole('img', { name: 'Medical alert' })
    ).toBeInTheDocument()
  })

  it('shows class teachers only allergies and conditions', async () => {
    api(person(['students.view']), (c) =>
      c.path === '/students/st1'
        ? {
            status: 200,
            body: {
              ...student,
              medical: { ...student.medical, blood_group: null },
              documents: null,
              can: {
                ...student.can,
                see_medical: false,
                edit_medical: false,
                see_documents: false,
                edit_documents: false,
                medical_alert_only: true,
              },
            },
          }
        : null
    )
    renderApp('/students/st1')
    expect(await screen.findByText('Peanuts')).toBeInTheDocument()
    expect(
      screen.getByText(
        'As class teacher you see only allergies and conditions.'
      )
    ).toBeInTheDocument()
    expect(screen.queryByText('Blood group')).toBeNull()
    expect(screen.queryByText('Medicines')).toBeNull()
  })
})
