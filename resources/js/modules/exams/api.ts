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
  /** Parents see the position in the parent portal (D137). */
  parents_see_rank: boolean
  report_template: 'classic' | 'modern' | 'compact'
  paper: 'A4' | 'Letter'
  /** Subjects a student must pass to move up. */
  must_pass: string[]
}

export type PromotionDecision = 'promote' | 'repeat' | 'finish' | 'leave'

export interface PromotionItem {
  id: string
  student: {
    id: string | null
    name: string
    student_no: string | null
    status: string | null
  }
  from_section: { id: string | null; label: string }
  average: number | null
  failed: number
  reason: string | null
  suggestion: Exclude<PromotionDecision, 'leave'>
  decision: PromotionDecision
  to_section: { id: string; label: string } | null
  defaults: { promote: string | null; repeat: string | null }
}

export interface Promotion {
  from: { id: string; name: string; archived: boolean; current: boolean }
  years: { id: string; name: string; current: boolean }[]
  sections: {
    id: string
    label: string
    class: string | null
    capacity: number | null
  }[]
  subjects: { id: string; name: string }[]
  rules: { pass_mark: number; max_failed: number | null; must_pass: string[] }
  unpublished_exams: number
  run: {
    id: string
    status: 'preparing' | 'draft' | 'done'
    /** While the list is being made, class by class. */
    progress?: { done: number; total: number | null }
    to: { id: string; name: string; current: boolean; archived: boolean } | null
    done_at: string | null
    items: PromotionItem[]
    fill: {
      section: string
      label: string
      planned: number
      capacity: number | null
    }[]
  } | null
  counts?: Record<
    'promoted' | 'repeating' | 'finished' | 'left' | 'skipped',
    number
  >
}

export interface ReportCardList {
  section: { id: string; label: string }
  period: string
  archived: boolean
  may: { comment: boolean; decide: boolean }
  counts: { draft: number; approved: number; published: number }
  cards: {
    id: string
    student: { id: string; name: string; number: string | null }
    status: 'draft' | 'approved' | 'published'
    teacher_comment: string | null
    principal_comment: string | null
    average: number | null
    grade: string | null
    rank: number | null
    /** Fee lock: held from the parent and the student until paid. */
    held: boolean
  }[]
}

/** A section and a term (term=…) or the whole year (year=…). */
export interface CardPeriod {
  section: string
  term?: string
  year?: string
}

const cardQuery = (p: CardPeriod) =>
  new URLSearchParams(
    Object.entries(p).filter(([, v]) => v !== undefined) as [string, string][]
  ).toString()

export interface Setup {
  scales: Scale[]
  classes: { id: string; name: string; level: string; scale: string }[]
  types: ExamType[]
  years: Year[]
  settings: PassRules
  /** Sections whose results this person may see. */
  sections: { id: string; label: string; class: string }[]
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
  published_at: string | null
  classes: { id: string; name: string }[]
  subjects_count: number
}

export interface Sitting {
  id: string
  subject: string | null
  code: string | null
  sits_on: string | null
  starts_at: string | null
  ends_at: string | null
  /** Another subject of the class at the same time. */
  clash: boolean
}

export interface ExamDetail extends Exam {
  groups: {
    class: { id: string; name: string }
    scale: { id: string; name: string; kind: ScaleKind }
    subjects: {
      id: string
      subject: { id: string; name: string; code: string }
      max_marks: number
      sits_on: string | null
      starts_at: string | null
      ends_at: string | null
    }[]
    timetable: Sitting[]
  }[]
}

export interface ChangeRequest {
  id: string
  exam: string | null
  subject: string | null
  section: string | null
  student: string | null
  old: string
  new: string
  max_marks: number | null
  reason: string
  status: 'pending' | 'approved' | 'refused'
  is_big: boolean
  requested_by: string | null
  asked_at: string
  decided_by: string | null
  decided_at: string | null
  note: string | null
}

