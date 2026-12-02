import { del, get, patch, post, put } from '@/lib/api'

export type ScaleKind = 'marks' | 'words'
export type ExamStatus = 'draft' | 'open' | 'closed' | 'published'

export interface Band {
  label: string
  remark: string | null
  min_percent: number | null
  points: number | null
  is_pass: boolean
}

export interface Scale {
  id: string
  name: string
  kind: ScaleKind
  built_in: boolean
  bands: Band[]
}

export interface ExamType {
  id: string
  name: string
  code: string
}

export interface Term {
  id: string
  name: string
  starts_on: string
  ends_on: string
  /** % of the year result (D80). */
  weight: number
}

export interface Year {
  id: string
  name: string
  is_current: boolean
  archived: boolean
  terms: Term[]
}

export interface PassRules {
  pass_mark: number
  max_failed_subjects: number | null
  show_rank: boolean
}

export interface Setup {
  scales: Scale[]
  classes: { id: string; name: string; level: string; scale: string }[]
  types: ExamType[]
  years: Year[]
  settings: PassRules
}

export interface Exam {
  id: string
  name: string
  type: ExamType | null
  term: { id: string; name: string }
  /** % of the term result (D79). */
  weight: number
  starts_on: string | null
  ends_on: string | null
  status: ExamStatus
  classes: { id: string; name: string }[]
  subjects_count: number
}

export interface ExamDetail extends Exam {
  groups: {
    class: { id: string; name: string }
    scale: { id: string; name: string; kind: ScaleKind }
    subjects: {
      id: string
      subject: { id: string; name: string; code: string }
      max_marks: number
    }[]
  }[]
}

export interface ClassWeight {
  class: { id: string; name: string }
  weight: number
  exams: number
}

export interface ExamInput {
  type: string
  name: string
  weight: number
  classes: string[]
  starts_on: string | null
  ends_on: string | null
}

export const examsApi = {
  setup: () => get<Setup>('/exams/setup'),
  list: (term: string) =>
    get<{ data: Exam[]; weights: ClassWeight[] }>(`/exams?term=${term}`),
  show: (id: string) => get<ExamDetail>(`/exams/${id}`),
  create: (term: string, body: ExamInput) =>
    post<ExamDetail>('/exams', { term, ...body }),
  update: (id: string, body: Partial<ExamInput> & { status?: ExamStatus }) =>
    patch<ExamDetail>(`/exams/${id}`, body),
  remove: (id: string) => del(`/exams/${id}`),
  setMaxMarks: (exam: string, subject: string, max: number) =>
    patch<ExamDetail>(`/exams/${exam}/subjects/${subject}`, {
      max_marks: max,
    }),
  removeSubject: (exam: string, subject: string) =>
    del<ExamDetail>(`/exams/${exam}/subjects/${subject}`),
  saveRules: (body: Partial<PassRules>) =>
    put<PassRules>('/exams/settings', body),
  termWeights: (
    year: string,
    weights: { term: string; weight: number }[] | null
  ) => put<Setup>(`/exams/years/${year}/term-weights`, { weights }),
  classScale: (cls: string, scale: string | null) =>
    put<Setup>('/exams/class-scales', { class: cls, scale }),
  addScale: (body: { name: string; kind: ScaleKind; bands: Band[] }) =>
    post<Scale>('/exams/scales', body),
  updateScale: (id: string, body: { name: string; bands: Band[] }) =>
    put<Scale>(`/exams/scales/${id}`, body),
  removeScale: (id: string) => del(`/exams/scales/${id}`),
  addType: (body: { name: string; code: string }) =>
    post<ExamType>('/exams/types', body),
  updateType: (id: string, body: { name: string; code: string }) =>
    put<ExamType>(`/exams/types/${id}`, body),
  removeType: (id: string) => del(`/exams/types/${id}`),
}

/** First message of each field from a validation error, keyed by field. */
export function fieldErrors(errors: Record<string, string[]>) {
  return Object.fromEntries(
    Object.entries(errors).map(([k, m]) => [k, m[0] ?? ''])
  ) as Record<string, string>
}
