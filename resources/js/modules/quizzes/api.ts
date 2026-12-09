import { del, get, post, put } from '@/lib/api'

export type Kind = 'choice' | 'truefalse' | 'short' | 'number'
export type QuizState = 'upcoming' | 'open' | 'closed'

export interface Option {
  id: string
  name: string
  subjects: { id: string; name: string }[]
}

export interface Question {
  id: string
  kind: Kind
  text: string
  points: number
  choices: string[] | null
  answer: unknown
  can_edit: boolean
}

export interface NewQuestion {
  subject?: string
  kind: Kind
  text: string
  points: number
  choices?: string[]
  correct?: number
  is_true?: boolean
  accepted?: string[]
  value?: string
  range?: string
}

export interface QuizSummary {
  id: string
  title: string
  subject: string | null
  sections: string[]
  opens_at: string
  closes_at: string
  minutes: number | null
  attempts: number
  shuffle: boolean
  state: QuizState
  questions: number
  by: string | null
  can_manage: boolean
}

export interface NewQuiz {
  sections: string[]
  subject: string
  title: string
  instructions: string
  opens_at: string
  closes_at: string
  minutes: number | null
  attempts: number
  shuffle: boolean
  questions: string[]
}

export interface ResultRow {
  student: string
  name: string
  tries: number
  best: number | null
  running: boolean
  tab_leaves: number
  last: string | null
}

export interface PortalQuiz {
  id: string
  title: string
  subject: string | null
  instructions: string | null
  opens_at: string
  closes_at: string
  minutes: number | null
  attempts: number
  state: QuizState
  questions: number
  tries: {
    id: string
    score: number | null
    total: number
    submitted_at: string | null
  }[]
  running: string | null
  can_start: boolean
}

export interface AttemptQuestion {
  id: number
  kind: Kind
  text: string
  points: number
  choices: { value: number; text: string }[]
  given: unknown
  right: boolean | null
  answer: unknown
}

export interface Attempt {
  id: string
  quiz: {
    title: string
    subject: string | null
    instructions: string | null
    closes_at: string
  }
  own: boolean
  number: number
  due_at: string
  now: string
  finished: boolean
  score: number | null
  total: number
  tab_leaves: number
  answers_shown: boolean
  questions: AttemptQuestion[]
}

export const quizzesApi = {
  list: (page = 1) =>
    get<{ more: boolean; data: QuizSummary[] }>(`/quizzes?page=${page}`),
  options: () => get<{ sections: Option[] }>('/quizzes/options'),
  bank: (subject: string) =>
    get<{ data: Question[] }>(`/quizzes/bank?subject=${subject}`),
  addQuestion: (q: NewQuestion) => post<Question>('/quizzes/bank', q),
  saveQuestion: (id: string, q: NewQuestion) =>
    put<Question>(`/quizzes/bank/${id}`, q),
  removeQuestion: (id: string) => del<{ ok: boolean }>(`/quizzes/bank/${id}`),
  create: (q: NewQuiz) => post<{ id: string }>('/quizzes', q),
  remove: (id: string) => del<{ ok: boolean }>(`/quizzes/${id}`),
  results: (id: string) =>
    get<{ total: number; data: ResultRow[] }>(`/quizzes/${id}/results`),
  portal: (student: string) =>
    get<{ self: boolean; data: PortalQuiz[] }>(`/quizzes/portal/${student}`),
  start: (quiz: string) => post<Attempt>(`/quizzes/${quiz}/start`),
  attempt: (id: string) => get<Attempt>(`/quizzes/attempts/${id}`),
  answer: (id: string, answers: Record<number, unknown>) =>
    put<{ saved: number }>(`/quizzes/attempts/${id}/answers`, { answers }),
  submit: (id: string) => post<Attempt>(`/quizzes/attempts/${id}/submit`),
  left: (id: string) =>
    post<{ tab_leaves: number }>(`/quizzes/attempts/${id}/left`),
}