export interface AdmitCards {
  exam: { id: string; name: string }
  section: { id: string; label: string }
  timetable: Sitting[]
  students: { id: string; name: string; number: string | null }[]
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

export type MarkState = 'scored' | 'absent' | 'excused'

export interface MarkValue {
  state: MarkState
  score: number | null
  word: string | null
}

/** One subject of one exam for one section. */
export interface MarkSheet {
  exam: { id: string; name: string; status: ExamStatus }
  sheet: string
  subject: { name: string; code: string }
  section: { id: string; label: string }
  max_marks: number
  scale: {
    kind: ScaleKind
    bands: { label: string; min_percent: number | null; is_pass: boolean }[]
  }
  version: number
  changed_at: string | null
  locked: string | null
  locked_message: string | null
  students: {
    id: string
    name: string
    number: string | null
    mark: MarkValue | null
  }[]
}

export interface SheetRef {
  sheet: string
  section: string
}

/** What is sent for each student: state null = not entered (removes a mark). */
export interface MarkInput {
  student: string
  state: MarkState | null
  score: number | null
  word: string | null
}

export interface SheetSummary {
  id: string
  subject: { name: string; code: string }
  section: { id: string; label: string }
  entered: number
  students: number
}

export interface ResultCell {
  percent: number | null
  grade: string | null
  pass: boolean | null
  word: string | null
}

export interface Results {
  section: { id: string; label: string }
  words: boolean
  scale: { id: string; name: string; kind: ScaleKind }
  exams: { id: string; name: string; weight: number }[]
  subjects: { id: string; name: string; code: string }[]
  rows: {
    student: { id: string; name: string; number: string | null }
    cells: Record<string, ResultCell>
    average: number | null
    grade: string | null
    pass: boolean | null
    failed: number
    rank: number | null
  }[]
  ranked: number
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
  sheets: (exam: string) =>
    get<{
      exam: { id: string; name: string; status: ExamStatus }
      data: SheetSummary[]
    }>(`/exams/${exam}/sheets`),
  marks: (ref: SheetRef) =>
    get<MarkSheet>(`/exams/marks?sheet=${ref.sheet}&section=${ref.section}`),
  saveMarks: (
    ref: SheetRef,
    marks: MarkInput[],
    clientId: string,
    baseVersion: number
  ) =>
    put<MarkSheet>('/exams/marks', {
      ...ref,
      marks,
      client_id: clientId,
      base_version: baseVersion,
    }),
  setSitting: (
    exam: string,
    subject: string,
    body: {
      sits_on: string | null
      starts_at: string | null
      ends_at: string | null
    }
  ) => patch<ExamDetail>(`/exams/${exam}/subjects/${subject}`, body),
  missing: (exam: string) =>
    get<{
      data: {
        subject: string
        section: string
        entered: number
        students: number
      }[]
    }>(`/exams/${exam}/missing`),
  publish: (exam: string) => post<ExamDetail>(`/exams/${exam}/publish`),
  admitCards: (exam: string, section: string) =>
    get<AdmitCards>(`/exams/${exam}/admit-cards?section=${section}`),
  changes: (status?: ChangeRequest['status']) =>
    get<{ data: ChangeRequest[] }>(
      `/exams/change-requests${status ? `?status=${status}` : ''}`
    ),
  askChange: (
    ref: SheetRef,
    body: { student: string; reason: string } & Omit<MarkInput, 'student'>
  ) => post<ChangeRequest>('/exams/change-requests', { ...ref, ...body }),
  decideChange: (id: string, approve: boolean, note: string) =>
    post<ChangeRequest>(
      `/exams/change-requests/${id}/${approve ? 'approve' : 'refuse'}`,
      { note: note || null }
    ),
  reportCards: (p: CardPeriod) =>
    get<ReportCardList>(`/exams/report-cards?${cardQuery(p)}`),
  cardAction: (
    action: 'prepare' | 'approve' | 'reopen' | 'publish',
    p: CardPeriod
  ) => post<ReportCardList>(`/exams/report-cards/${action}`, p),
  cardComment: (
    id: string,
    body: { teacher_comment?: string | null; principal_comment?: string | null }
  ) => patch(`/exams/report-cards/${id}`, body),
  cardPdfPath: (p: CardPeriod, card?: string) =>
    `/exams/report-cards/pdf?${cardQuery(card ? ({ ...p, card } as CardPeriod) : p)}`,
  promotion: (from: string) => get<Promotion>(`/exams/promotion?from=${from}`),
  startPromotion: (from: string, to: string) =>
    post<Promotion>('/exams/promotion', { from, to }),
  decidePromotion: (
    run: string,
    items: string[],
    decision: PromotionDecision,
    section: string | null
  ) =>
    patch<Promotion>(`/exams/promotion/${run}`, { items, decision, section }),
  preparePromotion: (run: string) =>
    post<Promotion>(`/exams/promotion/${run}/prepare`),
  applyPromotion: (run: string) =>
    post<Promotion>(`/exams/promotion/${run}/apply`),
  dropPromotion: (run: string) => del(`/exams/promotion/${run}`),
  makeCurrent: (year: string) => post(`/academic/years/${year}/current`),
  archiveYear: (year: string) => post(`/academic/years/${year}/archive`),
  results: (section: string, by: { term: string } | { exam: string }) =>
    get<Results>(
      `/exams/results?section=${section}&${'term' in by ? `term=${by.term}` : `exam=${by.exam}`}`
    ),
}

/** First message of each field from a validation error, keyed by field. */
export function fieldErrors(errors: Record<string, string[]>) {
  return Object.fromEntries(
    Object.entries(errors).map(([k, m]) => [k, m[0] ?? ''])
  ) as Record<string, string>
}
