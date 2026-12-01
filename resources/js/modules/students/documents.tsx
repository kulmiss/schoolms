import { useTranslation } from 'react-i18next'
import { PrivateDocuments } from '@/components/private-documents'
import { DOCUMENT_TYPES, type Student } from './api'

export function Documents({
  student,
  onChanged,
}: {
  student: Student
  onChanged: () => Promise<unknown>
}) {
  const { t } = useTranslation()
  return (
    <PrivateDocuments
      documents={student.documents ?? []}
      canEdit={student.can.edit_documents}
      types={DOCUMENT_TYPES}
      typeLabel={(type) => t(`documents.types.${type}`)}
      uploadPath={`/students/${student.id}/documents`}
      downloadPath={(id) => `/student-documents/${id}/download`}
      deletePath={(id) => `/student-documents/${id}`}
      onChanged={onChanged}
    />
  )
}
