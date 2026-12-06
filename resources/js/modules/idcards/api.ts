import { get, getBlob, put } from '@/lib/api'

export type CardTemplate = 'classic' | 'vertical' | 'minimal'
export type CardLayout = 'card' | 'A4' | 'Letter'

export interface CardSettings {
  template: CardTemplate
  valid_until: string | null
  back_text: string | null
  contact: string | null
}

export interface CardSetup {
  settings: CardSettings
  default_valid_until: string | null
  sections: { id: string; label: string }[]
  staff: boolean
}

export interface Holder {
  id: string
  name: string
  number: string
}

const query = (values: Record<string, string | number | undefined>) =>
  new URLSearchParams(
    Object.entries(values)
      .filter(([, v]) => v !== undefined && v !== '')
      .map(([k, v]) => [k, String(v)])
  ).toString()

export const idCardsApi = {
  setup: () => get<CardSetup>('/idcards/setup'),
  save: (body: Partial<CardSettings>) =>
    put<CardSettings>('/idcards/settings', body),
  students: (section: string) =>
    get<{ data: (Holder & { photo: boolean })[] }>(
      `/idcards/students?${query({ section })}`
    ),
  staff: () =>
    get<{ data: (Holder & { job_title: string | null })[] }>('/idcards/staff'),
  pdfPath: (
    who: { section: string } | { staff: true },
    layout: CardLayout,
    only: string[] | null
  ) =>
    `/idcards/pdf?${query({
      ...('section' in who ? { section: who.section } : { staff: 1 }),
      layout,
      only: only === null ? undefined : only.join(','),
    })}`,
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
