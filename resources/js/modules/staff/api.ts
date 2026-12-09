import { useQuery } from '@tanstack/react-query'
import { get } from '@/lib/api'
import { type PrivateDocument } from '@/components/private-documents'

export interface StaffRow {
  id: string
  name: string | null
  staff_no: string
  job_title: string | null
  department: string | null
  roles: string[]
}

export interface Qualification {
  title: string
  institution: string | null
  year: number | null
}

export interface StaffMember {
  id: string
  name: string | null
  email: string | null
  phone: string | null
  roles: string[]
  staff_no: string
  job_title: string | null
  department: string | null
  employment_type: string | null
  started_on: string | null
  ended_on: string | null
  gender: 'female' | 'male' | null
  qualifications: Qualification[]
  personal: {
    date_of_birth: string | null
    national_id: string | null
    address: string | null
    emergency_name: string | null
    emergency_phone: string | null
    emergency_relation: string | null
  } | null
  bank: {
    bank_name: string | null
    branch_name: string | null
    account_name: string | null
    account_number: string | null
    mobile_money: string | null
  } | null
  documents: PrivateDocument[] | null
  can: {
    manage: boolean
    edit_personal: boolean
    edit_bank: boolean
    edit_documents: boolean
    manage_teaching: boolean
  }
}

export interface Teaching {
  class_teacher_of: { id: string; name: string }[]
  assignments: {
    section: { id: string; name: string }
    subject: { id: string; name: string } | null
  }[]
}

export const EMPLOYMENT_TYPES = [
  'full_time',
  'part_time',
  'contract',
  'volunteer',
]
export const STAFF_DOCUMENT_TYPES = [
  'contract',
  'certificate',
  'cv',
  'id_document',
  'other',
]

export const useStaffMember = (id: string) =>
  useQuery({
    queryKey: ['staff', 'one', id],
    queryFn: () => get<StaffMember>(`/staff/${id}`),
  })
