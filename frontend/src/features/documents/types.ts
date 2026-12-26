export type DocumentType = 'report_card' | 'study_certificate' | 'grades_certificate'

export interface DocumentOptions {
  academic_period_id: number
  years: { id: number; name: string; status: string }[]
  assessment_periods: { id: number; name: string; sequence: number; status: string; closed: boolean }[]
  groups: { id: number; code: string; name: string; level: string | null; director: string | null }[]
  types: { value: DocumentType; label: string }[]
  permissions: { view: boolean; issue: boolean; revoke: boolean; comment: boolean }
}

export interface ReportCardRow {
  enrollment_id: number
  student: { id: number; name: string; code: string }
  comment: string | null
  comment_updated_at: string | null
  document: { id: number; number: string; issued_at: string; outdated: boolean } | null
}

export interface ReportCardStatus {
  group: { id: number; code: string; name: string; director: string | null }
  period: { id: number; name: string; status: string; closed: boolean }
  students: ReportCardRow[]
  permissions: { comment: boolean; issue: boolean }
}

export interface IssuedDocument {
  id: number
  type: DocumentType
  type_label: string
  number: string
  title: string
  verification_code: string
  student: { id: number; name: string; code: string }
  issued_at: string
  issued_by: string | null
  status: 'valid' | 'revoked'
  revoked_at: string | null
  revoke_reason: string | null
  batch_id: string | null
  can_revoke: boolean
}

export interface Verification {
  valid: boolean
  status: 'valid' | 'revoked'
  number: string
  type: string
  title: string
  institution: string
  city: string | null
  student: string
  document: string
  issued_at: string
  revoked_at: string | null
  revoke_reason: string | null
  content_hash: string
}
