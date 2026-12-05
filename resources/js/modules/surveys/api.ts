import { del, get, post, put } from '@/lib/api'

export type QuestionKind = 'one' | 'many' | 'rating' | 'text'
export type TargetKind = 'school' | 'class' | 'section'

export interface SurveyQuestion {
  id?: number
  kind: QuestionKind
  text: string
  choices: string[] | null
  required: boolean
}

export interface SurveySummary {
  id: string
  title: string
  anonymous: boolean
  closes_on: string
  sent_at: string | null
  open: boolean
  to: string[]
  recipients: number
  answered: number
}

export interface SurveyDetail extends SurveySummary {
  intro: string | null
  questions: SurveyQuestion[]
  targets: { kind: TargetKind; label: string; id: string | null }[]
}

export interface SurveyInput {
  title: string
  intro: string
  anonymous: boolean
  closes_on: string
  targets: { kind: TargetKind; id: string | null }[]
  questions: SurveyQuestion[]
}

export interface Totals {
  anonymous: boolean
  recipients: number
  answered: number
  questions: {
    id: number
    kind: QuestionKind
    text: string
    answered: number
    choices?: { text: string; count: number }[]
    average?: number | null
    counts?: number[]
    texts?: string[]
  }[]
  responses: { name: string; answers: Record<string, unknown> }[] | null
}

export interface SurveyForm {
  id: string
  title: string
  intro: string | null
  anonymous: boolean
  closes_on: string
  open: boolean
  answered: boolean
  questions: (SurveyQuestion & { id: number })[]
}

export const surveysApi = {
  list: (page = 1) =>
    get<{ more: boolean; data: SurveySummary[] }>(`/surveys?page=${page}`),
  options: () =>
    get<{
      classes: {
        id: string
        name: string
        sections: { id: string; name: string }[]
      }[]
    }>('/surveys/options'),
  show: (id: string) => get<SurveyDetail>(`/surveys/${id}`),
  create: (s: SurveyInput) => post<SurveyDetail>('/surveys', s),
  save: (id: string, s: SurveyInput) => put<SurveyDetail>(`/surveys/${id}`, s),
  send: (id: string) => post<{ sent: number }>(`/surveys/${id}/send`),
  remove: (id: string) => del<{ ok: boolean }>(`/surveys/${id}`),
  results: (id: string) => get<Totals>(`/surveys/${id}/results`),
  mine: () =>
    get<{
      data: {
        id: string
        title: string
        closes_on: string
        open: boolean
        answered: boolean
      }[]
    }>('/surveys/mine'),
  form: (id: string) => get<SurveyForm>(`/surveys/${id}/form`),
  answer: (id: string, answers: Record<number, unknown>) =>
    post<{ ok: boolean }>(`/surveys/${id}/answer`, { answers }),
}
