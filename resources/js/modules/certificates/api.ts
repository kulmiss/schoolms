import { del, get, getBlob, post, put } from '@/lib/api'

export type PaperKind = 'certificate' | 'letter'

export interface Template {
  id: string
  kind: PaperKind
  name: string
  title: string
  body: string
  signers: string[]
  paper: 'A4' | 'Letter'
  built_in: boolean
}

export interface TemplateList {
  data: Template[]
  placeholders: string[]
  sections: { id: string; label: string }[]
}

export interface TemplateInput {
  kind?: PaperKind
  name: string
  title: string
  body: string
  signers: string[]
  paper: 'A4' | 'Letter'
}

export interface PickStudent {
  id: string
  name: string
  number: string
  status: string
}

export interface Issue {
  id: string
  number: string
  kind: PaperKind
  title: string
  paper: 'A4' | 'Letter'
  issued_on: string
  student: { id: string | null; name: string; number: string | null }
  revoked: { at: string; reason: string | null } | null
}

export interface IssueList {
  data: Issue[]
  meta: { page: number; last_page: number; total: number }
}

const query = (values: Record<string, string | number | undefined>) =>
  new URLSearchParams(
    Object.entries(values)
      .filter(([, v]) => v !== undefined && v !== '')
      .map(([k, v]) => [k, String(v)])
  ).toString()

export const certificatesApi = {
  templates: () => get<TemplateList>('/certificates/templates'),
  addTemplate: (body: TemplateInput) =>
    post<Template>('/certificates/templates', body),
  updateTemplate: (id: string, body: TemplateInput) =>
    put<Template>(`/certificates/templates/${id}`, body),
  removeTemplate: (id: string) => del(`/certificates/templates/${id}`),
  students: (by: { section: string } | { q: string }) =>
    get<{ data: PickStudent[] }>(`/certificates/students?${query(by)}`),
  list: (p: { q?: string; kind?: string; page?: number }) =>
    get<IssueList>(`/certificates?${query(p)}`),
  issue: (template: string, students: string[]) =>
    post<{ data: Issue[] }>('/certificates', { template, students }),
  revoke: (id: string, reason: string) =>
    post<Issue>(`/certificates/${id}/revoke`, { reason }),
  pdfPath: (ids: string[]) => `/certificates/pdf?issues=${ids.join(',')}`,
  previewPath: (template: string, student: string) =>
    `/certificates/preview?${query({ template, student })}`,
}

/** Opens a PDF in a new tab (read with the session, never a public link). */
export async function openPdf(path: string): Promise<void> {
  const tab = window.open('', '_blank')
  try {
    const blob = await getBlob(path)
    const url = URL.createObjectURL(blob)
    if (tab) tab.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (e) {
    tab?.close()
    throw e
  }
}
