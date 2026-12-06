import { useQuery } from '@tanstack/react-query'
import { get } from '@/lib/api'

export interface StudentRow {
  id: string
  student_no: string
  name: string
  gender: 'female' | 'male' | null
  status: 'active' | 'left' | 'alumni'
  section: { id: string; name: string } | null
  /** Allergies or conditions (only for people who may see them, or the class teacher). */
  medical_alert: boolean
}

export interface GuardianLink {
  link: string
  relation: string
  is_primary: boolean
  is_emergency: boolean
  can_pick_up: boolean
  id: string
  first_name: string
  last_name: string
  name: string
  occupation: string | null
  contact: {
    phone: string | null
    email: string | null
    address: string | null
  } | null
  national_id: string | null
  has_login: boolean
}

export interface Medical {
  has_alert: boolean
  blood_group: string | null
  allergies: string | null
  conditions: string | null
  medications: string | null
  notes: string | null
}

export interface StudentDocument {
  id: string
  type: string
  title: string
  mime: string | null
  size: number | null
  added_at: string | null
}

export const DOCUMENT_TYPES = [
  'birth_certificate',
  'previous_school',
  'medical',
  'id_document',
  'photo_consent',
  'other',
]

export const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']

export interface Student {
  id: string
  student_no: string
  first_name: string
  middle_name: string | null
  last_name: string
  name: string
  gender: 'female' | 'male' | null
  date_of_birth: string | null
  status: 'active' | 'left' | 'alumni'
  admitted_on: string
  left_on: string | null
  left_reason: string | null
  contact: {
    address: string | null
    phone: string | null
    email: string | null
  } | null
  national_id: string | null
  can: {
    edit_contact: boolean
    edit_identity: boolean
    see_contact: boolean
    see_identity: boolean
    edit_medical: boolean
    see_medical: boolean
    edit_documents: boolean
    see_documents: boolean
    /** Class teacher without the medical right: allergies and conditions only. */
    medical_alert_only: boolean
  }
  /** Id of the current photo (changes with every new photo), or null. */
  photo: string | null
  medical: Medical | null
  documents: StudentDocument[] | null
  family: {
    id: string
    name: string
    siblings: { id: string; name: string; student_no: string }[]
  } | null
  section: {
    id: string
    name: string
    branch: string | null
    since: string
  } | null
  enrollments: {
    year: string | null
    section: string
    branch: string | null
    starts_on: string
    ends_on: string | null
  }[]
  electives: { id: string; name: string }[]
  electives_offered: { id: string; name: string }[]
  guardians: GuardianLink[]
}

export interface FormOptions {
  id_mode: 'auto' | 'manual'
  current_year: { id: string; name: string } | null
  sections: { id: string; name: string; branch: string | null }[]
  can: { edit_contact: boolean; edit_identity: boolean }
}

export const RELATIONS = [
  'mother',
  'father',
  'guardian',
  'grandparent',
  'sibling',
  'other',
]

export const useFormOptions = () =>
  useQuery({
    queryKey: ['students', 'form-options'],
    queryFn: () => get<FormOptions>('/students/form-options'),
  })

export const useStudent = (id: string) =>
  useQuery({
    queryKey: ['students', 'one', id],
    queryFn: () => get<Student>(`/students/${id}`),
  })

/** Matches sent with a 409 "possible_duplicate" answer. */
export function duplicateMatches(
  body: unknown
): { id: string; name: string; student_no?: string }[] {
  if (
    body &&
    typeof body === 'object' &&
    'matches' in body &&
    Array.isArray(body.matches)
  ) {
    return body.matches as { id: string; name: string; student_no?: string }[]
  }
  return []
}
