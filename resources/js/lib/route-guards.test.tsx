import { me, mockApi, renderApp } from '@/test/render'
import { screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'

const modules = [
  'fraud',
  'payroll',
  'leave',
  'homework',
  'quizzes',
  'diary',
  'lessonplans',
  'behaviour',
  'surveys',
]

function api(permissions: string[]) {
  const paths: string[] = []
  mockApi((path) => {
    paths.push(path)
    if (path === '/auth/session')
      return {
        status: 200,
        body: {
          me: me({
            modules,
            access: { is_owner: false, roles: ['x'], permissions, fields: {} },
          }),
        },
      }
    return { status: 200, body: { data: [] } }
  })
  return paths
}

// A page someone may not use does not exist for them (no half-empty page, no failed requests).
describe('module pages need their right', () => {
  it.each([
    ['/fraud', '/fraud/alerts'],
    ['/payroll', '/payroll/runs'],
    ['/payslips', '/payroll/mine'],
    ['/leave', '/leave/mine'],
    ['/homework', '/homework'],
    ['/quizzes', '/quizzes'],
    ['/diary', '/diary/options'],
    ['/lesson-plans', '/lesson-plans/options'],
    ['/behaviour', '/behaviour'],
    ['/surveys', '/surveys'],
  ])('%s is not found without the right', async (page, call) => {
    const paths = api([])
    renderApp(page)
    expect(await screen.findByText('Page not found')).toBeInTheDocument()
    expect(paths.filter((p) => p.startsWith(call))).toEqual([])
  })

  it.each([
    ['/fraud', 'fraud.view'],
    ['/payroll', 'payroll.manage'],
    ['/payslips', 'payroll.own'],
    ['/leave', 'leave.request'],
    ['/homework', 'homework.post'],
    ['/quizzes', 'quizzes.create'],
    ['/diary', 'diary.write'],
    ['/lesson-plans', 'lessonplans.write'],
    ['/behaviour', 'behaviour.record'],
    ['/surveys', 'surveys.manage'],
  ])(
    '%s opens with the right its menu item needs (%s)',
    async (page, right) => {
      api([right])
      renderApp(page)
      await screen.findByRole('heading', { level: 1 })
      expect(screen.queryByText('Page not found')).not.toBeInTheDocument()
    }
  )
})
